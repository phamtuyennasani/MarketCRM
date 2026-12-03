<?php

declare(strict_types=1);

namespace App\Modules\Payments\CashClose\Services;

use App\Models\CashCount;
use App\Modules\Payments\CashClose\Data\CashCloseInput;
use App\Modules\Payments\CashClose\Support\CashCloseGuard as Guard;
use App\Modules\Payments\Refunds\Services\CashProjectionHistory;
use App\Support\Commands\CanonicalPayload;
use App\Support\Commands\CommandContext;
use Brick\Math\BigInteger;

/** Immutable count source proof. Fresh outgoing/receivable membership checks belong to the command context. */
final class CashCountState
{
    public function __construct(private CashCloseRows $rows, private CashCloseClaims $claims, private CanonicalPayload $canonical,
        private CashProjectionHistory $history, private CashAncestry $ancestry, private CashCountSources $sources) {}

    /** @return array<string,mixed> */
    public function read(CashCount $count, string $connection = 'mysql_report', bool $lock = false): array
    {
        return $this->verify($count->id, $connection, $lock);
    }

    /** @return array<string,mixed> */
    public function assertPosting(CashCount $count, CommandContext $context, string $connection = 'mysql'): array
    {
        return $this->verify($count->id, $connection, true, $context);
    }

    /** @return array<string,mixed> */
    private function verify(string $id, string $connection, bool $lock, ?CommandContext $context = null): array
    {
        $count = $this->rows->row('cash_counts', $id, $connection, $lock);
        $cash = $this->rows->row('cash_sessions', $count['cash_session_id'], $connection, $lock);
        $shift = $this->rows->row('shifts', $count['shift_id'], $connection, $lock);
        $stock = $this->rows->row('stock_counts', $count['stock_count_id'], $connection, $lock);
        Guard::check($cash['site_id'] === $count['site_id'] && $cash['shift_id'] === $shift['id'] && $cash['business_period_id'] === $count['business_period_id']
            && $shift['site_id'] === $count['site_id'] && $shift['business_period_id'] === $count['business_period_id']
            && $shift['operating_mode'] === 'STOCK_AND_CASH' && $cash['expected_operating_mode'] === 'STOCK_AND_CASH'
            && $stock['site_id'] === $count['site_id'] && $stock['shift_id'] === $shift['id'] && $stock['business_period_id'] === $count['business_period_id']
            && $stock['cutoff_at'] === $count['cutoff_at'], 'CASH_COUNT_SCOPE');
        $this->ancestry->assertAcyclic($cash['id'], $connection, $lock);
        $source = $count['source_manifest'];
        Guard::check(is_array($source) && ($source['schema'] ?? null) === 1 && $source['cash_session_id'] === $cash['id']
            && $source['site_id'] === $count['site_id'] && $source['shift_id'] === $shift['id'] && $source['business_period_id'] === $count['business_period_id']
            && $source['cash_version'] === $count['cutoff_cash_version'] && $source['cash_sequence'] === $count['cutoff_sequence']
            && $source['expected_amount'] === $count['expected_amount'] && $source['pending_outgoing'] === [], 'CASH_COUNT_CUTOFF');
        $prefix = $this->history->prefix($cash['id'], $count['cutoff_cash_version'], $count['cutoff_sequence'], $connection, $lock);
        Guard::check($prefix['balance'] === $count['expected_amount'], 'CASH_COUNT_CASH_PREFIX');
        $events = array_values(array_filter($this->rows->read('cash_events', $connection, ['cash_session_id' => $cash['id']], $lock),
            fn (array $event): bool => BigInteger::of($event['sequence'])->isLessThanOrEqualTo($count['cutoff_sequence'])));
        usort($events, fn (array $a, array $b): int => BigInteger::of($a['sequence'])->compareTo($b['sequence']));
        Guard::check($this->same($events, $source['events']), 'CASH_COUNT_EVENTS_CHANGED');
        $this->sources->verify($cash, $events, $connection, $lock);
        $financialSource = $source;
        unset($financialSource['begin_claim']);
        Guard::check(hash_equals($count['cutoff_fingerprint'], $this->canonical->hash(['source' => $financialSource, 'accounts' => $count['receivable_manifest']])), 'CASH_COUNT_FINGERPRINT');
        $this->accounts($count, $connection, $lock);
        $this->transitions($count, $stock, $shift, $connection, $lock, $context);
        if ($count['status'] === 'POSTED') {
            $snapshot = $this->rows->row('shift_close_snapshots', $count['shift_close_snapshot_id'], $connection, $lock);
            Guard::check($cash['state'] === 'CLOSED' && $shift['status'] === 'CLOSED' && $stock['status'] === 'POSTED'
                && $snapshot['site_id'] === $count['site_id'] && $snapshot['shift_id'] === $shift['id'] && $snapshot['stock_count_id'] === $stock['id']
                && $snapshot['business_period_id'] === $count['business_period_id'] && $snapshot['cutoff_at'] === $count['cutoff_at']
                && $cash['closed_by'] === $count['posted_by'] && $cash['closed_at'] === $count['posted_at']
                && $snapshot['closed_by'] === $count['posted_by'] && $snapshot['closed_at'] === $count['posted_at'], 'CASH_COUNT_PAIRED_CLOSE');
        } elseif ($count['status'] !== 'CANCELLED') {
            Guard::check($cash['state'] === 'COUNTING' && $shift['status'] === 'COUNTING' && $cash['version'] === $count['cutoff_cash_version']
                && $cash['last_sequence'] === $count['cutoff_sequence'] && $cash['posted_balance'] === $count['expected_amount'], 'CASH_COUNT_STATE');
        } else {
            Guard::check($stock['status'] === 'CANCELLED', 'CASH_COUNT_PAIRED_CANCEL');
        }

        return ['count' => $count, 'cash_session' => $cash, 'shift' => $shift, 'stock_count' => $stock, 'cutoff' => $source];
    }

