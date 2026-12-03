<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Refunds;

use App\Models\CustomerSiteAccount;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\Refunds\Data\ReturnApprovalData;
use App\Modules\Payments\Refunds\Data\ReturnResolutionSnapshot;
use App\Modules\Payments\Refunds\Math\CalculateReturnResolution;
use App\Modules\Payments\Refunds\Math\ReturnResolutionData;
use App\Modules\Payments\Refunds\Queries\RefundRows;
use App\Modules\Payments\Refunds\Services\PrepareReturnResolutionFacts;
use App\Support\Errors\DomainError;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Payments\Opening\OpeningTestCase;

/** Adapter boundary tests: opening is a real command; supplied internal sale snapshot is not a stock-proof claim. */
class PreparationTest extends OpeningTestCase
{
    public function test_known_payment_uses_verified_source_and_observed_account_without_allocating_old_debt_collections(): void
    {
        [$snapshot, $input] = $this->fixture();
        $facts = $this->prepare($snapshot, $input);
        $this->assertSame(['mode' => 'KNOWN_PAYMENT', 'effective_paid' => '250000', 'effective_credit' => '150000', 'old_debt_collection' => '90000'], $facts['payment']);
        $this->assertSame('1000000', $facts['account']['balance']);
        $this->assertSame('1', $facts['account']['sequence']);
        $this->assertSame(['125000', '75000', '925000'], array_values(array_intersect_key(app(CalculateReturnResolution::class)->calculate(
            ReturnResolutionData::from($facts)), array_flip(['refund_amount', 'debt_cancel_amount', 'account_balance_after']))));
    }

    public function test_expected_payment_version_is_not_taken_from_confirmation_or_silently_refreshed(): void
    {
        [$snapshot, $input] = $this->fixture();
        $input['expected_effective_source_version'] = 2;
        $this->fails('RETURN_PAYMENT_SOURCE_CHANGED', fn () => $this->prepare($snapshot, $input));
    }

    public function test_expected_account_version_must_match_current_observation(): void
    {
        [$snapshot, $input] = $this->fixture();
        $input['expected_account_version'] = 3;
        $this->fails('RETURN_ACCOUNT_CHANGED', fn () => $this->prepare($snapshot, $input));
    }

    public function test_legacy_paid_only_evidence_does_not_invent_an_opening_allocation(): void
    {
        [$snapshot, $input] = $this->fixture(legacy: true);
        $input = [...$input, 'confirmed_remaining_paid_amount' => '400000', 'confirmed_remaining_unpaid_amount' => '0',
            'confirmed_paid_amount' => '200000', 'confirmed_unpaid_amount' => '0', 'refund_amount' => '200000', 'debt_cancel_amount' => '0'];
        $facts = $this->prepare($snapshot, $input);
        $this->assertSame(['mode' => 'LEGACY_PAID_EVIDENCE', 'evidence_note' => $input['evidence_note']], $facts['payment']);
        $this->assertSame('200000', app(CalculateReturnResolution::class)->calculate(ReturnResolutionData::from($facts))['refund_amount']);
    }

    public function test_legacy_debt_cancellation_proves_opening_command_and_freezes_evidence_identity(): void
    {
        [$snapshot, $input] = $this->fixture(legacy: true);
        $opening = $snapshot->body['account']['opening_receivable_id'];
        $input = [...$input, 'opening_receivable_id' => $opening, 'legacy_sale_unpaid_cap' => '150000', 'legacy_evidence_note' => 'Sổ cũ ghi riêng đơn còn nợ150000 tại mốc chốt.'];
        $facts = $this->prepare($snapshot, $input);
        $this->assertSame('LEGACY_OPENING', $facts['payment']['mode']);
        $this->assertSame('0', $facts['payment']['prior_opening_cancellations']);
        $this->assertSame('1000000', $facts['payment']['opening']['amount']);
        $evidence = app(ReadSnapshot::class)->run(fn () => app(PrepareReturnResolutionFacts::class)->evidence($snapshot, ReturnApprovalData::from($input)));
        $this->assertSame([], $evidence['receipts']);
        $this->assertSame($opening, $evidence['opening']['opening']['id']);
        $this->assertSame('receivables.opening.post', $evidence['opening']['request']['operation']);
        $this->assertArrayNotHasKey('state', $evidence['opening']['basis']);
        $this->assertArrayNotHasKey('version', $evidence['opening']['basis']);
        $this->assertSame('75000', app(CalculateReturnResolution::class)->calculate(ReturnResolutionData::from($facts))['debt_cancel_amount']);
    }

