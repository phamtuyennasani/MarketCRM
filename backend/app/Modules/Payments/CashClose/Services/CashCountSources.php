<?php

declare(strict_types=1);

namespace App\Modules\Payments\CashClose\Services;

use App\Models\CashSource;
use App\Modules\Cash\Data\CashData;
use App\Modules\Cash\Queries\CashQuery;
use App\Modules\Payments\CashClose\Support\CashCloseGuard as Guard;
use App\Modules\Payments\Corrections\Services\ReceiptCreationState;
use App\Modules\Payments\Refunds\Services\CashProjectionHistory;
use App\Modules\Payments\Refunds\Services\RefundObligationState;
use App\Modules\Payments\Services\ShiftOpeningClaim;
use App\Support\Commands\CanonicalPayload;
use Brick\Math\BigInteger;
use Illuminate\Contracts\Container\Container;

/** No current reservation dependency. The container is used only for recursive, preflighted ancestor origins. */
final class CashCountSources
{
    public function __construct(private CashCloseRows $rows, private ReceiptCreationState $receipts, private RefundObligationState $obligations,
        private CashFundMovementState $movements, private CanonicalPayload $canonical, private Container $container,
        private ShiftOpeningClaim $openings, private CashProjectionHistory $history) {}

    /** @param array<string,mixed> $cash
     * @param  list<array<string,mixed>>  $events
     */
    public function verify(array $cash, array $events, string $connection, bool $lock): void
    {
        foreach ($events as $event) {
            if ($event['event_type'] === 'CUSTOMER_RECEIPT') {
                $this->receipts->read($event['payment_receipt_id'], $connection, $lock);
                $receipt = $this->rows->row('payment_receipts', $event['payment_receipt_id'], $connection, $lock);
                Guard::check($receipt['cash_event_id'] === $event['id'], 'CASH_COUNT_RECEIPT_ORIGIN');
            } elseif ($event['event_type'] === 'REFUND_PAYOUT') {
                $payout = $this->rows->row('refund_payouts', $event['refund_payout_id'], $connection, $lock);
                $state = $this->obligations->read($payout['obligation_id'], $connection, $lock);
                Guard::check($payout['cash_event_id'] === $event['id'] && in_array($payout['id'], array_column($state->payouts, 'id'), true), 'CASH_COUNT_REFUND_ORIGIN');
            } elseif ($event['event_type'] === 'MID_SHIFT_REMITTANCE') {
                $state = $this->movements->read($event['cash_fund_movement_id'], $connection, $lock);
                Guard::check($state->body['movement']['cash_event_id'] === $event['id'], 'CASH_COUNT_REMITTANCE_ORIGIN');
            } else {
                $this->funding($cash, $event, $connection, $lock);
            }
        }
    }

    /** @param array<string,mixed> $cash
     * @param  array<string,mixed>  $event
     */
    private function funding(array $cash, array $event, string $connection, bool $lock): void
    {
        Guard::check(in_array($event['event_type'], ['OPENING', 'FUNDING'], true), 'CASH_COUNT_EVENT_TYPE');
        $uses = $this->rows->read('cash_source_uses', $connection, ['cash_event_id' => $event['id']], $lock);
        Guard::check($uses !== [], 'CASH_COUNT_SOURCE_USES');
        $total = BigInteger::zero();
        foreach ($uses as $use) {
            $source = $this->rows->row('cash_sources', $use['cash_source_id'], $connection, $lock);
            Guard::check($use['status'] === 'POSTED' && $use['cash_session_id'] === $cash['id'] && $use['purpose'] === $event['event_type']
                && $use['site_id'] === $cash['site_id'] && $use['shift_id'] === $cash['shift_id'] && $use['business_period_id'] === $cash['business_period_id']
                && $use['actor_id'] === $event['actor_id'] && $source['site_id'] === $cash['site_id'] && $source['status'] === 'CONFIRMED'
                && $source['version'] === 1 && $source['confirmed_by'] === $source['receiver_id'] && $source['confirmed_amount'] === $use['amount'], 'CASH_COUNT_FUNDING_SCOPE');
            if ($source['source_kind'] === 'HANDOVER_RECEIPT') {
                $proof = $this->container->make(CashHandoverSourceProof::class);
                $receipt = $proof->fundingReceipt($source['handover_receipt_id'], $cash['site_id'], $cash['id'], $connection, $lock);
                $verifiedUses = $proof->uses($receipt, $connection, $lock);
                Guard::check(in_array($use['id'], array_column($verifiedUses, 'id'), true), 'CASH_COUNT_HANDOVER_USE');
            } else {
                $request = $this->rows->row('request_results', $source['request_result_id'], $connection, $lock);
                Guard::check($request['site_id'] === $cash['site_id'] && $request['actor_user_id'] === $source['confirmed_by'] && $request['posted_at'] !== null, 'CASH_COUNT_FUNDING_CLAIM');
                if ($source['source_kind'] === 'MANAGER_FUNDING_RECEIPT') {
                    $model = CashSource::on($connection)->whereKey($source['id'])->firstOrFail();
                    $payload = CashData::source(array_intersect_key($source, array_flip(['site_id', 'code', 'confirmed_amount', 'giver_id', 'receiver_id', 'evidence_note'])));
                    Guard::check($request['operation'] === 'cash.sources.confirm' && $request['result_reference'] === $source['id']
                        && $request['payload_hash'] === $this->canonical->hash(['site_id' => $source['site_id'], 'payload' => $payload])
                        && $this->canonical->hash($request['result_payload']) === $this->canonical->hash(CashQuery::sourceResult($model)), 'CASH_COUNT_MANAGER_SOURCE_CLAIM');
                } else {
                    Guard::check($source['source_kind'] === 'ZERO_OPENING_COUNT' && $source['confirmed_amount'] === '0' && $source['giver_id'] === null
                        && $event['event_type'] === 'OPENING' && count($uses) === 1 && $source['intended_shift_id'] === $cash['shift_id']
                        && $source['intended_business_period_id'] === $cash['business_period_id'] && $source['receiver_id'] === $cash['opened_by']
                        && $request['operation'] === 'shifts.open' && $request['result_reference'] === $cash['shift_id'], 'CASH_COUNT_ZERO_SOURCE_CLAIM');
                }
            }
            $total = $total->plus($use['amount']);
        }
        Guard::check((string) $total === $event['signed_amount'], 'CASH_COUNT_FUNDING_TOTAL');
        if ($event['event_type'] === 'OPENING') {
            Guard::check($event['source_type'] === 'CASH_SESSION' && $event['source_id'] === $cash['id'] && $event['id'] === $cash['opening_event_id'], 'CASH_COUNT_OPENING_EVENT');
            $claims = $this->rows->read('request_results', $connection, ['operation' => 'shifts.open', 'site_id' => $cash['site_id'],
                'actor_user_id' => $cash['opened_by'], 'result_reference' => $cash['shift_id']], $lock);
            Guard::check(count($claims) === 1, 'CASH_COUNT_OPENING_CLAIM');
            $this->openings->verifyCommitted($claims[0], $this->rows->row('shifts', $cash['shift_id'], $connection, $lock), $cash,
                $this->history->prefix($cash['id'], 1, '1', $connection, $lock), $cash['opening_amount'] === '0' ? [] : array_column($uses, 'cash_source_id'));
        } else {
            Guard::check(count($uses) === 1 && $event['source_type'] === 'CASH_SOURCE_USE' && $event['source_id'] === $uses[0]['id']
                && $event['cash_source_use_id'] === $uses[0]['id'], 'CASH_COUNT_FUNDING_EVENT');
        }
    }
}