    /** @param array<string,mixed> $count
     * @param  array<string,mixed>  $stock
     * @param  array<string,mixed>  $shift
     */
    private function transitions(array $count, array $stock, array $shift, string $connection, bool $lock, ?CommandContext $context): void
    {
        $history = $count['current_manifest']['history'] ?? null;
        Guard::check(is_array($history) && array_is_list($history) && count($history) === $count['version'], 'CASH_COUNT_HISTORY');
        if (! is_array($history)) {
            throw new \LogicException('History checked above.');
        }
        $state = 'DRAFT';
        $counted = null;
        $reason = null;
        $denominations = null;
        foreach ($history as $index => $step) {
            $claim = $step['claim'];
            $operation = $claim['operation'];
            $this->claims->verify($step['request_result_id'], $count['site_id'], $claim, $connection, $lock, $context);
            $result = $claim['result'];
            if ($index === 0) {
                Guard::check($operation === 'inventory.stock-count.begin' && $step['request_result_id'] === $count['begin_request_result_id']
                    && $claim['actor_id'] === $count['created_by'] && $result['document_id'] === $stock['id']
                    && $result['cash_count_id'] === $count['id'] && $result['cash_count_version'] === 1 && $result['cash_cutoff_fingerprint'] === $count['cutoff_fingerprint']
                    && $claim['payload']['site_id'] === $count['site_id'] && $claim['payload']['expected_shift_id'] === $shift['id'], 'CASH_COUNT_BEGIN_CLAIM');

                continue;
            }
            $verb = substr($operation, strlen('cash.counts.'));
            if (str_starts_with($operation, 'cash.counts.')) {
                $data = CashCloseInput::count($claim['payload'], $verb);
                Guard::check($data['cash_count_id'] === $count['id'] && $data['expected_version'] === $index, 'CASH_COUNT_TRANSITION_VERSION');
                if ($verb === 'save') {
                    Guard::check($state === 'DRAFT', 'CASH_COUNT_TRANSITION_STATE');
                    $counted = $data['counted_amount'];
                    $reason = $data['reason'];
                    $denominations = $data['denominations'];
                } elseif ($verb === 'submit') {
                    Guard::check($state === 'DRAFT' && $counted !== null, 'CASH_COUNT_TRANSITION_STATE');
                    $state = 'SUBMITTED';
                } elseif ($verb === 'return') {
                    Guard::check($state === 'SUBMITTED', 'CASH_COUNT_TRANSITION_STATE');
                    $state = 'DRAFT';
                } else {
                    Guard::check($verb === 'approve' && $state === 'SUBMITTED' && $counted !== null && ($counted === $count['expected_amount'] || $reason !== null)
                        && $step['request_result_id'] === $count['approve_request_result_id'] && $claim['actor_id'] === $count['approved_by']
                        && $this->same($count['approval_manifest'], $claim), 'CASH_COUNT_APPROVAL');
                    $state = 'APPROVED';
                    Guard::check($count['approved_version'] === $index + 1 && $count['approved_fingerprint'] === $this->approvalFingerprint($count), 'CASH_COUNT_APPROVAL');
                }
                Guard::check($this->same($result, CashCloseClaims::result(['id' => $count['id'], 'status' => $state, 'version' => $index + 1, 'site_id' => $count['site_id']])), 'CASH_COUNT_TRANSITION_RESULT');
            } elseif ($operation === 'inventory.stock-count.cancel') {
                Guard::check($state === 'DRAFT' && $index === count($history) - 1 && $claim['payload']['stock_count_id'] === $stock['id']
                    && $result['document_id'] === $stock['id'], 'CASH_COUNT_CANCEL');
                $state = 'CANCELLED';
            } else {
                Guard::check($operation === 'shifts.close' && $state === 'APPROVED' && $index === count($history) - 1
                    && $step['request_result_id'] === $count['close_request_result_id'] && $claim['actor_id'] === $count['posted_by']
                    && $claim['payload']['shift_id'] === $shift['id'] && $claim['payload']['data']['cash_count_id'] === $count['id']
                    && $claim['payload']['data']['cash_count_version'] === $index && $result['document_id'] === $count['shift_close_snapshot_id']
                    && $result['cash_count_id'] === $count['id'] && $result['cash_count_version'] === $index + 1, 'CASH_COUNT_CLOSE_CLAIM');
                $state = 'POSTED';
            }
        }
        Guard::check($count['status'] === $state && $count['counted_amount'] === $counted && $count['reason'] === $reason
            && (($count['denominations'] === null && $denominations === null) || $this->same($count['denominations'], $denominations)) && $count['current_request_result_id'] === $history[count($history) - 1]['request_result_id'], 'CASH_COUNT_CURRENT_FACTS');
        if ($counted !== null) {
            Guard::check($count['difference_amount'] === (string) BigInteger::of($counted)->minus($count['expected_amount']), 'CASH_COUNT_DIFFERENCE');
        }
    }

