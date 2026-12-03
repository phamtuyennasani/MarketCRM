<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Refunds;

use App\Models\CashSession;
use App\Models\Permission;
use App\Models\Shift;
use App\Models\Site;
use App\Models\User;
use App\Modules\Payments\Refunds\Data\PayoutIntentData;
use App\Modules\Payments\Refunds\Data\RefundObligationSnapshot;
use App\Modules\Payments\Refunds\Data\ReturnApprovalData;
use App\Modules\Payments\Refunds\Data\ReturnResolutionSnapshot;
use App\Modules\Payments\Refunds\Services\RefundContext;
use App\Modules\Payments\Refunds\Services\RefundPreviewPresentation;
use App\Modules\Payments\Refunds\Services\RefundQuantityPresentation;
use Illuminate\Support\Str;
use Mockery;
use Tests\Feature\Core\Inventory\InventoryPostingTestCase;

/** Presentation/ACL fixtures only; these are not proof of source readers or a posted refund workflow. */
final class PreviewPresentationTest extends InventoryPostingTestCase
{
    public function test_resolution_uses_explicit_fields_and_rechecks_customer_and_sale_permissions_on_the_same_actor(): void
    {
        [$actor, $context, $facts, $plan, $input] = $this->fixture();
        $presenter = app(RefundPreviewPresentation::class);
        $first = $presenter->resolution($actor, $context, $facts, $plan, $this->token(), $input);
        $this->assertSame('800000', $first['account']['balance']);
        $this->assertSame('700000', $first['account']['balance_after']);
        $this->assertSame($facts['sale']['customer_id'], $first['recipient']['customer_id']);
        $this->assertSame('100000', $first['decision']['refund_amount']);
        $this->assertSame(['source_received_qty' => '5.000', 'sale_received_qty' => '5.000', 'sale_remaining_returnable_qty' => '5.000'], $first['quantities']);
        $this->assertStringNotContainsString('PRIVATE-CANARY', json_encode($first, JSON_THROW_ON_ERROR));
        $this->assertArrayNotHasKey('credit_limit_remaining', $first['decision']);
        $this->assertArrayNotHasKey('cash', $first);
        $this->assertArrayNotHasKey('source_fingerprint', $first);
        $this->revoke($actor, ['customers.view', 'sales.view']);
        $second = $presenter->resolution($actor, $context, $facts, $plan, $this->token(), $input);
        $this->assertNull($second['account']);
        $this->assertSame(['beneficiary_kind' => 'CUSTOMER'], $second['recipient']);
        $this->assertArrayNotHasKey('id', $second['sale']);
        $this->assertArrayNotHasKey('source_id', $second['source']);
        $this->assertArrayNotHasKey('quantities', $second);
        $this->assertSame('100000', $second['decision']['debt_cancel_amount']);
        $this->assertFalse($second['permissions']['customers_view']);
        $this->assertFalse($second['permissions']['sales_view']);
    }

    public function test_anonymous_reference_without_an_account_is_still_sensitive_after_profile_read_revocation(): void
    {
        [$actor, $context, $facts, $plan, $input] = $this->fixture();
        $facts['sale']['customer_id'] = null;
        $facts['sale']['kind'] = 'RETAIL';
        $facts['account'] = null;
        $input = ReturnApprovalData::from([...$input->payload(), 'recipient_reference' => 'Người nhận có căn cứ nhạy cảm']);
        $presenter = app(RefundPreviewPresentation::class);
        $first = $presenter->resolution($actor, $context, $facts, $plan, $this->token(), $input);
        $this->assertSame(['beneficiary_kind' => 'REFERENCE', 'recipient_reference' => 'Người nhận có căn cứ nhạy cảm'], $first['recipient']);
        $this->assertNull($first['account']);
        $this->revoke($actor, ['customers.view']);
        $second = $presenter->resolution($actor, $context, $facts, $plan, $this->token(), $input);
        $this->assertSame(['beneficiary_kind' => 'REFERENCE'], $second['recipient']);
        $this->assertStringNotContainsString('Người nhận có căn cứ nhạy cảm', json_encode($second, JSON_THROW_ON_ERROR));
    }

