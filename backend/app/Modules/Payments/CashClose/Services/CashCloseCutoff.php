<?php

declare(strict_types=1);

namespace App\Modules\Payments\CashClose\Services;

use App\Models\CashSession;
use App\Models\Customer;
use App\Models\CustomerSiteAccount;
use App\Models\Shift;
use App\Modules\Payments\CashClose\Support\CashCloseGuard as Guard;
use App\Modules\Payments\Refunds\Services\CashReservationState;
use App\Modules\Receivables\Queries\ReconcileReceivablesQuery;
use App\Support\Commands\CanonicalPayload;
use App\Support\Errors\DomainError;
use Brick\Math\BigInteger;
use Illuminate\Support\Facades\DB;

/** Financial cutoff is collected before lot locks, while Site serializes all writers at this site. */
final class CashCloseCutoff
{
    public function __construct(private CashCloseRows $rows, private CashReservationState $reservations,
        private ReconcileReceivablesQuery $receivables, private CanonicalPayload $canonical) {}

    /** @return array<string,mixed> */
    public function capture(Shift $shift, CashSession $cash, string $connection = 'mysql', bool $lock = true): array
    {
        $accounts = CustomerSiteAccount::on($connection)->where('site_id', $shift->site_id)->orderBy('id')->get();
        Customer::on($connection)->whereIn('id', $accounts->pluck('customer_id'))->orderBy('id')->when($lock, fn ($q) => $q->lockForUpdate())->get();
        $accounts = CustomerSiteAccount::on($connection)->where('site_id', $shift->site_id)->orderBy('id')->when($lock, fn ($q) => $q->lockForUpdate())->get();
        Guard::check($this->receivables->inSnapshot(DB::connection($connection), $shift->site_id) === [], 'CASH_COUNT_RECEIVABLES_INCONSISTENT');
        $reservation = $this->reservations->read($cash->id, $connection, $lock);
        if ($reservation->body['pending_count'] !== 0) {
            throw new DomainError('CASH_COUNT_PENDING_OUTGOING', 'Còn khoản hoàn tiền hoặc nộp quản lý đang chờ xác minh đã giao hay chưa. Xác nhận số thực giao; chỉ hủy khi đã xác minh hoàn toàn chưa giao, rồi bắt đầu kiểm đếm lại.', 409);
        }
        $events = $this->rows->read('cash_events', $connection, ['cash_session_id' => $cash->id], $lock);
        usort($events, fn (array $a, array $b): int => BigInteger::of($a['sequence'])->compareTo($b['sequence']));
        $corrections = $this->rows->read('settlement_corrections', $connection, ['cash_effect_session_id' => $cash->id, 'cash_projection_applied' => true], $lock);
        $totals = ['opening_amount' => '0', 'retained_receipts_amount' => '0', 'funding_amount' => '0', 'actual_payout_amount' => '0',
            'actual_remittance_amount' => '0', 'applied_same_origin_correction_delta' => '0'];
        foreach ($events as $event) {
            $field = match ($event['event_type']) {
                'OPENING' => 'opening_amount', 'CUSTOMER_RECEIPT' => 'retained_receipts_amount', 'FUNDING' => 'funding_amount',
                'REFUND_PAYOUT' => 'actual_payout_amount', 'MID_SHIFT_REMITTANCE' => 'actual_remittance_amount',
                default => throw new \LogicException('Verified cash event has unsupported type.'),
            };
            $amount = BigInteger::of($event['signed_amount']);
            $totals[$field] = (string) BigInteger::of($totals[$field])->plus($amount->abs());
        }
        $correctionFacts = [];
        foreach ($corrections as $correction) {
            $totals['applied_same_origin_correction_delta'] = (string) BigInteger::of($totals['applied_same_origin_correction_delta'])->plus($correction['cash_delta']);
            $correctionFacts[] = array_intersect_key($correction, array_flip(['id', 'receipt_id', 'source_version', 'cash_delta', 'cash_effect_session_id',
                'cash_version_before', 'cash_version_after', 'projection_before', 'projection_after', 'approve_request_result_id']));
        }
        $accountFacts = [];
        foreach ($accounts as $account) {
            $entries = $this->rows->read('receivable_entries', $connection, ['account_id' => $account->id], $lock);
            usort($entries, fn (array $a, array $b): int => BigInteger::of($a['sequence'])->compareTo($b['sequence']));
            $accountFacts[] = ['id' => $account->id, 'customer_id' => $account->customer_id, 'site_id' => $account->site_id,
                'initialization_status' => $account->initialization_status, 'balance' => $account->balance, 'version' => $account->version,
                'last_sequence' => (string) $account->last_sequence, 'entries' => $entries];
        }
        $source = ['schema' => 1, 'cash_session_id' => $cash->id, 'site_id' => $shift->site_id, 'shift_id' => $shift->id,
            'business_period_id' => $shift->business_period_id, 'responsible_user_id' => $cash->responsible_user_id,
            'cash_version' => $cash->version, 'cash_sequence' => $cash->last_sequence, 'expected_amount' => $cash->posted_balance,
            'events' => $events, 'corrections' => $correctionFacts, 'totals' => $totals, 'pending_outgoing' => []];

        return ['source_manifest' => $source, 'receivable_manifest' => $accountFacts,
            'cutoff_fingerprint' => $this->canonical->hash(['source' => $source, 'accounts' => $accountFacts])];
    }

    /** Old account balances may progress after CLOSED; only the recorded immutable prefix remains bound.
     * @param  array<string,mixed>  $count
     */
    public function historicalAccounts(array $count, string $connection, bool $lock): void
    {
        foreach ($count['receivable_manifest'] as $account) {
            $current = $this->rows->row('customer_site_accounts', $account['id'], $connection, $lock);
            Guard::check($current['customer_id'] === $account['customer_id'] && $current['site_id'] === $count['site_id'], 'CASH_COUNT_ACCOUNT_SCOPE');
            $rows = $this->rows->read('receivable_entries', $connection, ['account_id' => $account['id']], $lock);
            $prefix = array_values(array_filter($rows, fn (array $row): bool => BigInteger::of($row['sequence'])->isLessThanOrEqualTo($account['last_sequence'])));
            usort($prefix, fn (array $a, array $b): int => BigInteger::of($a['sequence'])->compareTo($b['sequence']));
            Guard::check($this->canonical->hash($prefix) === $this->canonical->hash($account['entries']), 'CASH_COUNT_ACCOUNT_PREFIX_CHANGED');
            $balance = BigInteger::zero();
            foreach ($prefix as $index => $entry) {
                Guard::check($entry['sequence'] === (string) ($index + 1) && $entry['balance_before'] === (string) $balance, 'CASH_COUNT_ACCOUNT_PREFIX_CHAIN');
                $balance = $balance->plus($entry['signed_amount']);
                Guard::check(! $balance->isNegative() && $entry['balance_after'] === (string) $balance, 'CASH_COUNT_ACCOUNT_PREFIX_CHAIN');
            }
            Guard::check($account['last_sequence'] === (string) count($prefix) && $account['balance'] === (string) $balance, 'CASH_COUNT_ACCOUNT_PREFIX_CHAIN');
        }
    }
}
