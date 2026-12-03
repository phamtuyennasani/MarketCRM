<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Refunds;

use App\Models\Customer;
use App\Models\PaymentReceipt;
use App\Models\Site;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\Refunds\Data\ReturnApprovalData;
use App\Modules\Payments\Refunds\Data\ReturnResolutionSnapshot;
use App\Modules\Payments\Refunds\Services\ReturnApprovalEvidence;
use App\Support\Errors\DomainError;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Payments\Corrections\CorrectionsCommandTestCase;

/** Real receipt/correction graphs at the internal evidence boundary; not a fabricated return approval. */
class ApprovalEvidenceTest extends CorrectionsCommandTestCase
{
    public function test_receipt_evidence_proves_current_revision_and_discovers_all_historical_accounts(): void
    {
        $receipt = $this->prepareCorrectionReceipt(correctDebt: '500000');
        $correction = $this->createCorrection($this->correctionCustomerInput($receipt, '100000'));
        $this->approveCorrection($correction);
        [$snapshot, $approval] = $this->context($receipt);
        $before = $this->rowDigests();
        [$evidence, $ids] = app(ReadSnapshot::class)->run(fn () => [
            app(ReturnApprovalEvidence::class)->read($snapshot, $approval),
            app(ReturnApprovalEvidence::class)->discovery($snapshot, $approval),
        ]);
        $this->assertSame(2, $evidence[0]['source_version']);
        $this->assertSame($receipt->id, $evidence[0]['receipt_id']);
        $this->assertSame([$receipt->id], $ids['receipt_ids']);
        $this->assertEqualsCanonicalizing([$this->customer->id, $this->correctCustomer->id], $ids['customer_ids']);
        $this->assertCount(2, $ids['account_ids']);
        $this->assertSame($before, $this->rowDigests());
    }

    public function test_evidence_from_another_customer_is_rejected_even_with_a_real_posted_receipt(): void
    {
        $receipt = $this->prepareCorrectionReceipt();
        [$snapshot, $approval] = $this->context($receipt, Customer::factory()->create()->id);
        $before = $this->rowDigests();
        try {
            app(ReadSnapshot::class)->run(fn () => app(ReturnApprovalEvidence::class)->read($snapshot, $approval));
            $this->fail('An unrelated customer receipt must not become evidence.');
        } catch (DomainError $error) {
            $this->assertSame('RETURN_EVIDENCE_RECEIPT_SCOPE', $error->errorCode);
        }
        $this->assertSame($before, $this->rowDigests());
    }

    public function test_captured_evidence_reproves_its_original_revision_after_a_later_approved_correction(): void
    {
        $receipt = $this->prepareCorrectionReceipt();
        [$snapshot, $approval] = $this->context($receipt);
        $captured = app(ReadSnapshot::class)->run(fn () => app(ReturnApprovalEvidence::class)->read($snapshot, $approval));
        $correction = $this->createCorrection($this->correctionAmountInput($receipt, '200000'));
        $this->approveCorrection($correction);
        $before = $this->rowDigests();
        [$historical, $current] = app(ReadSnapshot::class)->run(fn () => [
            app(ReturnApprovalEvidence::class)->captured($snapshot, $approval, $captured),
            app(ReturnApprovalEvidence::class)->read($snapshot, $approval),
        ]);
        $this->assertSame($captured, $historical);
        $this->assertSame(1, $historical[0]['source_version']);
        $this->assertSame(2, $current[0]['source_version']);
        $forged = $captured;
        $forged[0]['source_version'] = 2;
        try {
            app(ReadSnapshot::class)->run(fn () => app(ReturnApprovalEvidence::class)->captured($snapshot, $approval, $forged));
            $this->fail('Changing only the revision cannot replace frozen evidence.');
        } catch (DomainError $error) {
            $this->assertSame('RETURN_EVIDENCE_HISTORY', $error->errorCode);
        }
        $this->assertSame($before, $this->rowDigests());
    }

    public function test_corrupted_posted_correction_claim_cannot_be_used_as_receipt_evidence(): void
    {
        $receipt = $this->prepareCorrectionReceipt();
        $correction = $this->createCorrection($this->correctionAmountInput($receipt, '200000'));
        $this->approveCorrection($correction);
        $correction->refresh();
        DB::table('request_results')->where('id', $correction->approve_request_result_id)->update(['result_payload' => json_encode(['document_id' => $correction->id], JSON_THROW_ON_ERROR)]);
        [$snapshot, $approval] = $this->context($receipt);
        $before = $this->rowDigests();
        try {
            app(ReadSnapshot::class)->run(fn () => app(ReturnApprovalEvidence::class)->read($snapshot, $approval));
            $this->fail('A corrupted correction graph must not become evidence.');
        } catch (DomainError $error) {
            $this->assertStringStartsWith('CORRECTION_', $error->errorCode);
        }
        $this->assertSame($before, $this->rowDigests());
    }

    public function test_evidence_receipt_at_another_site_is_rejected_before_loading_its_financial_graph(): void
    {
        $receipt = $this->prepareCorrectionReceipt();
        [$snapshot, $approval] = $this->context($receipt);
        $other = Site::factory()->create();
        $body = $snapshot->body;
        $body['resolution']['site_id'] = $other->id;
        $body['sale']['site_id'] = $other->id;
        $snapshot = new ReturnResolutionSnapshot($body, ['site_id' => $other->id]);
        $before = $this->rowDigests();
        try {
            app(ReadSnapshot::class)->run(fn () => app(ReturnApprovalEvidence::class)->read($snapshot, $approval));
            $this->fail('An unrelated site receipt must not become evidence.');
        } catch (DomainError $error) {
            $this->assertSame('RETURN_EVIDENCE_RECEIPT_SCOPE', $error->errorCode);
        }
        $this->assertSame($before, $this->rowDigests());
    }

    /** @return array{ReturnResolutionSnapshot,ReturnApprovalData} */
    private function context(PaymentReceipt $receipt, ?string $customer = null): array
    {
        $id = (string) Str::uuid();
        $snapshot = new ReturnResolutionSnapshot(['resolution' => ['id' => $id, 'site_id' => $this->site->id],
            'sale' => ['id' => (string) Str::uuid(), 'site_id' => $this->site->id, 'customer_id' => $customer ?? $this->customer->id]], ['site_id' => $this->site->id]);
        $input = ReturnApprovalData::from(['schema' => 1, 'resolution_id' => $id, 'expected_version' => 1,
            'expected_shift_id' => $this->shift, 'expected_effective_source_version' => null, 'expected_account_version' => null,
            'confirmed_remaining_paid_amount' => '400000', 'confirmed_remaining_unpaid_amount' => '0',
            'confirmed_paid_amount' => '100000', 'confirmed_unpaid_amount' => '0', 'refund_amount' => '100000', 'debt_cancel_amount' => '0',
            'reason' => 'Đối chiếu phiếu thu đúng khách.', 'evidence_note' => 'Chứng cứ lịch sử đã xác minh.', 'evidence_receipt_ids' => [$receipt->id]]);

        return [$snapshot, $input];
    }
}
