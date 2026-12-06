<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Modules\Receivables\Queries\ReconcileReceivablesQuery;
use App\Support\Commands\CanonicalPayload;
use App\Support\Errors\DomainError;
use Brick\Math\BigInteger;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use stdClass;

/** Typed native reconciliation and a logically completed, continuous ledger prefix. */
final readonly class CustomerDebtSourceProof
{
    public const int LIMIT = 20000;

    private const array SOURCES = [
        'OPENING_RECEIVABLE' => 'opening_receivables',
        'RECEIVABLE_ADJUSTMENT' => 'receivable_adjustments',
        'PAYMENT_RECEIPT' => 'payment_receipts',
        'SALE_SETTLEMENT_SNAPSHOT' => 'sale_settlement_snapshots',
        'SETTLEMENT_CORRECTION' => 'settlement_corrections',
        'RETURN_FINANCIAL_RESOLUTION' => 'return_financial_resolutions',
    ];

    public function __construct(private ReconcileReceivablesQuery $reconcile, private CanonicalPayload $canonical) {}

    /** @param list<string> $siteIds
     * @param  list<string>  $customerIds
     * @param  array<string,mixed>  $period
     * @return array{accounts:array<string,array<string,mixed>>,fingerprint:string}
     */
    public function capture(Connection $db, array $siteIds, array $customerIds, array $period, string $asOf): array
    {
        if ($db->getName() !== 'mysql_report' || $db->transactionLevel() < 1) {
            throw new \LogicException('Customer debt facts require the report snapshot.');
        }
        $this->preflight($db, $siteIds);
        foreach ($siteIds as $siteId) {
            if ($this->reconcile->inSnapshot($db, $siteId) !== []) {
                $this->inconsistent();
            }
        }
        $sources = [];
        $claimIds = [];
        $manifest = [];
        foreach (self::SOURCES as $type => $table) {
            $rows = $db->table($table)->whereIn('site_id', $siteIds)->orderBy('id')->get()->keyBy('id');
            $sources[$type] = $rows;
            $claimColumn = in_array($type, ['SETTLEMENT_CORRECTION', 'RETURN_FINANCIAL_RESOLUTION'], true) ? 'approve_request_result_id' : 'request_result_id';
            foreach ($rows as $row) {
                if (is_string($row->{$claimColumn})) {
                    $claimIds[] = $row->{$claimColumn};
                }
            }
            $manifest[$table] = $rows->map(static fn (stdClass $row): array => (array) $row)->values()->all();
        }
        $native = $db->table('customer_financial_provenance')->whereIn('site_id', $siteIds)->orderBy('id')->get()->keyBy('id');
        foreach ($native as $row) {
            if (is_string($row->creation_command_id)) {
                $claimIds[] = $row->creation_command_id;
            }
        }
        $claims = $db->table('request_results')->whereIn('id', array_values(array_unique($claimIds)))->orderBy('id')->get()->keyBy('id');
        $claimTime = function (?string $claimId) use ($claims): string {
            $claim = $claims->get($claimId);
            if ($claim === null || $claim->posted_at === null || $claim->result_reference === null || $claim->result_payload === null) {
                $this->inconsistent();
            }

            return $this->iso($claim->posted_at);
        };
        $accounts = $db->table('customer_site_accounts')->whereIn('site_id', $siteIds)->whereIn('customer_id', $customerIds)
            ->orderBy('id')->get()->keyBy(static fn (stdClass $row): string => $row->customer_id.'|'.$row->site_id);
        $entries = $db->table('receivable_entries')->whereIn('account_id', $accounts->pluck('id'))->orderBy('account_id')->orderBy('sequence')->get()->groupBy('account_id');
        $settlements = $sources['SALE_SETTLEMENT_SNAPSHOT']->groupBy(static fn (stdClass $row): string => $row->customer_id.'|'.$row->site_id);
        $periodDates = $db->table('business_periods')->whereIn('id', $entries->flatten(1)->pluck('business_period_id')->filter()->unique())
            ->get(['id', 'start_date'])->keyBy('id');
        $facts = [];
        foreach ($customerIds as $customerId) {
            foreach ($siteIds as $siteId) {
                $key = $customerId.'|'.$siteId;
                $account = $accounts->get($key);
                $ready = $account !== null && $account->initialization_status === 'READY' && $account->initialized_at !== null
                    && $this->iso($account->initialized_at) <= $asOf;
                if ($ready) {
                    $initialClaim = $account->initialization_origin === 'LEGACY_OPENING'
                        ? $sources['OPENING_RECEIVABLE']->get($account->opening_receivable_id)?->request_result_id
                        : $native->get($account->native_provenance_id)?->creation_command_id;
                    $ready = $claimTime($initialClaim) <= $asOf;
                }
                $amounts = array_fill_keys(['opening_amount', 'purchase_amount', 'paid_at_sale_amount', 'collection_amount', 'return_adjustment_amount',
                    'current_debt', 'deferred_amount', 'return_offset_amount'], '0');
                $flows = $ready && $period['available'];
                $seenSelected = false;
                $seenFuture = false;
                foreach ($entries->get($account?->id, collect()) as $entry) {
                    $source = $sources[$entry->source_type]->get($entry->source_id);
                    $claimColumn = in_array($entry->source_type, ['SETTLEMENT_CORRECTION', 'RETURN_FINANCIAL_RESOLUTION'], true) ? 'approve_request_result_id' : 'request_result_id';
                    $completed = $claimTime($source?->{$claimColumn});
                    if ($this->iso($entry->posted_at) > $asOf || $completed > $asOf) {
                        $seenFuture = true;

                        continue;
                    }
                    if ($seenFuture) {
                        $this->inconsistent();
                    }
                    $this->add($amounts, 'current_debt', $entry->signed_amount);
                    if (! $period['available']) {
                        continue;
                    }
                    if ($entry->business_period_id !== $period['id']) {
                        $older = $entry->business_period_id === null
                            || ($periodDates->get($entry->business_period_id)?->start_date !== null
                                && $periodDates->get($entry->business_period_id)->start_date < $period['start_date']);
                        if ($seenSelected || ! $older) {
                            $flows = false;
                        }
                        $this->add($amounts, 'opening_amount', $entry->signed_amount);

                        continue;
                    }
                    $seenSelected = true;
                    match ($entry->entry_type) {
                        'SALE_CREDIT' => $this->add($amounts, 'deferred_amount', $entry->signed_amount),
                        'DEBT_COLLECTION' => $this->add($amounts, 'collection_amount', $entry->signed_amount),
                        'RETURN_DEBT_CANCEL' => $this->returnOffset($amounts, $entry->signed_amount),
                        'ADJUSTMENT', 'CORRECTION' => $this->add($amounts, 'return_adjustment_amount', $entry->signed_amount),
                        default => $flows = false,
                    };
                }
                $purchaseCount = 0;
                foreach ($settlements->get($key, collect()) as $settlement) {
                    if ($settlement->status !== 'POSTED' || ! is_string($settlement->posted_at)) {
                        $this->inconsistent();
                    }
                    if (! $period['available'] || $settlement->business_period_id !== $period['id']
                        || $this->iso($settlement->posted_at) > $asOf || $claimTime($settlement->request_result_id) > $asOf) {
                        continue;
                    }
                    $this->add($amounts, 'purchase_amount', $settlement->total_at_checkout);
                    $this->add($amounts, 'paid_at_sale_amount', $settlement->paid_at_checkout);
                    if (BigInteger::of($settlement->debt_added_at_checkout)->isPositive()) {
                        $purchaseCount++;
                    }
                }
                // The native sources must also explain this presentation identity;
                // chronology across periods is deliberately not guessed.
                $explained = BigInteger::of($amounts['opening_amount'])->plus($amounts['purchase_amount'])->minus($amounts['paid_at_sale_amount'])
                    ->plus($amounts['collection_amount'])->plus($amounts['return_adjustment_amount']);
                if ($flows && ! $explained->isEqualTo($amounts['current_debt'])) {
                    $flows = false;
                }
                $fact = ['account_id' => $account?->id, 'initialization_status' => $ready ? 'READY' : 'NOT_INITIALIZED_AT_AS_OF',
                    'available' => $ready, 'flows_available' => $flows, 'purchase_count' => $flows ? $purchaseCount : null];
                foreach ($amounts as $field => $amount) {
                    $fact[$field] = ($field === 'current_debt' ? $ready : $flows) ? $amount : null;
                }
                $facts[$key] = $fact;
            }
        }
        $manifest['accounts'] = $accounts->map(static fn (stdClass $row): array => (array) $row)->values()->all();
        $manifest['entries'] = $entries->flatten(1)->map(static fn (stdClass $row): array => (array) $row)->values()->all();
        $manifest['native'] = $native->map(static fn (stdClass $row): array => (array) $row)->values()->all();
        $manifest['claims'] = $claims->map(static fn (stdClass $row): array => (array) $row)->values()->all();
        $manifest['visible'] = $facts;

        return ['accounts' => $facts, 'fingerprint' => $this->canonical->hash($manifest)];
    }

    /** Bound every collection loaded by native source reconciliation before invoking it.
     * @param  list<string>  $siteIds
     */
    private function preflight(Connection $db, array $siteIds): void
    {
        foreach (['customer_site_accounts', 'opening_receivables', 'receivable_adjustments', 'payment_receipts', 'sale_settlement_snapshots',
            'settlement_corrections', 'return_financial_resolutions', 'receivable_entries', 'receivable_cutover_batches', 'customer_financial_provenance',
            'sales', 'shifts', 'cash_events', 'cash_sessions', 'refund_obligations', 'refund_payouts', 'refund_payout_intents', 'sale_returns', 'sale_corrections',
            'settlement_correction_roots', 'settlement_correction_segments', 'correction_refund_sources'] as $table) {
            $this->bound($db->table($table)->whereIn('site_id', $siteIds));
        }
        foreach (['receipt_components' => ['receipt_id', 'payment_receipts'], 'settlement_correction_postings' => ['correction_id', 'settlement_corrections'],
            'settlement_correction_account_effects' => ['correction_id', 'settlement_corrections'],
            'sale_items' => ['sale_id', 'sales'], 'sale_groups' => ['sale_id', 'sales'], 'sale_return_lines' => ['sale_return_id', 'sale_returns'],
            'sale_correction_lines' => ['sale_correction_id', 'sale_corrections']] as $table => [$column, $parent]) {
            $this->bound($db->table($table)->whereIn($column, $db->table($parent)->select('id')->whereIn('site_id', $siteIds)));
        }
        $this->bound($db->table('stock_movements')->whereIn('site_id', $siteIds));
        $this->bound($db->table('stock_events')->whereIn('id', $db->table('stock_movements')->select('event_id')->whereIn('site_id', $siteIds)));
    }

    private function bound(Builder $query): void
    {
        $bounded = (clone $query)->select('id')->limit(self::LIMIT + 1);
        if ($query->newQuery()->fromSub($bounded, 'bounded_source')->count() > self::LIMIT) {
            throw new DomainError('CUSTOMER_DEBT_SOURCE_LIMIT', 'Nguồn công nợ vượt giới hạn 20.000 bản ghi; hãy chọn một sạp để thu hẹp phạm vi.', 422);
        }
    }

    /** @param array<string,string> $amounts */
    private function add(array &$amounts, string $field, string $amount): void
    {
        $amounts[$field] = (string) BigInteger::of($amounts[$field])->plus($amount);
    }

    /** @param array<string,string> $amounts */
    private function returnOffset(array &$amounts, string $amount): void
    {
        $this->add($amounts, 'return_adjustment_amount', $amount);
        $this->add($amounts, 'return_offset_amount', (string) BigInteger::of($amount)->negated());
    }

    private function iso(string $value): string
    {
        return CarbonImmutable::parse($value, 'UTC')->format('Y-m-d\TH:i:s.u\Z');
    }

    private function inconsistent(): never
    {
        throw new DomainError('CUSTOMER_DEBT_SOURCE_INCONSISTENT', 'Sổ công nợ chưa khớp chứng từ nguồn. Cần đối chiếu trước khi xem số tiền.', 409);
    }
}
