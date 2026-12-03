<?php

declare(strict_types=1);

namespace App\Modules\Payments\CashClose\Services;

use App\Modules\Payments\CashClose\Support\CashCloseGuard as Guard;
use App\Modules\Payments\Refunds\Services\CashProjectionHistory;
use App\Modules\Payments\Services\ShiftOpeningClaim;
use App\Support\Commands\CanonicalPayload;
use Brick\Math\BigInteger;
use DateTimeImmutable;
use DateTimeZone;

/** Immutable origin and historical uses are deliberately separate from a target's current reservation state. */
final class CashHandoverSourceProof
{
    public function __construct(private CashHandoverOrigin $origin, private CashCloseRows $rows,
        private CashProjectionHistory $history, private CashAncestry $ancestry, private CanonicalPayload $canonical, private ShiftOpeningClaim $openings) {}

    /** Origin-only proof, including a confirmed source which has not yet been consumed.
     *
     * @return array<string,mixed>
     */
    public function receipt(string $receiptId, string $connection = 'mysql_report', bool $lock = false): array
    {
        $receipt = $this->rows->row('cash_handover_receipts', $receiptId, $connection, $lock);
        $this->ancestry->assertAcyclic($receipt['source_cash_session_id'], $connection, $lock);
        $graph = $this->origin->read($receipt['handover_id'], $connection, $lock);
        $matches = array_values(array_filter($graph['receipts'], fn (array $row): bool => $row['id'] === $receiptId));
        Guard::check(count($matches) === 1 && $receipt['status'] === 'POSTED' && $receipt['version'] === 1
            && $receipt['destination_type'] === 'NEXT_SHIFT' && $receipt['cash_source_id'] !== null
            && $graph['handover']['status'] === 'SENT' && $graph['count']['count']['status'] === 'POSTED'
            && $graph['count']['cash_session']['state'] === 'CLOSED' && $graph['count']['shift']['status'] === 'CLOSED', 'CASH_HANDOVER_FUNDING_ORIGIN');
        $this->positive($receipt['accepted_amount']);

        return ['id' => $receipt['id'], 'site_id' => $receipt['site_id'], 'cash_session_id' => $receipt['source_cash_session_id'],
            'accepted_amount' => $receipt['accepted_amount'], 'giver_id' => $receipt['giver_id'], 'receiver_id' => $receipt['receiver_id'],
            'confirmed_by' => $receipt['confirmed_by'], 'confirmed_at' => $receipt['confirmed_at'],
            'request_result_id' => $receipt['request_result_id'], 'cash_source_id' => $receipt['cash_source_id'], 'destination_type' => $receipt['destination_type']];
    }

    /**
     * @param  list<string>  $visitedCashSessionIds
     * @return array<string,mixed>
     */
    public function fundingReceipt(string $receiptId, string $targetSiteId, string $targetCashSessionId,
        string $connection = 'mysql_report', bool $lock = false, array $visitedCashSessionIds = []): array
    {
        $receipt = $this->rows->row('cash_handover_receipts', $receiptId, $connection, $lock);
        $target = $this->rows->row('cash_sessions', $targetCashSessionId, $connection, $lock);
        Guard::check($receipt['site_id'] === $targetSiteId && $target['site_id'] === $targetSiteId
            && $receipt['source_cash_session_id'] !== $targetCashSessionId && $target['expected_operating_mode'] === 'STOCK_AND_CASH'
            && in_array($target['state'], ['POSTING', 'OPEN', 'COUNTING', 'CLOSED'], true), 'CASH_HANDOVER_FUNDING_TARGET');
        $this->ancestry->assertAcyclic($receipt['source_cash_session_id'], $connection, $lock, [...$visitedCashSessionIds, $targetCashSessionId]);

        return $this->receipt($receiptId, $connection, $lock);
    }