    public function test_intent_never_exposes_private_cash_or_plan_fields_even_with_cash_read_and_redacts_recipient_on_revoke(): void
    {
        [$actor, $context] = $this->fixture();
        $id = (string) Str::uuid();
        $snapshot = new RefundObligationSnapshot(['beneficiary_kind' => 'REFERENCE', 'recipient_reference' => 'Nguồn người nhận riêng',
            'beneficiary_key' => 'PRIVATE-CANARY-KEY'], ['id' => $id, 'site_id' => $context->site->id,
                'approved_amount' => '300000', 'paid_amount' => '50000', 'remaining_amount' => '250000',
                'reserved_amount' => '100000', 'available_amount' => '150000', 'status' => 'PARTIALLY_PAID', 'version' => 4], [], [], $this->locks($context->site->id));
        $payoutContext = new RefundContext($context->site, $context->shift, $context->cash, $context->activationEpochId, $snapshot, []);
        $input = PayoutIntentData::from(['schema' => 1, 'obligation_id' => $id, 'expected_version' => 4,
            'expected_shift_id' => $context->shift->id, 'amount' => '100000', 'method' => 'CASH', 'delivery_reference' => 'Căn cứ giao tiền riêng']);
        $plan = ['intent_status_after' => 'PENDING_CONFIRMATION', 'reserved_amount_after' => '200000',
            'available_amount_after' => '50000', 'cash_balance_after' => 'PRIVATE-CANARY-CASH',
            'cash_available_amount_after' => 'PRIVATE-CANARY-AVAILABLE', 'limits' => ['proof' => 'PRIVATE-CANARY-PLAN']];
        $presenter = app(RefundPreviewPresentation::class);
        $first = $presenter->intent($actor, $payoutContext, $input, $plan, $this->token());
        $this->assertSame('100000', $first['proposed_amount']);
        $this->assertSame('150000', $first['obligation']['available_amount']);
        $this->assertSame('Nguồn người nhận riêng', $first['recipient']['recipient_reference']);
        $this->assertSame('Căn cứ giao tiền riêng', $first['recipient']['delivery_reference']);
        $this->assertSame(['intent_status_after', 'reserved_amount_after', 'available_amount_after'], array_keys($first['decision']));
        $this->assertStringNotContainsString('PRIVATE-CANARY', json_encode($first, JSON_THROW_ON_ERROR));
        $this->revoke($actor, ['customers.view']);
        $second = $presenter->intent($actor, $payoutContext, $input, $plan, $this->token());
        $this->assertSame(['beneficiary_kind' => 'REFERENCE'], $second['recipient']);
        $this->assertStringNotContainsString('Nguồn người nhận riêng', json_encode($second, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('Căn cứ giao tiền riêng', json_encode($second, JSON_THROW_ON_ERROR));
    }

    /** @return array{User,RefundContext,array<string,mixed>,array<string,mixed>,ReturnApprovalData} */
    private function fixture(): array
    {
        // This suite isolates presentation ACL only; QuantityPresentationTest proves the real stock-prefix reader.
        $quantities = Mockery::mock(RefundQuantityPresentation::class);
        $quantities->shouldReceive('read')->andReturn(['source_received_qty' => '5.000', 'sale_received_qty' => '5.000', 'sale_remaining_returnable_qty' => '5.000']);
        app()->instance(RefundQuantityPresentation::class, $quantities);
        $site = Site::factory()->create();
        $actor = $this->postingActor([$site], ['payments.view', 'customers.view', 'sales.view', 'cash.view']);
        $shift = (new Shift)->forceFill(['id' => (string) Str::uuid(), 'site_id' => $site->id]);
        $cash = (new CashSession)->forceFill(['id' => (string) Str::uuid(), 'site_id' => $site->id, 'posted_balance' => '987654321']);
        $resolutionId = (string) Str::uuid();
        $customerId = (string) Str::uuid();
        $accountId = (string) Str::uuid();
        $saleId = (string) Str::uuid();
        $source = new ReturnResolutionSnapshot(['resolution' => ['id' => $resolutionId, 'source_id' => (string) Str::uuid()],
            'PRIVATE-CANARY-MANIFEST' => true], $this->locks($site->id));
        $context = new RefundContext($site, $shift, $cash, (string) Str::uuid(), $source, []);
        $facts = ['source' => ['kind' => 'RETURN', 'value' => '200000', 'unresolved_value' => '200000', 'version' => 1],
            'sale' => ['id' => $saleId, 'kind' => 'WHOLESALE', 'customer_id' => $customerId, 'value' => '400000',
                'received_value' => '200000', 'prior_refund_amount' => '0', 'prior_debt_cancel_amount' => '0'],
            'payment' => ['mode' => 'KNOWN_PAYMENT', 'effective_paid' => '200000', 'effective_credit' => '200000', 'old_debt_collection' => '300000'],
            'confirmation' => ['paid_total' => '200000', 'unpaid_total' => '200000', 'confirmed_paid_amount' => '100000',
                'confirmed_unpaid_amount' => '100000', 'refund_amount' => '100000', 'debt_cancel_amount' => '100000',
                'reason' => 'Đối chiếu trả hàng', 'evidence_note' => 'Chứng từ và xác nhận thực tế'],
            'account' => ['id' => $accountId, 'customer_id' => $customerId, 'balance' => '800000', 'version' => 7]];
        $plan = ['refund_amount' => '100000', 'debt_cancel_amount' => '100000', 'status' => 'APPROVED_PENDING_PAYOUT',
            'obligation_amount' => '100000', 'create_obligation' => true, 'account_delta' => '-100000', 'account_balance_after' => '700000',
            'credit_limit_remaining' => 'PRIVATE-CANARY-LIMIT', 'private' => ['raw' => 'PRIVATE-CANARY-PLAN']];
        $input = ReturnApprovalData::from(['schema' => 1, 'resolution_id' => $resolutionId, 'expected_version' => 1,
            'expected_shift_id' => $shift->id, 'expected_effective_source_version' => 1, 'expected_account_version' => 7,
            'confirmed_remaining_paid_amount' => '200000', 'confirmed_remaining_unpaid_amount' => '200000',
            'confirmed_paid_amount' => '100000', 'confirmed_unpaid_amount' => '100000', 'refund_amount' => '100000', 'debt_cancel_amount' => '100000',
            'reason' => 'Đối chiếu trả hàng', 'evidence_note' => 'Chứng từ và xác nhận thực tế']);

        return [$actor, $context, $facts, $plan, $input];
    }

    /** @param list<string> $codes */
    private function revoke(User $actor, array $codes): void
    {
        $actor->roles()->sole()->permissions()->detach(Permission::query()->whereIn('code', $codes)->pluck('id'));
    }

    /** @return array{preview_token:string,expires_at:string} */
    private function token(): array
    {
        return ['preview_token' => 'opaque-verified-token', 'expires_at' => '2026-12-03T12:00:00.000000Z'];
    }

    /** @return array<string,mixed> */
    private function locks(string $siteId): array
    {
        return ['site_id' => $siteId, 'customer_ids' => [], 'account_ids' => [], 'receipt_ids' => [], 'sale_ids' => [],
            'resolution_ids' => [], 'obligation_ids' => [], 'cash_session_ids' => [], 'intent_ids' => []];
    }
}
