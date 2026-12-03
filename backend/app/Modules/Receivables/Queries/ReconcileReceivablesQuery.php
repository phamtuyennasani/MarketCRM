<?php

namespace App\Modules\Receivables\Queries;

use App\Models\CustomerFinancialProvenance;
use App\Models\CustomerSiteAccount;
use App\Models\OpeningReceivable;
use App\Models\PaymentReceipt;
use App\Models\ReceivableAdjustment;
use App\Models\ReceivableCutoverBatch;
use App\Models\ReceivableEntry;
use App\Models\RequestResult;
use App\Models\ReturnFinancialResolution;
use App\Models\Sale;
use App\Models\SaleSettlementSnapshot;
use App\Models\SettlementCorrection;
use App\Models\Shift;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\Corrections\Services\EffectiveReceiptState;
use App\Modules\Payments\PaymentRuntime;
use App\Modules\Payments\Refunds\Services\ReturnFinancialState;
use App\Modules\Payments\Sources\PaymentSourceProof;
use App\Support\Commands\CanonicalPayload;
use App\Support\Decimal\Money;
use App\Support\Errors\DomainError;
use Brick\Math\BigInteger;
use Illuminate\Database\Connection;
use InvalidArgumentException;
use OverflowException;

final class ReconcileReceivablesQuery
{
    public function __construct(private PaymentRuntime $runtime, private ReadSnapshot $snapshots, private CanonicalPayload $payloads,
        private PaymentSourceProof $payments, private EffectiveReceiptState $corrections, private ReturnFinancialState $returns) {}

    /** @return list<array{document_id:string,reason:string}> */
    public function read(): array
    {
        $this->runtime->assertFull();

        return $this->snapshots->run(fn (Connection $connection): array => $this->inSnapshot($connection));
    }