    /** @param array<string,mixed> $count */
    public function approvalFingerprint(array $count): string
    {
        return $this->canonical->hash(['cutoff_fingerprint' => $count['cutoff_fingerprint'], 'counted_amount' => $count['counted_amount'],
            'difference_amount' => $count['difference_amount'], 'denominations' => $count['denominations'], 'reason' => $count['reason']]);
    }

    /** @param array<string,mixed> $count */
    private function accounts(array $count, string $connection, bool $lock): void
    {
        foreach ($count['receivable_manifest'] as $account) {
            $current = $this->rows->row('customer_site_accounts', $account['id'], $connection, $lock);
            Guard::check($current['site_id'] === $count['site_id'] && $current['customer_id'] === $account['customer_id'], 'CASH_COUNT_ACCOUNT_SCOPE');
            $prefix = array_values(array_filter($this->rows->read('receivable_entries', $connection, ['account_id' => $account['id']], $lock),
                fn (array $row): bool => BigInteger::of($row['sequence'])->isLessThanOrEqualTo($account['last_sequence'])));
            usort($prefix, fn (array $a, array $b): int => BigInteger::of($a['sequence'])->compareTo($b['sequence']));
            Guard::check($this->same($prefix, $account['entries']), 'CASH_COUNT_ACCOUNT_PREFIX_CHANGED');
            $balance = BigInteger::zero();
            foreach ($prefix as $index => $entry) {
                Guard::check($entry['sequence'] === (string) ($index + 1) && $entry['balance_before'] === (string) $balance, 'CASH_COUNT_ACCOUNT_PREFIX_CHAIN');
                $balance = $balance->plus($entry['signed_amount']);
                Guard::check(! $balance->isNegative() && $entry['balance_after'] === (string) $balance, 'CASH_COUNT_ACCOUNT_PREFIX_CHAIN');
            }
            Guard::check($account['balance'] === (string) $balance && $account['last_sequence'] === (string) count($prefix), 'CASH_COUNT_ACCOUNT_PREFIX_CHAIN');
        }
    }

    private function same(mixed $left, mixed $right): bool
    {
        return is_array($left) && is_array($right) && $this->canonical->hash($left) === $this->canonical->hash($right);
    }
}