    /** The caller supplies an origin-proven receipt. This method never calls the origin or the target's live state reader.
     *
     * @param  array<string,mixed>  $receipt
     * @return list<array<string,mixed>>
     */
    public function uses(array $receipt, string $connection = 'mysql_report', bool $lock = false): array
    {
        if ($receipt['destination_type'] === 'MANAGER') {
            Guard::check($receipt['cash_source_id'] === null, 'CASH_HANDOVER_MANAGER_NOT_SOURCE');

            return [];
        }
        Guard::check($receipt['destination_type'] === 'NEXT_SHIFT' && $receipt['cash_source_id'] !== null, 'CASH_HANDOVER_USE_SOURCE');
        $source = $this->rows->row('cash_sources', $receipt['cash_source_id'], $connection, $lock);
        Guard::check($source['source_kind'] === 'HANDOVER_RECEIPT' && $source['handover_receipt_id'] === $receipt['id']
            && $source['handover_destination_type'] === 'NEXT_SHIFT' && $source['site_id'] === $receipt['site_id']
            && $source['confirmed_amount'] === $receipt['accepted_amount'] && $source['receiver_id'] === $receipt['receiver_id']
            && $source['giver_id'] === $receipt['giver_id'] && $source['confirmed_by'] === $receipt['confirmed_by']
            && $source['confirmed_at'] === $receipt['confirmed_at'] && $source['request_result_id'] === $receipt['request_result_id']
            && $source['status'] === 'CONFIRMED' && $source['version'] === 1
            && $source['intended_shift_id'] === null && $source['intended_business_period_id'] === null, 'CASH_HANDOVER_USE_SOURCE');
        $uses = $this->rows->read('cash_source_uses', $connection, ['cash_source_id' => $source['id']], $lock);
        Guard::check(count($uses) <= 1, 'CASH_HANDOVER_USE_ONCE');
        foreach ($uses as $use) {
            $cash = $this->rows->row('cash_sessions', $use['cash_session_id'], $connection, $lock);
            $shift = $this->rows->row('shifts', $cash['shift_id'], $connection, $lock);
            $event = $this->rows->row('cash_events', $use['cash_event_id'], $connection, $lock);
            $sourceCashId = $receipt['source_cash_session_id'] ?? $receipt['cash_session_id'];
            Guard::check($use['status'] === 'POSTED' && $use['amount'] === $receipt['accepted_amount']
                && $use['actor_id'] === $receipt['receiver_id'] && $use['site_id'] === $receipt['site_id']
                && $cash['id'] !== $sourceCashId && $cash['site_id'] === $use['site_id'] && $cash['shift_id'] === $use['shift_id']
                && $cash['business_period_id'] === $use['business_period_id'] && $cash['expected_operating_mode'] === 'STOCK_AND_CASH'
                && in_array($cash['state'], ['OPEN', 'COUNTING', 'CLOSED'], true) && $shift['site_id'] === $cash['site_id']
                && $shift['business_period_id'] === $cash['business_period_id'] && $shift['operating_mode'] === 'STOCK_AND_CASH'
                && $shift['status'] === $cash['state'], 'CASH_HANDOVER_USE_SCOPE');
            Guard::check($event['cash_session_id'] === $cash['id'] && $event['site_id'] === $use['site_id']
                && $event['shift_id'] === $use['shift_id'] && $event['business_period_id'] === $use['business_period_id']
                && $event['actor_id'] === $use['actor_id'] && $event['event_type'] === $use['purpose']
                && $event['payment_receipt_id'] === null && $event['refund_payout_id'] === null && $event['cash_fund_movement_id'] === null,
                'CASH_HANDOVER_USE_EVENT');
            if ($use['purpose'] === 'FUNDING') {
                $this->funding($use, $cash, $event, $connection, $lock);
            } else {
                Guard::check($use['purpose'] === 'OPENING', 'CASH_HANDOVER_USE_PURPOSE');
                $this->opening($use, $cash, $event, $connection, $lock);
            }
        }

        return $uses;
    }

    /**
     * @param array<string,mixed> $use
     * @param array<string,mixed> $cash
     * @param array<string,mixed> $event */
    private function funding(array $use, array $cash, array $event, string $connection, bool $lock): void
    {
        Guard::check($event['source_type'] === 'CASH_SOURCE_USE' && $event['source_id'] === $use['id']
            && $event['cash_source_use_id'] === $use['id'] && $event['signed_amount'] === $use['amount'], 'CASH_HANDOVER_FUNDING_EVENT');
        $version = $this->eventVersion($cash['id'], $event['sequence'], $connection, $lock);
        Guard::check($version > 1, 'CASH_HANDOVER_FUNDING_VERSION');
        $prefix = $this->history->prefix($cash['id'], $version, $event['sequence'], $connection, $lock);
        $before = $this->history->prefix($cash['id'], $version - 1, (string) BigInteger::of($event['sequence'])->minus(1), $connection, $lock);
        Guard::check(BigInteger::of($before['balance'])->plus($use['amount'])->isEqualTo($prefix['balance']), 'CASH_HANDOVER_FUNDING_PREFIX');
        $result = [...$this->sessionResult($cash, $prefix), 'cash_event_id' => $event['id'], 'cash_source_use_id' => $use['id'],
            'cash_source_id' => $use['cash_source_id'], 'funding_amount' => $use['amount']];
        $payload = ['site_id' => $cash['site_id'], 'shift_id' => $cash['shift_id'], 'cash_session_id' => $cash['id'],
            'version' => $version - 1, 'cash_source_id' => $use['cash_source_id']];
        $claims = $this->rows->read('request_results', $connection, ['operation' => 'cash.sessions.fund', 'site_id' => $cash['site_id'],
            'actor_user_id' => $use['actor_id'], 'result_reference' => $cash['id']], $lock);
        $claims = array_values(array_filter($claims, fn (array $claim): bool => ($claim['result_payload']['cash_source_use_id'] ?? null) === $use['id']));
        Guard::check(count($claims) === 1, 'CASH_HANDOVER_FUNDING_CLAIM');
        $this->claim($claims[0], $cash['site_id'], $payload, $result);
    }