    public function test_legacy_cancellation_requires_typed_opening_instead_of_using_current_debt_as_evidence(): void
    {
        [$snapshot, $input] = $this->fixture(legacy: true);
        $this->fails('RETURN_OPENING_EVIDENCE_REQUIRED', fn () => $this->prepare($snapshot, $input));
    }

    public function test_persisted_opening_result_corruption_is_rejected_without_writes(): void
    {
        [$snapshot, $input] = $this->fixture(legacy: true);
        $opening = $snapshot->body['account']['opening_receivable_id'];
        $input = [...$input, 'opening_receivable_id' => $opening, 'legacy_sale_unpaid_cap' => '150000', 'legacy_evidence_note' => 'Đối chiếu căn cứ nợ đầu và đơn cũ.'];
        $requestId = DB::table('opening_receivables')->where('id', $opening)->value('request_result_id');
        $payload = json_decode(DB::table('request_results')->where('id', $requestId)->value('result_payload'), true, flags: JSON_THROW_ON_ERROR);
        $payload['balance'] = '999999';
        DB::table('request_results')->where('id', $requestId)->update(['result_payload' => json_encode($payload, JSON_THROW_ON_ERROR)]);
        $before = DB::table('receivable_entries')->count();
        $this->fails('RETURN_OPENING_COMMAND', fn () => $this->prepare($snapshot, $input));
        $this->assertSame($before, DB::table('receivable_entries')->count());
        $this->assertSame('1000000', CustomerSiteAccount::query()->where('id', $snapshot->body['account']['id'])->value('balance'));
    }

    /** @return array{ReturnResolutionSnapshot,array<string,mixed>} */
    private function fixture(bool $legacy = false): array
    {
        $this->active();
        $this->opening();
        $account = CustomerSiteAccount::query()->where('site_id', $this->site->id)->where('customer_id', $this->customer->id)->sole();
        $saleId = (string) Str::uuid();
        $id = (string) Str::uuid();
        $snapshot = new ReturnResolutionSnapshot(['resolution' => ['id' => $id, 'site_id' => $this->site->id, 'sale_id' => $saleId,
            'source_kind' => 'RETURN', 'status' => 'PENDING_REVIEW', 'return_value' => '200000', 'version' => 1],
            'sale' => ['id' => $saleId, 'site_id' => $this->site->id, 'kind' => 'WHOLESALE', 'customer_id' => $this->customer->id,
                'value' => '400000', 'received_value' => '200000', 'prior_refund_amount' => '0', 'prior_debt_cancel_amount' => '0'],
            'payment_basis' => ['mode' => $legacy ? 'LEGACY' : 'KNOWN_PAYMENT', 'effective_source_version' => $legacy ? null : 1,
                'effective_paid_amount' => $legacy ? null : '250000', 'effective_credit_amount' => $legacy ? null : '150000', 'old_debt_collection_amount' => $legacy ? null : '90000'],
            'account' => app(RefundRows::class)->normalize($account->getAttributes())], ['site_id' => $this->site->id]);
        $input = ['schema' => 1, 'resolution_id' => $id, 'expected_version' => 1, 'expected_shift_id' => $this->shift,
            'expected_effective_source_version' => $legacy ? null : 1, 'expected_account_version' => $account->version,
            'confirmed_remaining_paid_amount' => '250000', 'confirmed_remaining_unpaid_amount' => '150000',
            'confirmed_paid_amount' => '125000', 'confirmed_unpaid_amount' => '75000', 'refund_amount' => '125000', 'debt_cancel_amount' => '75000',
            'reason' => 'Đối chiếu phần trả đã nhận.', 'evidence_note' => 'Đã kiểm tra chứng từ và xác nhận khách.'];

        return [$snapshot, $input];
    }

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    private function prepare(ReturnResolutionSnapshot $snapshot, array $input): array
    {
        return app(ReadSnapshot::class)->run(fn () => app(PrepareReturnResolutionFacts::class)->make($snapshot, ReturnApprovalData::from($input)));
    }

    private function fails(string $code, callable $action): void
    {
        try {
            $action();
            $this->fail('Expected typed source failure.');
        } catch (DomainError $error) {
            $this->assertSame($code, $error->errorCode);
        }
    }
}
