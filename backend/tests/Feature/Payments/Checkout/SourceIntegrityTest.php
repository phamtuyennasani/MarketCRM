<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Checkout;

use App\Models\Customer;
use App\Models\PaymentReceipt;
use App\Models\RequestResult;
use App\Models\SaleSettlementSnapshot;
use App\Modules\Cash\Actions\PostCashEvent;
use App\Modules\Cash\Queries\CashReconciliation;
use App\Modules\Payments\Actions\CollectDebt;
use App\Modules\Payments\Sources\PaymentSourceProof;
use App\Modules\Receivables\Actions\PostEntry;
use App\Modules\Receivables\Queries\ReconcileReceivablesQuery;
use App\Modules\Sales\Actions\PostSale;
use App\Support\Errors\DomainError;
use Closure;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/** Raw SQL below deliberately models persisted corruption, not client-writable HTTP fields. */
final class SourceIntegrityTest extends CheckoutCommandTestCase
{
    public function test_a_valid_hex_fingerprint_from_another_preview_does_not_prove_the_checkout(): void
    {
        $this->prepareCheckout();
        $result = $this->checkout();
        $snapshot = SaleSettlementSnapshot::query()->whereKey($result['snapshot_id'])->firstOrFail();
        $this->assertLedgersReconcile();
        $foreignFingerprint = hash('sha256', 'a different checkout preview');
        $this->assertNotSame($snapshot->preview_fingerprint, $foreignFingerprint);
        DB::table('sale_settlement_snapshots')->where('id', $snapshot->id)->update(['preview_fingerprint' => $foreignFingerprint]);
        $before = $this->rowDigests();

        $this->assertRejected(fn () => app(PaymentSourceProof::class)->settlement(
            SaleSettlementSnapshot::query()->whereKey($snapshot->id)->firstOrFail(), 'POSTED'), 'SETTLEMENT_FACTS');
        $this->assertReconciliationReports('SETTLEMENT_FACTS');
        $this->assertSame($before, $this->rowDigests());
    }

    /** @return array<string,array{bool}> */
    public static function nullableCustomerCorruptions(): array
    {
        return ['snapshot alone' => [false], 'snapshot and receipt together' => [true]];
    }

    #[DataProvider('nullableCustomerCorruptions')]
    public function test_nullable_retail_customer_cannot_drop_the_original_sale_customer(bool $dropReceiptCustomer): void
    {
        $this->prepareCheckout();
        $retailCustomer = Customer::factory()->create(['type' => 'RETAIL']);
        $input = [...$this->checkoutInput('400000', 'RETAIL'), 'customer_id' => $retailCustomer->id];
        $result = app(PostSale::class)->handle($this->actor, 'retail-customer-source', $this->confirmCheckout($input));
        $this->assertLedgersReconcile();

        // Nullable composite FKs intentionally cannot prove exact nullable customer equality.
        DB::table('sale_settlement_snapshots')->where('id', $result['snapshot_id'])->update(['customer_id' => null]);
        if ($dropReceiptCustomer) {
            DB::table('payment_receipts')->where('id', $result['receipt_id'])->update(['customer_id' => null]);
        }
        $before = $this->rowDigests();
        $snapshot = SaleSettlementSnapshot::query()->whereKey($result['snapshot_id'])->firstOrFail();
        $this->assertRejected(fn () => app(PaymentSourceProof::class)->settlement($snapshot, 'POSTED'), 'PAYMENT_SALE_SCOPE');
        $this->assertFalse(app(CashReconciliation::class)->reconcile()['ok']);
        $this->assertContains('PAYMENT_SALE_SCOPE', array_column(app(ReconcileReceivablesQuery::class)->read(), 'reason'));
        $this->assertSame($before, $this->rowDigests());
    }

    /** @return array<string,array{string,?string,string}> */
    public static function corruptedClaims(): array
    {
        return [
            'another operation' => ['operation', 'cash.sessions.fund', 'PAYMENT_COMMAND_SCOPE'],
            'another result reference' => ['result_reference', 'not-this-receipt', 'PAYMENT_COMMAND_NOT_POSTED'],
            'pending command' => ['posted_at', null, 'PAYMENT_COMMAND_NOT_POSTED'],
        ];
    }

    #[DataProvider('corruptedClaims')]
    public function test_committed_receipt_requires_its_original_completed_command(string $field, ?string $value, string $expected): void
    {
        $this->prepareCheckout();
        $result = $this->collect();
        $receipt = PaymentReceipt::query()->whereKey($result['receipt_id'])->firstOrFail();
        $this->assertLedgersReconcile();
        DB::table('request_results')->where('id', $receipt->request_result_id)->update([$field => $value]);
        $before = $this->rowDigests();

        $this->assertRejected(fn () => app(PaymentSourceProof::class)->receipt($receipt, 'POSTED'), $expected);
        $this->assertReconciliationReports($expected);
        $this->assertSame($before, $this->rowDigests());
    }

    /** @return array<string,array{string}> */
    public static function finalizedWriters(): array
    {
        return ['cash receipt' => ['cash'], 'collection debt leg' => ['debt'], 'sale credit leg' => ['credit']];
    }

    #[DataProvider('finalizedWriters')]
    public function test_internal_typed_writer_cannot_reuse_a_finalized_business_source(string $writer): void
    {
        $this->prepareCheckout();
        $result = $this->checkout();
        $before = $this->rowDigests();
        $this->assertRejected(fn () => DB::transaction(function () use ($writer, $result): void {
            if ($writer === 'cash') {
                app(PostCashEvent::class)->postReceipt($this->actor, $result['receipt_id']);
            } else {
                app(PostEntry::class)->post($this->actor, $writer === 'credit' ? 'SALE_SETTLEMENT_SNAPSHOT' : 'PAYMENT_RECEIPT',
                    $result[$writer === 'credit' ? 'snapshot_id' : 'receipt_id']);
            }
        }), 'PAYMENT_SOURCE_STATE');
        $this->assertSame($before, $this->rowDigests());
        $this->assertLedgersReconcile();
    }