    /**
     * @param array<string,mixed> $use
     * @param array<string,mixed> $cash
     * @param array<string,mixed> $event */
    private function opening(array $use, array $cash, array $event, string $connection, bool $lock): void
    {
        Guard::check($event['source_type'] === 'CASH_SESSION' && $event['source_id'] === $cash['id'] && $event['cash_source_use_id'] === null
            && $event['id'] === $cash['opening_event_id'] && $event['sequence'] === '1' && $event['signed_amount'] === $cash['opening_amount']
            && $event['actor_id'] === $cash['opened_by'], 'CASH_HANDOVER_OPENING_EVENT');
        $openingUses = $this->rows->read('cash_source_uses', $connection, ['cash_session_id' => $cash['id'], 'purpose' => 'OPENING'], $lock);
        $total = BigInteger::zero();
        $ids = [];
        foreach ($openingUses as $openingUse) {
            Guard::check($openingUse['status'] === 'POSTED' && $openingUse['cash_event_id'] === $event['id']
                && $openingUse['site_id'] === $cash['site_id'] && $openingUse['shift_id'] === $cash['shift_id']
                && $openingUse['business_period_id'] === $cash['business_period_id'] && $openingUse['actor_id'] === $cash['opened_by'], 'CASH_HANDOVER_OPENING_USES');
            $this->positive($openingUse['amount']);
            $total = $total->plus($openingUse['amount']);
            $ids[] = $openingUse['cash_source_id'];
        }
        sort($ids, SORT_STRING);
        Guard::check($total->isEqualTo($cash['opening_amount']), 'CASH_HANDOVER_OPENING_TOTAL');
        $prefix = $this->history->prefix($cash['id'], 1, '1', $connection, $lock);
        $claims = $this->rows->read('request_results', $connection, ['operation' => 'shifts.open', 'site_id' => $cash['site_id'],
            'actor_user_id' => $cash['opened_by'], 'result_reference' => $cash['shift_id']], $lock);
        Guard::check(count($claims) === 1, 'CASH_HANDOVER_OPENING_CLAIM');
        $shift = $this->rows->row('shifts', $cash['shift_id'], $connection, $lock);
        $this->openings->verifyCommitted($claims[0], $shift, $cash, $prefix, $ids);
    }

    /** Corrections consume financial versions without consuming cash-event sequence numbers. */
    private function eventVersion(string $cashId, string $sequence, string $connection, bool $lock): int
    {
        Guard::check(preg_match('/\A[1-9][0-9]{0,19}\z/D', $sequence) === 1, 'CASH_HANDOVER_EVENT_SEQUENCE');
        $version = BigInteger::of($sequence);
        foreach ($this->rows->read('settlement_corrections', $connection, ['cash_effect_session_id' => $cashId, 'cash_projection_applied' => true], $lock) as $correction) {
            $captured = $correction['posting_manifest']['cash']['sequence'] ?? null;
            Guard::check(is_string($captured) && preg_match('/\A[1-9][0-9]{0,19}\z/D', $captured) === 1, 'CASH_HANDOVER_CORRECTION_PREFIX');
            if (BigInteger::of($captured)->isLessThan($sequence)) {
                $version = $version->plus(1);
            }
        }
        Guard::check($version->isLessThanOrEqualTo('4294967295'), 'CASH_HANDOVER_EVENT_VERSION');

        return $version->toInt();
    }

    /**
     * @param array<string,mixed> $claim
     * @param array<string,mixed> $payload
     * @param array<string,mixed> $result */
    private function claim(array $claim, string $siteId, array $payload, array $result): void
    {
        Guard::check($claim['posted_at'] !== null && $claim['payload_hash'] === $this->canonical->hash(['site_id' => $siteId, 'payload' => $payload])
            && $this->canonical->hash($claim['result_payload']) === $this->canonical->hash($result), 'CASH_HANDOVER_USE_CLAIM');
    }

    /**
     * @param  array<string,mixed>  $cash
     * @param  array{balance:string,version:int,sequence:string}  $prefix
     * @return array<string,mixed>
     */
    private function sessionResult(array $cash, array $prefix): array
    {
        return ['document_id' => $cash['id'], 'type' => 'CASH_SESSION', 'cash_session_id' => $cash['id'], 'site_id' => $cash['site_id'],
            'shift_id' => $cash['shift_id'], 'business_period_id' => $cash['business_period_id'], 'responsible_user_id' => $cash['responsible_user_id'],
            'state' => 'OPEN', 'version' => $prefix['version'], 'opening_amount' => $cash['opening_amount'], 'posted_balance' => $prefix['balance'],
            'last_sequence' => $prefix['sequence'], 'opening_event_id' => $cash['opening_event_id'], 'opened_by' => $cash['opened_by'],
            'opened_at' => (new DateTimeImmutable($cash['opened_at'], new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.u\Z')];
    }

    private function positive(mixed $amount): void
    {
        Guard::check(is_string($amount) && preg_match('/\A[1-9][0-9]{0,19}\z/D', $amount) === 1, 'CASH_HANDOVER_POSITIVE_AMOUNT');
    }
}
