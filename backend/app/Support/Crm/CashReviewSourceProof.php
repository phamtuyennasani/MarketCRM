<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\CashCount;
use App\Models\SaleSettlementSnapshot;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Payments\CashClose\Services\CashCountState;
use App\Modules\Payments\CashClose\Services\CashFundMovementState;
use App\Modules\Payments\Sources\PaymentSourceProof;
use App\Modules\Reporting\Financial\Services\ReportCommittedTime;
use App\Modules\Reporting\Financial\Services\ReportReceiptHistory;
use App\Modules\Reporting\Financial\Services\ReportRefundHistory;
use App\Support\Commands\CanonicalPayload;
use App\Support\Errors\DomainError;
use Brick\Math\BigInteger;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use stdClass;

/** Native typed proof, never arithmetic over unverified cash or receipt headers. */
final readonly class CashReviewSourceProof
{
    public const int LIMIT = 20000;

    public function __construct(private ReportReceiptHistory $receipts, private ReportRefundHistory $refunds,
        private PaymentSourceProof $payments, private CashCountState $counts, private CashFundMovementState $movements,
        private Access $access, private CanonicalPayload $canonical) {}

    /** @param array<string,mixed> $scope
     * @param  array<string,mixed>  $period
     * @return array{rows:list<array<string,mixed>>,summary:array<string,mixed>,queue:array<string,mixed>,fingerprint:string}
     */
    public function capture(Connection $db, User $actor, array $scope, array $period, string $asOf): array
    {
        try {
            return $this->captureSources($db, $actor, $scope, $period, $asOf);
        } catch (DomainError $error) {
            if (str_starts_with($error->errorCode, 'CASH_REVIEW_')) {
                throw $error;
            }
            if ($error->errorCode === 'FINANCIAL_REPORT_LIMIT_EXCEEDED') {
                $this->limit();
            }
            $this->inconsistent();
        } catch (\InvalidArgumentException|\OverflowException|\JsonException) {
            $this->inconsistent();
        }
    }

    /** @param array<string,mixed> $scope
     * @param  array<string,mixed>  $period
     * @return array{rows:list<array<string,mixed>>,summary:array<string,mixed>,queue:array<string,mixed>,fingerprint:string}
     */
    private function captureSources(Connection $db, User $actor, array $scope, array $period, string $asOf): array
    {
        if ($db->getName() !== 'mysql_report' || $db->transactionLevel() < 1) {
            throw new \LogicException('Cash review requires the caller report snapshot.');
        }
        $this->preflight($db, $scope['site_ids']);
        $sites = $db->table('sites')->whereIn('id', $scope['site_ids'])->get(['id', 'code', 'name', 'is_active', 'opening_status'])->keyBy('id');
        $rows = [];
        $manifest = [];
        $lookups = [];
        $totals = ['current_sale' => '0', 'debt_collected' => '0', 'refund_paid' => '0', 'remaining' => '0'];
        $debtCount = 0;
        $paymentAvailable = $scope['payment_site_ids'] !== [] && $period['available'];
        $coverage = $paymentAvailable;
        if ($paymentAvailable) {
            $coverage = $this->coverage($db, $scope['payment_site_ids'], $period['id'], $asOf, $manifest);
            $headers = $db->table('payment_receipts')->whereIn('site_id', $scope['payment_site_ids'])
                ->where('business_period_id', $period['id'])->where('status', 'POSTED')->orderBy('id')->get();
            foreach ($headers as $header) {
                $facts = $this->receipts->read($db, $header->id, $asOf, 'EFFECTIVE');
                if (! ReportCommittedTime::reached($db, $header->request_result_id, $header->posted_at, $asOf)) {
                    continue;
                }
                if (! $facts['available']) {
                    $this->inconsistent();
                }
                $state = $facts['state'];
                $body = $state->body;
                $money = $body['money'];
                $this->add($totals, 'current_sale', $money['current_sale']);
                $this->add($totals, 'debt_collected', $money['debt_collection']);
                if (BigInteger::of($money['debt_collection'])->isPositive()) {
                    $debtCount++;
                }
                $customerAvailable = in_array($header->site_id, $scope['customer_site_ids'], true);
                $saleAvailable = in_array($header->site_id, $scope['sale_site_ids'], true);
                $customerIds = array_values(array_unique(array_column($body['segments'], 'customer_id')));
                $customerId = count($customerIds) === 1 && is_string($customerIds[0]) ? $customerIds[0] : null;
                $mixed = BigInteger::of($money['current_sale'])->isPositive() && BigInteger::of($money['debt_collection'])->isPositive();
                $rows[] = ['id' => 'receipt:'.$header->id, 'document_id' => $header->id,
                    'kind' => $header->kind === 'CHECKOUT' ? 'sale' : 'debt', 'code' => $header->code,
                    'occurred_at' => $this->iso($header->posted_at), 'content' => $header->kind === 'CHECKOUT'
                        ? ($mixed ? 'Thu POS · Bán hàng và thu nợ' : 'Thu POS · Tiền bán hàng') : 'Thu nợ khách sỉ',
                    'creator' => $this->person($db, $header->posted_by, $lookups), 'site' => $this->site($sites->get($header->site_id)),
                    'signed_amount' => $money['retained'], 'components' => ['current_sale' => $money['current_sale'],
                        'debt_collection' => $money['debt_collection'], 'historical_refund' => $money['refund']],
                    'source_version' => $body['source_version'], 'customer_available' => $customerAvailable,
                    'customer' => $customerAvailable ? $this->customer($db, $customerId, $lookups) : null,
                    'sale_available' => $saleAvailable, 'sale' => $saleAvailable ? $this->sale($db, $header->sale_id, $header->site_id, $lookups) : null,
                    'return_id' => null, 'refund_details' => null];
                $manifest['receipts'][$header->id] = $state->manifest();
            }
        }
        // Remaining return obligations deliberately span all periods; actual payouts
        // enter this period's table and KPI only by their own immutable posting period.
        $remainingAvailable = $scope['payment_site_ids'] !== [];
        if ($remainingAvailable) {
            $obligations = $db->table('refund_obligations as o')->join('return_financial_resolutions as r', 'r.id', '=', 'o.source_id')
                ->whereIn('o.site_id', $scope['payment_site_ids'])->where('o.source_type', 'RETURN')->where('r.source_kind', 'RETURN')
                ->whereColumn('r.site_id', 'o.site_id')->orderBy('o.id')->get(['o.id', 'o.site_id', 'r.id as resolution_id', 'r.source_id as return_id', 'r.sale_id', 'r.customer_id']);
            foreach ($obligations as $obligation) {
                $facts = $this->refunds->read($db, $obligation->id, $asOf);
                if (! $facts['available']) {
                    continue;
                }
                $this->add($totals, 'remaining', $facts['current']['remaining_amount']);
                $payouts = $facts['payouts'];
                usort($payouts, static fn (array $a, array $b): int => $a['obligation_version_after'] <=> $b['obligation_version_after']);
                foreach ($payouts as $payoutIndex => $payout) {
                    if (! $paymentAvailable || $payout['business_period_id'] !== $period['id']) {
                        continue;
                    }
                    $this->add($totals, 'refund_paid', $payout['amount']);
                    $customerAvailable = in_array($payout['site_id'], $scope['customer_site_ids'], true);
                    $saleAvailable = in_array($payout['site_id'], $scope['sale_site_ids'], true);
                    $rows[] = ['id' => 'refund:'.$payout['id'], 'document_id' => $payout['id'], 'kind' => 'refund', 'code' => $payout['code'],
                        'occurred_at' => $this->iso($payout['posted_at']), 'content' => 'Chi hoàn trả hàng tại sạp',
                        'creator' => $this->person($db, $payout['cashier_id'], $lookups), 'site' => $this->site($sites->get($payout['site_id'])),
                        'signed_amount' => '-'.$payout['amount'], 'components' => null, 'source_version' => $payout['obligation_version_after'],
                        'customer_available' => $customerAvailable, 'customer' => $customerAvailable ? $this->customer($db, $obligation->customer_id, $lookups) : null,
                        'sale_available' => $saleAvailable, 'sale' => $saleAvailable ? $this->sale($db, $obligation->sale_id, $obligation->site_id, $lookups) : null,
                        'return_id' => $saleAvailable ? $obligation->return_id : null,
                        'refund_details' => ['payout_number' => $payoutIndex + 1, 'obligation_amount' => $facts['creation']['approved_amount'], 'paid_amount' => $payout['amount']]];
                }
                $manifest['refunds'][$obligation->id] = $facts;
            }
        }
        if (count($rows) > self::LIMIT) {
            $this->limit();
        }
        usort($rows, static fn (array $a, array $b): int => strcmp($b['occurred_at'], $a['occurred_at']) ?: strcmp($b['id'], $a['id']));
        $queue = $this->queue($db, $actor, $scope, $sites->all(), $asOf, $manifest, $lookups);
        $pendingAvailable = $queue['counts']['available'] && $queue['remittances']['available'];
        $summary = [
            'current_sale' => ['available' => $paymentAvailable && $coverage, 'amount' => $paymentAvailable && $coverage ? $totals['current_sale'] : null,
                'caption' => ! $paymentAvailable ? 'Chưa đủ dữ liệu theo kỳ' : (! $coverage ? 'Thiếu nguồn thanh toán đầy đủ' : 'Thu ngay tại các sạp')],
            'debt_collected' => ['available' => $paymentAvailable, 'amount' => $paymentAvailable ? $totals['debt_collected'] : null,
                'receipt_count' => $paymentAvailable ? $debtCount : null, 'caption' => $paymentAvailable ? $debtCount.' phiếu thu' : 'Chưa đủ dữ liệu theo kỳ'],
            'refund_paid' => ['available' => $paymentAvailable, 'amount' => $paymentAvailable ? $totals['refund_paid'] : null,
                'remaining_available' => $remainingAvailable, 'remaining_amount' => $remainingAvailable ? $totals['remaining'] : null,
                'caption' => $paymentAvailable ? 'Chi trực tiếp tại sạp' : 'Chưa đủ dữ liệu theo kỳ'],
            'pending' => ['available' => $pendingAvailable, 'count' => $pendingAvailable ? $queue['counts']['total'] + $queue['remittances']['total'] : null,
                'submitted_count' => $pendingAvailable ? $queue['counts']['total'] : null, 'remittance_count' => $pendingAvailable ? $queue['remittances']['total'] : null,
                'caption' => $pendingAvailable ? $queue['counts']['total'].' kiểm quỹ · '.$queue['remittances']['total'].' nộp tiền' : 'Chưa đủ phạm vi hàng chờ'],
        ];

        return ['rows' => $rows, 'summary' => $summary, 'queue' => $queue,
            'fingerprint' => $this->canonical->hash(['manifest' => $manifest, 'rows' => $rows, 'summary' => $summary, 'queue' => $queue])];
    }

    /** @param list<string> $siteIds
     * @param  array<string,mixed>  $manifest
     */
    private function coverage(Connection $db, array $siteIds, string $periodId, string $asOf, array &$manifest): bool
    {
        $covered = [];
        foreach (SaleSettlementSnapshot::on($db->getName())->whereIn('site_id', $siteIds)->where('business_period_id', $periodId)->where('status', 'POSTED')->orderBy('id')->get() as $snapshot) {
            $this->payments->settlement($snapshot, 'POSTED');
            if (ReportCommittedTime::reached($db, $snapshot->request_result_id, $snapshot->posted_at->utc()->format('Y-m-d\TH:i:s.u\Z'), $asOf)) {
                $covered[$snapshot->sale_id] = true;
                $manifest['settlements'][$snapshot->id] = $snapshot->attributesToArray();
            }
        }
        $complete = true;
        $sales = $db->table('sales')->whereIn('site_id', $siteIds)->where('business_period_id', $periodId)->where('status', 'POSTED')->orderBy('id')->get(['id', 'site_id', 'posted_at']);
        foreach ($sales as $sale) {
            $claims = $db->table('request_results')->where('operation', 'sales.post')->where('result_reference', $sale->id)->where('site_id', $sale->site_id)->get(['id']);
            if ($claims->count() !== 1) {
                $this->inconsistent();
            }
            if (! ReportCommittedTime::reached($db, $claims->first()->id, $sale->posted_at, $asOf)) {
                continue;
            }
            $complete = $complete && isset($covered[$sale->id]);
            $manifest['coverage'][$sale->id] = isset($covered[$sale->id]);
        }

        return $complete;
    }

    /** @param array<string,mixed> $scope
     * @param  array<string,stdClass>  $sites
     * @param  array<string,mixed>  $manifest
     * @param  array<string,stdClass|null>  $lookups
     * @return array<string,mixed>
     */
    private function queue(Connection $db, User $actor, array $scope, array $sites, string $asOf, array &$manifest, array &$lookups): array
    {
        $countAvailable = $scope['cash_site_ids'] !== [];
        $countCards = [];
        foreach (CashCount::on($db->getName())->whereIn('site_id', $scope['cash_site_ids'])->where('status', 'SUBMITTED')->orderBy('submitted_at')->orderBy('id')->get() as $model) {
            $graph = $this->counts->read($model, $db->getName());
            $count = $graph['count'];
            if (ReportCommittedTime::of($db, $count['current_request_result_id']) > $asOf) {
                $countAvailable = false;

                continue;
            }
            $site = $sites[$count['site_id']];
            $can = in_array($count['site_id'], $scope['count_approve_site_ids'], true) && $site->is_active && $site->opening_status === 'READY_TO_OPERATE'
                && $graph['shift']['status'] === 'COUNTING' && $this->access->allows($actor, 'cash.count.approve', $count['site_id']);
            $countCards[] = ['id' => $count['id'], 'code' => $count['code'], 'site' => $this->site($site), 'version' => $count['version'],
                'status' => $count['status'], 'shift_id' => $count['shift_id'], 'expected_amount' => $count['expected_amount'],
                'counted_amount' => $count['counted_amount'], 'difference_amount' => $count['difference_amount'],
                'staff' => $this->person($db, $count['submitted_by'], $lookups),
                'denominations' => array_map(static fn (array $row): array => ['denomination' => $row['denomination'], 'quantity' => $row['pieces'],
                    'amount' => (string) BigInteger::of($row['denomination'])->multipliedBy($row['pieces'])], $count['denominations'] ?? []),
                'explanation' => $count['reason'], 'submitted_at' => is_string($count['submitted_at']) ? $this->iso($count['submitted_at']) : null,
                'permissions' => ['approve' => $can, 'return' => $can]];
            $manifest['counts'][$count['id']] = $graph;
        }
        $remitSites = array_values(array_unique([...$scope['cash_site_ids'], ...$scope['remit_site_ids']]));
        $remitAvailable = $remitSites !== [];
        $remitCards = [];
        $headers = $db->table('cash_fund_movements')->whereIn('site_id', $remitSites)->where('recipient_id', $actor->id)
            ->where('status', 'PENDING_CONFIRMATION')->orderBy('created_at')->orderBy('id')->get(['id']);
        foreach ($headers as $header) {
            $state = $this->movements->read($header->id, $db->getName());
            $row = $state->body['movement'];
            if (ReportCommittedTime::of($db, $row['create_request_result_id']) > $asOf) {
                $remitAvailable = false;

                continue;
            }
            $site = $sites[$row['site_id']];
            $cash = $db->table('cash_sessions')->where('id', $row['cash_session_id'])->first(['id', 'state', 'shift_id', 'business_period_id']);
            $shift = $db->table('shifts')->where('id', $row['shift_id'])->first(['id', 'status', 'operating_mode', 'business_period_id']);
            $setting = $db->table('site_payment_settings')->where('site_id', $row['site_id'])->first();
            $batch = $setting?->cutover_batch_id === null ? null : $db->table('receivable_cutover_batches')->where('id', $setting->cutover_batch_id)->first();
            $can = $row['recipient_id'] === $actor->id && in_array($row['site_id'], $scope['remit_site_ids'], true)
                && $this->access->allows($actor, 'cash.remit', $row['site_id']) && $site->is_active && $site->opening_status === 'READY_TO_OPERATE'
                && config('payments.enabled') === true && $setting !== null && $setting->enabled && $batch?->state === 'ACTIVE'
                && $setting->activation_epoch_id !== null && $setting->activation_epoch_id === $batch->activation_epoch_id
                && $cash?->state === 'OPEN' && $shift?->status === 'OPEN' && $shift->operating_mode === 'STOCK_AND_CASH'
                && $cash->shift_id === $shift->id && $cash->business_period_id === $shift->business_period_id;
            $remitCards[] = ['id' => $row['id'], 'code' => $row['code'], 'site' => $this->site($site), 'version' => $row['version'],
                'status' => $row['status'], 'shift_id' => $row['shift_id'], 'amount' => $row['amount'],
                'giver' => $this->person($db, $row['giver_id'], $lookups), 'recipient' => $this->person($db, $row['recipient_id'], $lookups),
                'is_recipient' => $row['recipient_id'] === $actor->id, 'permissions' => ['confirm' => $can]];
            $manifest['movements'][$row['id']] = $state->body;
            $manifest['movement_context'][$row['id']] = ['cash' => (array) $cash, 'shift' => (array) $shift, 'setting' => (array) $setting, 'batch' => (array) $batch];
        }

        return ['counts' => ['available' => $countAvailable, 'total' => $countAvailable ? count($countCards) : null, 'oldest' => $countAvailable ? ($countCards[0] ?? null) : null],
            'remittances' => ['available' => $remitAvailable, 'total' => $remitAvailable ? count($remitCards) : null, 'oldest' => $remitAvailable ? ($remitCards[0] ?? null) : null]];
    }

    /** Bound all source collections before the native readers discover nested graphs.
     * @param  list<string>  $siteIds
     */
    private function preflight(Connection $db, array $siteIds): void
    {
        foreach (['payment_receipts', 'sale_settlement_snapshots', 'settlement_corrections', 'settlement_correction_roots', 'settlement_correction_segments',
            'settlement_correction_postings', 'settlement_correction_account_effects', 'correction_refund_sources', 'refund_obligations', 'refund_payout_intents',
            'refund_payouts', 'return_financial_resolutions', 'cash_sessions', 'cash_sources', 'cash_source_uses', 'cash_events', 'cash_counts', 'cash_fund_movements',
            'cash_handovers', 'cash_handover_lines', 'cash_handover_receipts', 'cash_handover_resolutions', 'receivable_entries', 'customer_site_accounts',
            'sales', 'sale_returns', 'sale_corrections', 'shifts', 'stock_counts', 'shift_close_snapshots', 'request_results', 'stock_movements'] as $table) {
            $this->bound($db->table($table)->whereIn('site_id', $siteIds));
        }
        foreach (['receipt_components' => ['receipt_id', 'payment_receipts'], 'sale_items' => ['sale_id', 'sales'], 'sale_groups' => ['sale_id', 'sales'],
            'sale_return_lines' => ['sale_return_id', 'sale_returns'], 'sale_correction_lines' => ['sale_correction_id', 'sale_corrections'],
            'stock_count_lines' => ['stock_count_id', 'stock_counts']] as $table => [$column, $parent]) {
            $this->bound($db->table($table)->whereIn($column, $db->table($parent)->select('id')->whereIn('site_id', $siteIds)));
        }
        $this->bound($db->table('stock_events')->whereIn('id', $db->table('stock_movements')->select('event_id')->whereIn('site_id', $siteIds)));
    }

    private function bound(Builder $query): void
    {
        if ($query->newQuery()->fromSub((clone $query)->select('id')->limit(self::LIMIT + 1), 'bounded_source')->count() > self::LIMIT) {
            $this->limit();
        }
    }

    /** @param array<string,stdClass|null> $lookups
     * @return array{id:string,name:string}|null
     */
    private function person(Connection $db, ?string $id, array &$lookups): ?array
    {
        $row = $this->lookup($db, 'users', $id, ['id', 'name'], $lookups);

        return $row === null ? null : ['id' => $row->id, 'name' => $row->name];
    }

    /** @param array<string,stdClass|null> $lookups
     * @return array{id:string,code:string,name:string}|null
     */
    private function customer(Connection $db, ?string $id, array &$lookups): ?array
    {
        $row = $this->lookup($db, 'customers', $id, ['id', 'code', 'name'], $lookups);

        return $row === null ? null : ['id' => $row->id, 'code' => $row->code, 'name' => $row->name];
    }

    /** @param array<string,stdClass|null> $lookups
     * @return array{id:string,code:string}|null
     */
    private function sale(Connection $db, ?string $id, string $siteId, array &$lookups): ?array
    {
        $row = $this->lookup($db, 'sales', $id, ['id', 'code'], $lookups, $siteId);

        return $row === null ? null : ['id' => $row->id, 'code' => $row->code];
    }

    /** @param list<string> $columns
     * @param  array<string,stdClass|null>  $cache
     */
    private function lookup(Connection $db, string $table, ?string $id, array $columns, array &$cache, ?string $siteId = null): ?stdClass
    {
        if ($id === null) {
            return null;
        }
        $key = $table.'|'.$siteId.'|'.$id;
        if (! array_key_exists($key, $cache)) {
            $cache[$key] = $db->table($table)->where('id', $id)->when($siteId !== null, static fn (Builder $query): Builder => $query->where('site_id', $siteId))->first($columns);
        }

        return $cache[$key];
    }

    /** @return array{id:string,code:string,name:string} */
    private function site(?stdClass $site): array
    {
        if ($site === null) {
            $this->inconsistent();
        }

        return ['id' => $site->id, 'code' => $site->code, 'name' => $site->name];
    }

    /** @param array<string,string> $amounts */
    private function add(array &$amounts, string $field, string $amount): void
    {
        $amounts[$field] = (string) BigInteger::of($amounts[$field])->plus($amount);
    }

    private function iso(string $value): string
    {
        return CarbonImmutable::parse($value, 'UTC')->format('Y-m-d\TH:i:s.u\Z');
    }

    private function inconsistent(): never
    {
        throw new DomainError('CASH_REVIEW_SOURCE_INCONSISTENT', 'Chứng từ quỹ hoặc phiếu thu chưa khớp nguồn đã ghi sổ.', 409);
    }

    private function limit(): never
    {
        throw new DomainError('CASH_REVIEW_SOURCE_LIMIT', 'Nguồn đối soát vượt 20.000 bản ghi; hãy chọn một sạp để thu hẹp.', 422);
    }
}