    /** @return array<string,array{string,string,string|int}> */
    public static function resultCorruptions(): array
    {
        return [
            'sale amount' => ['sale', 'retained_amount', '1'],
            'debt amount' => ['collection', 'debt_after', '1'],
            'sale status' => ['sale', 'status', 'DRAFT'],
            'sale version' => ['sale', 'version', 2],
            'sale cash aggregate' => ['sale', 'posted_balance', '999999'],
            'collection cash aggregate' => ['collection', 'posted_balance', '999999'],
        ];
    }

    #[DataProvider('resultCorruptions')]
    public function test_direct_replay_does_not_return_a_result_that_disagrees_with_its_persisted_source(string $operation, string $field, string|int $corruptValue): void
    {
        $this->prepareCheckout();
        $key = 'corrupted-replay-money';
        $input = $operation === 'sale' ? $this->confirmCheckout($this->checkoutInput()) : $this->confirmCollection($this->collectionInput());
        $result = $operation === 'sale'
            ? app(PostSale::class)->handle($this->actor, $key, $input)
            : app(CollectDebt::class)->handle($this->actor, $key, $input);
        $request = RequestResult::query()->where('operation', $operation === 'sale' ? 'sales.post' : CollectDebt::OPERATION)->where('request_key', $key)->sole();
        $this->assertNotSame($corruptValue, $result[$field] ?? null);
        $request->update(['result_payload' => [...$request->result_payload, $field => $corruptValue]]);
        $before = $this->rowDigests();

        // Replaying a corrupt cache must fail closed, matching the strict result-lookup contract.
        $this->assertRejected(fn () => $operation === 'sale'
            ? app(PostSale::class)->handle($this->actor, $key, $input)
            : app(CollectDebt::class)->handle($this->actor, $key, $input), 'REQUEST_RESULT_NOT_FOUND', 404);
        $this->assertSame($before, $this->rowDigests());
    }

    public function test_direct_sale_replay_requires_the_result_to_belong_to_the_same_command(): void
    {
        $this->prepareCheckout();
        $firstInput = $this->confirmCheckout($this->checkoutInput('1', qty: '1', price: '1'));
        app(PostSale::class)->handle($this->actor, 'first-sale-claim', $firstInput);
        $secondInput = $this->confirmCheckout($this->checkoutInput('1', qty: '1', price: '1'));
        $second = app(PostSale::class)->handle($this->actor, 'second-sale-claim', $secondInput);
        $firstRequest = RequestResult::query()->where('operation', 'sales.post')->where('request_key', 'first-sale-claim')->sole();
        $firstRequest->update(['result_reference' => $second['document_id'], 'result_payload' => $second]);
        $before = $this->rowDigests();

        $this->assertRejected(fn () => app(PostSale::class)->handle($this->actor, 'first-sale-claim', $firstInput), 'REQUEST_RESULT_NOT_FOUND', 404);
        $this->assertSame($before, $this->rowDigests());
    }

    public function test_zero_delta_checkout_does_not_increment_exhausted_cash_or_account_counters(): void
    {
        $this->prepareCheckout();
        DB::table('customer_site_accounts')->where('id', $this->account()->id)
            ->update(['version' => 4294967295, 'last_sequence' => '18446744073709551615']);
        DB::table('cash_sessions')->where('id', $this->checkoutSession->id)
            ->update(['version' => 4294967295, 'last_sequence' => '18446744073709551615']);
        $before = $this->rowDigests(['customer_site_accounts', 'cash_sessions', 'receivable_entries', 'cash_events']);
        $input = $this->confirmCheckout($this->checkoutInput('0', qty: '1', price: '0'));
        $result = app(PostSale::class)->handle($this->actor, 'no-delta-counter-ceilings', $input);

        $this->assertNull($result['receipt_id']);
        $this->assertNull($result['credit_entry_id']);
        $this->assertNull($result['debt_entry_id']);
        $this->assertSame(4294967295, $result['account_version_before']);
        $this->assertSame(4294967295, $result['account_version_after']);
        $this->assertSame(4294967295, $result['cash_session_version_before']);
        $this->assertSame(4294967295, $result['cash_session_version_after']);
        $this->assertSame($before, $this->rowDigests(['customer_site_accounts', 'cash_sessions', 'receivable_entries', 'cash_events']));
        $replayed = app(PostSale::class)->handle($this->actor, 'no-delta-counter-ceilings', $input);
        ksort($result, SORT_STRING);
        ksort($replayed, SORT_STRING);
        $this->assertSame($result, $replayed);
    }

    private function assertRejected(Closure $attempt, string $code, int $status = 409): void
    {
        try {
            $attempt();
            $this->fail('Corrupt or finalized source must be rejected: '.$code);
        } catch (DomainError $error) {
            $this->assertSame($code, $error->errorCode);
            $this->assertSame($status, $error->httpStatus);
        }
    }

    private function assertReconciliationReports(string $code): void
    {
        $cash = app(CashReconciliation::class)->reconcile();
        $this->assertFalse($cash['ok']);
        $this->assertContains($code, array_column($cash['mismatches'], 'code'));
        $this->assertContains($code, array_column(app(ReconcileReceivablesQuery::class)->read(), 'reason'));
    }
}
