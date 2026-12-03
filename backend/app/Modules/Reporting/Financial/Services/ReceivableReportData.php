<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Financial\Services;

use App\Modules\Receivables\Queries\ReconcileReceivablesQuery;
use App\Support\Errors\DomainError;
use Brick\Math\BigInteger;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;

/** Ledger balances are independent of receipt classification and report mode. */
final class ReceivableReportData
{
    public function __construct(private ReconcileReceivablesQuery $proof) {}

    /** @param array<string,mixed> $filters
     * @param  list<string>|null  $periodIds
     * @return array{summary:array<string,mixed>,rows:list<array<string,mixed>>,manifest:array<string,mixed>}
     */
    public function capture(Connection $db, array $filters, ?array $periodIds): array
    {
        if ($db->transactionLevel() < 1) {
            throw new \LogicException('Financial report facts require the caller snapshot.');
        }
        foreach ($filters['site_ids'] as $site) {
            if ($this->proof->inSnapshot($db, $site) !== []) {
                throw new DomainError('FINANCIAL_REPORT_SOURCE_INCONSISTENT', 'Sổ công nợ chưa khớp nguồn. Cần đối chiếu trước khi xem báo cáo.', 409);
            }
        }
        $sites = $db->table('sites')->whereIn('id', $filters['site_ids'])->orderBy('code')->get(['id', 'name', 'code']);
        $customers = $db->table('customers')->when(isset($filters['customer_id']), fn ($q) => $q->where('id', $filters['customer_id']))
            ->orderBy('id')->limit(20001)->get(['id', 'name', 'code']);
        if ($customers->count() * $sites->count() > 20000) {
            throw new DomainError('FINANCIAL_REPORT_LIMIT', 'Báo cáo có quá nhiều tài khoản. Hãy chọn khách hoặc điểm hẹp hơn.', 422);
        }
        $accounts = $db->table('customer_site_accounts')->whereIn('site_id', $filters['site_ids'])->whereIn('customer_id', $customers->pluck('id'))
            ->get()->keyBy(fn ($row): string => $row->customer_id.'|'.$row->site_id);
        $entries = $db->table('receivable_entries')->whereIn('account_id', $accounts->pluck('id'))->orderBy('account_id')->orderBy('sequence')
            ->limit(20001)->get()->groupBy('account_id');
        if ($entries->sum(fn ($group): int => $group->count()) > 20000) {
            throw new DomainError('FINANCIAL_REPORT_LIMIT', 'Báo cáo có quá nhiều bút toán. Hãy chọn khách hoặc điểm hẹp hơn.', 422);
        }
        $periods = $db->table('business_periods')->get(['id', 'start_date', 'end_date', 'timezone'])->keyBy('id');
        // A confirmed opening entered later must not make an earlier window
        // look like a known zero balance. Completion and initialization must
        // both be known by the window's exclusive end, capped by as_of.
        $knownAt = $filters['as_of'];
        if (isset($filters['to_at'])) {
            $knownAt = min($knownAt, CarbonImmutable::parse($filters['to_at'])->subMicrosecond()->format('Y-m-d\TH:i:s.u\Z'));
        } elseif ($periodIds !== null && $periodIds !== []) {
            $ends = [];
            foreach ($periodIds as $id) {
                $period = $periods->get($id);
                if ($period === null) {
                    throw new DomainError('FINANCIAL_REPORT_SOURCE_INCONSISTENT', 'Thiếu kỳ kinh doanh để xác định mốc công nợ.', 409);
                }
                $ends[] = CarbonImmutable::parse($period->end_date, $period->timezone)->startOfDay()->utc()
                    ->subMicrosecond()->format('Y-m-d\TH:i:s.u\Z');
            }
            $knownAt = min($knownAt, max($ends));
        }
        $sourceTables = ['OPENING_RECEIVABLE' => 'opening_receivables', 'RECEIVABLE_ADJUSTMENT' => 'receivable_adjustments',
            'PAYMENT_RECEIPT' => 'payment_receipts', 'SALE_SETTLEMENT_SNAPSHOT' => 'sale_settlement_snapshots',
            'SETTLEMENT_CORRECTION' => 'settlement_corrections', 'RETURN_FINANCIAL_RESOLUTION' => 'return_financial_resolutions'];
        $sources = [];
        foreach ($sourceTables as $type => $table) {
            $sources[$type] = $db->table($table)->whereIn('site_id', $filters['site_ids'])->get()->keyBy('id');
        }
        $native = $db->table('customer_financial_provenance')->whereIn('site_id', $filters['site_ids'])->get()->keyBy('id');
        $firstDate = $periodIds === null ? null : $periods->only($periodIds)->min('start_date');
        $rows = [];
        $manifest = [];
        $summary = ['basis' => 'POSTED_LEDGER', 'opening_amount' => '0', 'increase_amount' => '0', 'decrease_amount' => '0',
            'movement_amount' => '0', 'closing_amount' => '0', 'unknown_accounts' => 0, 'ready_accounts' => 0,
            'customer_count' => $customers->count(), 'site_count' => $sites->count(), 'complete' => true];
        foreach ($customers as $customer) {
            foreach ($sites as $site) {
                $account = $accounts->get($customer->id.'|'.$site->id);
                $ready = $account !== null && $account->initialization_status === 'READY' && $account->initialized_at !== null
                    && $this->iso($account->initialized_at) <= $knownAt;
                if ($ready) {
                    $initialClaim = $account->initialization_origin === 'LEGACY_OPENING'
                        ? $sources['OPENING_RECEIVABLE']->get($account->opening_receivable_id)?->request_result_id
                        : $native->get($account->native_provenance_id)?->creation_command_id;
                    if (! is_string($initialClaim)) {
                        throw new DomainError('FINANCIAL_REPORT_SOURCE_INCONSISTENT', 'Thiếu chứng từ khởi tạo tài khoản.', 409);
                    }
                    $ready = ReportCommittedTime::visible($db, $initialClaim, $knownAt);
                }
                $opening = BigInteger::zero();
                $increase = BigInteger::zero();
                $decrease = BigInteger::zero();
                $sourceRows = [];
                $prefix = [];
                $seenFuture = false;
                foreach ($entries->get($account?->id, collect()) as $entry) {
                    $source = $sources[$entry->source_type]->get($entry->source_id);
                    $claimId = in_array($entry->source_type, ['SETTLEMENT_CORRECTION', 'RETURN_FINANCIAL_RESOLUTION'], true)
                        ? $source?->approve_request_result_id : $source?->request_result_id;
                    if (! is_string($claimId)) {
                        throw new DomainError('FINANCIAL_REPORT_SOURCE_INCONSISTENT', 'Thiếu nguồn hoàn tất của bút toán.', 409);
                    }
                    $committedAt = ReportCommittedTime::of($db, $claimId);
                    if ($this->iso($entry->posted_at) > $filters['as_of'] || $committedAt > $filters['as_of']) {
                        $seenFuture = true;

                        continue;
                    }
                    if ($seenFuture) {
                        throw new DomainError('FINANCIAL_REPORT_HISTORY_ORDER', 'Mốc thời gian không xác định một prefix công nợ liên tục.', 409);
                    }
                    $amount = BigInteger::of($entry->signed_amount);
                    $prefix[] = ['id' => $entry->id, 'sequence' => (string) $entry->sequence, 'amount' => (string) $amount,
                        'posted_at' => $this->iso($entry->posted_at), 'committed_at' => $committedAt, 'source_type' => $entry->source_type, 'source_id' => $entry->source_id];
                    $before = isset($filters['from_at']) ? $this->iso($entry->posted_at) < $filters['from_at']
                        : ($periodIds !== null && ($entry->business_period_id === null || $periods->get($entry->business_period_id)?->start_date < $firstDate));
                    if ($before) {
                        $opening = $opening->plus($amount);

                        continue;
                    }
                    $selected = $periodIds === null || in_array($entry->business_period_id, $periodIds, true);
                    if (isset($filters['to_at']) && $this->iso($entry->posted_at) >= $filters['to_at']) {
                        $selected = false;
                    }
                    if (! $selected) {
                        continue;
                    }
                    if ($amount->isNegative()) {
                        $decrease = $decrease->plus($amount->abs());
                    } else {
                        $increase = $increase->plus($amount);
                    }
                    $sourceRows[] = ['id' => $entry->id, 'type' => $entry->source_type, 'entry_type' => $entry->entry_type,
                        'source_id' => $entry->source_id, 'business_period_id' => $entry->business_period_id,
                        'sequence' => (string) $entry->sequence, 'signed_amount' => (string) $amount, 'posted_at' => $this->iso($entry->posted_at)];
                }
                $movement = $increase->minus($decrease);
                $closing = $opening->plus($movement);
                if ($closing->isNegative()) {
                    throw new DomainError('FINANCIAL_REPORT_SOURCE_INCONSISTENT', 'Khoảng báo cáo không khớp số dư sổ công nợ.', 409);
                }
                $row = ['row_type' => 'ACCOUNT', 'id' => $account?->id, 'site_id' => $site->id, 'site_name' => $site->name,
                    'customer_id' => $customer->id, 'customer_name' => $customer->name, 'customer_code' => $customer->code,
                    'account_id' => $account?->id, 'status' => $ready ? 'READY' : 'NOT_INITIALIZED_AT_AS_OF', 'available' => $ready,
                    'opening_amount' => $ready ? (string) $opening : null, 'increase_amount' => $ready ? (string) $increase : null,
                    'decrease_amount' => $ready ? (string) $decrease : null, 'movement_amount' => $ready ? (string) $movement : null,
                    'closing_amount' => $ready ? (string) $closing : null, 'entries' => $ready ? $sourceRows : []];
                $rows[] = $row;
                $manifest[] = ['customer_id' => $customer->id, 'site_id' => $site->id, 'account_id' => $account?->id,
                    'initialized_at' => $account?->initialized_at, 'known_at' => $knownAt, 'available' => $ready, 'prefix' => $prefix];
                if (! $ready) {
                    $summary['unknown_accounts']++;
                    $summary['complete'] = false;

                    continue;
                }
                $summary['ready_accounts']++;
                foreach (['opening_amount', 'increase_amount', 'decrease_amount', 'movement_amount', 'closing_amount'] as $field) {
                    $summary[$field] = (string) BigInteger::of($summary[$field])->plus($row[$field]);
                }
            }
        }

        return ['summary' => $summary, 'rows' => $rows, 'manifest' => ['accounts' => $manifest]];
    }

    private function iso(string $value): string
    {
        return CarbonImmutable::parse($value, 'UTC')->format('Y-m-d\TH:i:s.u\Z');
    }
}