    /** Caller owns a consistent primary/report transaction; reusable by a paired close cutoff.
     * @return list<array{document_id:string,reason:string}>
     */
    public function inSnapshot(Connection $connection, ?string $siteId = null): array
    {
        $this->runtime->assertFull();
        if ($connection->transactionLevel() < 1) {
            throw new \LogicException('Receivable proof requires an existing transaction.');
        }
        $name = $connection->getName();
        $accounts = CustomerSiteAccount::on($name)->when($siteId !== null, fn ($query) => $query->where('site_id', $siteId))->orderBy('id')->get()->keyBy('id');
        $openings = OpeningReceivable::on($name)->when($siteId !== null, fn ($query) => $query->where('site_id', $siteId))->orderBy('id')->get()->keyBy('id');
        $adjustments = ReceivableAdjustment::on($name)->when($siteId !== null, fn ($query) => $query->where('site_id', $siteId))->orderBy('id')->get()->keyBy('id');
        $receipts = PaymentReceipt::on($name)->when($siteId !== null, fn ($query) => $query->where('site_id', $siteId))->orderBy('id')->get()->keyBy('id');
        $settlements = SaleSettlementSnapshot::on($name)->when($siteId !== null, fn ($query) => $query->where('site_id', $siteId))->orderBy('id')->get()->keyBy('id');
        $corrections = SettlementCorrection::on($name)->when($siteId !== null, fn ($query) => $query->where('site_id', $siteId))->orderBy('id')->get()->keyBy('id');
        $returnResolutions = ReturnFinancialResolution::on($name)->when($siteId !== null, fn ($query) => $query->where('site_id', $siteId))->orderBy('id')->get()->keyBy('id');
        $entries = ReceivableEntry::on($name)->when($siteId !== null, fn ($query) => $query->where('site_id', $siteId))->orderBy('account_id')->orderBy('sequence')->get();
        $batches = ReceivableCutoverBatch::on($name)->when($siteId !== null, fn ($query) => $query->where('site_id', $siteId))->get()->keyBy('id');
        $proofs = CustomerFinancialProvenance::on($name)->when($siteId !== null, fn ($query) => $query->where('site_id', $siteId))->get()->keyBy('id');
        $requests = RequestResult::on($name)->when($siteId !== null, fn ($query) => $query->where('site_id', $siteId))->whereIn('id', array_values(array_unique(array_filter([
            ...$openings->pluck('request_result_id')->all(), ...$adjustments->pluck('request_result_id')->all(), ...$proofs->pluck('creation_command_id')->all(),
        ]))))->get()->keyBy('id');
        $shifts = Shift::on($name)->when($siteId !== null, fn ($query) => $query->where('site_id', $siteId))->whereIn('id', $adjustments->pluck('shift_id')->all())->get()->keyBy('id');
        $issues = [];
        $report = static function (string $id, string $reason) use (&$issues): void {
            $issues[] = ['document_id' => $id, 'reason' => $reason];
        };
        foreach ($accounts as $account) {
            $rows = $entries->where('account_id', $account->id);
            $balance = Money::of('0');
            $sequence = BigInteger::zero();
            foreach ($rows as $entry) {
                $sequence = $sequence->plus(1);
                if ((string) $entry->sequence !== (string) $sequence || $entry->balance_before !== $balance->toString()) {
                    $report($entry->id, 'SEQUENCE_OR_BALANCE_CHAIN');
                }
                $balance = $balance->plus(Money::of($entry->signed_amount));
                if ($entry->balance_after !== $balance->toString() || $balance->isNegative()) {
                    $report($entry->id, 'BALANCE_CHAIN');
                }
                if ($entry->customer_id !== $account->customer_id || $entry->site_id !== $account->site_id) {
                    $report($entry->id, 'ACCOUNT_SCOPE');
                }
            }
            if ($account->balance !== $balance->toString() || $account->last_sequence !== (string) $sequence) {
                $report($account->id, 'ACCOUNT_PROJECTION');
            }
            if ($account->initialization_status === 'NOT_INITIALIZED') {
                if ($rows->isNotEmpty() || ! $balance->isZero() || $account->initialization_origin !== null
                    || $account->opening_receivable_id !== null || $account->native_provenance_id !== null) {
                    $report($account->id, 'UNINITIALIZED_HAS_HISTORY');
                }
            } elseif ($account->initialization_origin === 'LEGACY_OPENING') {
                $opening = $openings->get($account->opening_receivable_id);
                $batch = $batches->get($account->cutover_batch_id);
                if (! $opening || ! $batch || $opening->status !== 'POSTED' || $opening->account_id !== $account->id
                    || $openings->where('account_id', $account->id)->count() !== 1 || $opening->cutover_batch_id !== $batch->id
                    || $batch->site_id !== $account->site_id || $opening->legacy_basis_fingerprint !== $batch->legacy_basis_fingerprint
                    || ! $opening->cutoff_at->equalTo($batch->final_cutoff_at) || $rows->where('entry_type', 'OPENING')->count() !== 1
                    || $rows->first()?->source_id !== $opening->id || $account->initialized_by !== $opening->posted_by) {
                    $report($account->id, 'LEGACY_INITIALIZATION_PROOF');
                }
            } elseif ($account->initialization_origin === 'NEW_CUSTOMER_ZERO') {
                $proof = $proofs->get($account->native_provenance_id);
                $batch = $batches->get($account->cutover_batch_id);
                $request = $requests->get($proof?->creation_command_id);
                if (! $proof || ! $batch || $proof->customer_id !== $account->customer_id || $proof->site_id !== $account->site_id
                    || $proof->origin !== 'NATIVE_NEW' || $proof->observed_financial_state !== 'ACTIVE'
                    || $batch->site_id !== $account->site_id || $batch->state !== 'ACTIVE' || $proof->cutover_batch_id !== $batch->id || $proof->activation_epoch_id === null
                    || $proof->activation_epoch_id !== $batch->activation_epoch_id || $account->native_activation_epoch_id !== $proof->activation_epoch_id
                    || $proof->legacy_history_fingerprint !== $this->payloads->hash([]) || $proof->observed_at->lessThan($batch->activated_at)
                    || $account->native_provenance_origin !== 'NATIVE_NEW' || $account->initialized_by !== $proof->created_by
                    || ! $request || $request->operation !== 'catalog.customers.save' || $request->result_reference !== $account->customer_id
                    || $request->site_id !== $account->site_id || $request->actor_user_id !== $proof->created_by || $request->posted_at === null
                    || $rows->contains('entry_type', 'OPENING') || $openings->contains('account_id', $account->id)
                    || $connection->table('sales')->join('shifts', 'shifts.id', '=', 'sales.shift_id')->where('sales.customer_id', $account->customer_id)
                        ->where('sales.site_id', $account->site_id)->where('shifts.operating_mode', 'STOCK_ONLY')->exists()) {
                    $report($account->id, 'NATIVE_INITIALIZATION_PROOF');
                }
            } else {
                $report($account->id, 'INITIALIZATION_ORIGIN');
            }
        }
        // Source -> exact semantic leg set, independently of account projection sums.
        foreach ([['OPENING_RECEIVABLE', $openings], ['RECEIVABLE_ADJUSTMENT', $adjustments]] as [$type, $sources]) {
            foreach ($sources as $source) {
                $opening = $source instanceof OpeningReceivable;
                $rows = $entries->where('source_type', $type)->where('source_id', $source->id);
                $entry = $rows->first();
                $request = $requests->get($source->request_result_id);
                if ($source->status !== 'POSTED' || $rows->count() !== 1 || ! $entry
                    || $entry->source_leg !== ($opening ? 'OPENING' : 'ADJUSTMENT') || $entry->entry_type !== ($opening ? 'OPENING' : 'ADJUSTMENT')
                    || $entry->account_id !== $source->account_id || $entry->customer_id !== $source->customer_id || $entry->site_id !== $source->site_id
                    || $entry->signed_amount !== ($opening ? $source->opening_amount : $source->signed_amount) || $entry->actor_id !== $source->posted_by
                    || $entry->opening_receivable_id !== ($opening ? $source->id : null) || $entry->receivable_adjustment_id !== ($opening ? null : $source->id)
                    || $entry->payment_receipt_id !== null || $entry->sale_settlement_snapshot_id !== null
                    || $entry->shift_id !== ($opening ? null : $source->shift_id) || $entry->business_period_id !== ($opening ? null : $source->business_period_id)
                    || ! $request || $request->posted_at === null || $request->result_reference !== $source->id || $request->site_id !== $source->site_id
                    || $request->actor_user_id !== $source->posted_by || $request->operation !== ($opening ? 'receivables.opening.post' : 'receivables.adjustment.post')) {
                    $report($source->id, 'SOURCE_ENTRY_LEGS');
                }
                if ($source instanceof ReceivableAdjustment) {
                    $shift = $shifts->get($source->shift_id);
                    if (! $shift || $shift->site_id !== $source->site_id || $shift->business_period_id !== $source->business_period_id
                        || $shift->operating_mode !== 'STOCK_AND_CASH' || $source->approver_id !== $source->posted_by) {
                        $report($source->id, 'ADJUSTMENT_PROOF');
                    }
                }
            }
        }
        // Both source directions are checked even when the expected semantic leg set is empty.
        foreach ($receipts as $receipt) {
            try {
                $this->corrections->read($receipt->id, $name);
            } catch (DomainError $error) {
                $report($receipt->id, $error->errorCode);
            } catch (InvalidArgumentException|OverflowException) {
                $report($receipt->id, 'PAYMENT_RECEIPT_MATH_INVALID');
            }
        }
        foreach ($settlements as $settlement) {
            try {
                $this->payments->settlement($settlement, 'POSTED');
            } catch (DomainError $error) {
                $report($settlement->id, $error->errorCode);
            } catch (InvalidArgumentException|OverflowException) {
                $report($settlement->id, 'PAYMENT_SETTLEMENT_MATH_INVALID');
            }
        }
        foreach ($corrections as $correction) {
            if (! $receipts->has($correction->receipt_id)) {
                $report($correction->id, 'CORRECTION_RECEIPT_MISSING');
            }
        }
        foreach ($returnResolutions as $resolution) {
            try {
                $this->returns->read($resolution->id, $name);
            } catch (DomainError $error) {
                $report($resolution->id, $error->errorCode);
            } catch (InvalidArgumentException|OverflowException) {
                $report($resolution->id, 'RETURN_RESOLUTION_MATH_INVALID');
            }
        }
        // A new cash-mode sale without a snapshot is an invariant error, not UNKNOWN/PAID.
        foreach (Sale::on($name)->when($siteId !== null, fn ($query) => $query->where('site_id', $siteId))->whereHas('shift', fn ($query) => $query->where('operating_mode', 'STOCK_AND_CASH'))->get() as $sale) {
            if ($settlements->where('sale_id', $sale->id)->count() !== 1) {
                $report($sale->id, 'CASH_SALE_SETTLEMENT_MISSING_OR_DUPLICATE');
            }
        }
        // Entries -> registered persisted source, including detached or unsupported entries.
        foreach ($entries as $entry) {
            $source = match ($entry->source_type) {
                'OPENING_RECEIVABLE' => $openings->get($entry->source_id),
                'RECEIVABLE_ADJUSTMENT' => $adjustments->get($entry->source_id),
                'PAYMENT_RECEIPT' => $receipts->get($entry->source_id),
                'SALE_SETTLEMENT_SNAPSHOT' => $settlements->get($entry->source_id),
                'SETTLEMENT_CORRECTION' => $corrections->get($entry->source_id),
                'RETURN_FINANCIAL_RESOLUTION' => $returnResolutions->get($entry->source_id),
                default => null,
            };
            if (! $source || ! $accounts->has($entry->account_id)) {
                $report($entry->id, 'ENTRY_SOURCE_MISSING_OR_UNSUPPORTED');
            }
        }

        return $issues;
    }
}
