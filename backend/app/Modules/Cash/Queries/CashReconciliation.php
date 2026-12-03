<?php

declare(strict_types=1);

namespace App\Modules\Cash\Queries;

use App\Models\CashCount;
use App\Models\CashEvent;
use App\Models\CashFundMovement;
use App\Models\CashHandover;
use App\Models\CashSession;
use App\Models\CashSource;
use App\Models\CashSourceUse;
use App\Models\PaymentReceipt;
use App\Models\RefundObligation;
use App\Models\RefundPayout;
use App\Models\RequestResult;
use App\Models\SettlementCorrection;
use App\Models\Shift;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\CashClose\Services\CashCountState;
use App\Modules\Payments\CashClose\Services\CashFundMovementState;
use App\Modules\Payments\CashClose\Services\CashHandoverSourceProof;
use App\Modules\Payments\CashClose\Services\CashHandoverState;
use App\Modules\Payments\Corrections\Services\EffectiveReceiptState;
use App\Modules\Payments\PaymentRuntime;
use App\Modules\Payments\Refunds\Services\CashReservationState;
use App\Modules\Payments\Refunds\Services\RefundObligationState;
use App\Modules\Payments\Services\ShiftOpeningClaim;
use App\Support\Errors\DomainError;
use Brick\Math\BigDecimal;
use InvalidArgumentException;
use OverflowException;

/** Source -> use -> event and event -> source, plus the independent session projection. */
final class CashReconciliation
{
    public function __construct(private ReadSnapshot $snapshots, private PaymentRuntime $runtime, private EffectiveReceiptState $corrections,
        private RefundObligationState $refunds, private CashFundMovementState $movements,
        private CashHandoverSourceProof $handovers, private CashReservationState $reservations,
        private CashCountState $counts, private CashHandoverState $handoverStates, private ShiftOpeningClaim $openings) {}

    /** @return array{ok:bool,counts:array<string,int>,mismatches:list<array{code:string,id:string}>} */
    public function reconcile(): array
    {
        // Do not probe Schema::hasTable or query a financial model on core.
        $this->runtime->assertFull();

        return $this->snapshots->run(function (): array {
            $sources = CashSource::on('mysql_report')->orderBy('id')->get()->keyBy('id');
            $sessions = CashSession::on('mysql_report')->orderBy('id')->get()->keyBy('id');
            $uses = CashSourceUse::on('mysql_report')->orderBy('id')->get()->keyBy('id');
            $events = CashEvent::on('mysql_report')->orderBy('cash_session_id')->orderBy('sequence')->get()->keyBy('id');
            $receipts = PaymentReceipt::on('mysql_report')->orderBy('id')->get()->keyBy('id');
            $corrections = SettlementCorrection::on('mysql_report')->orderBy('id')->get()->keyBy('id');
            $payouts = RefundPayout::on('mysql_report')->orderBy('id')->get()->keyBy('id');
            $obligations = RefundObligation::on('mysql_report')->orderBy('id')->get()->keyBy('id');
            $movements = CashFundMovement::on('mysql_report')->orderBy('id')->get()->keyBy('id');
            $counts = CashCount::on('mysql_report')->orderBy('id')->get();
            $handovers = CashHandover::on('mysql_report')->orderBy('id')->get();
            $shifts = Shift::on('mysql_report')->whereIn('id', $sessions->pluck('shift_id'))->get()->keyBy('id');
            $requests = RequestResult::on('mysql_report')->whereIn('id', $sources->pluck('request_result_id')->filter())->get()->keyBy('id');
            $mismatches = [];
            $check = static function (bool $valid, string $code, string $id) use (&$mismatches): void {
                if (! $valid) {
                    $mismatches[] = ['code' => $code, 'id' => $id];
                }
            };
            foreach ($sources as $source) {
                $sourceUses = $uses->where('cash_source_id', $source->id);
                $check($source->status === 'CONFIRMED' && $source->version === 1 && $source->confirmed_by === $source->receiver_id
                    && trim($source->evidence_note) !== '', 'CASH_SOURCE_CONFIRMATION', $source->id);
                $check($sourceUses->count() <= 1, 'CASH_SOURCE_REUSED', $source->id);
                $zero = $source->source_kind === 'ZERO_OPENING_COUNT';
                $manager = $source->source_kind === 'MANAGER_FUNDING_RECEIPT';
                $handover = $source->source_kind === 'HANDOVER_RECEIPT';
                $check(($zero && BigDecimal::of($source->confirmed_amount)->isZero() && $source->giver_id === null
                        && $source->intended_shift_id !== null && $source->intended_business_period_id !== null && $sourceUses->count() === 1)
                    || (($manager || $handover) && BigDecimal::of($source->confirmed_amount)->isPositive() && $source->giver_id !== null
                        && $source->intended_shift_id === null && $source->intended_business_period_id === null), 'CASH_SOURCE_KIND', $source->id);
                $request = $requests->get($source->request_result_id);
                if ($handover) {
                    try {
                        $receipt = $this->handovers->receipt($source->handover_receipt_id, 'mysql_report');
                        $this->handovers->uses($receipt, 'mysql_report');
                        $check($source->handover_destination_type === 'NEXT_SHIFT' && $receipt['cash_source_id'] === $source->id
                            && $receipt['accepted_amount'] === $source->confirmed_amount && $receipt['site_id'] === $source->site_id
                            && $receipt['receiver_id'] === $source->receiver_id && $receipt['giver_id'] === $source->giver_id
                            && $receipt['confirmed_by'] === $source->confirmed_by
                            && $receipt['confirmed_at'] === $source->confirmed_at->format('Y-m-d H:i:s.u')
                            && $receipt['request_result_id'] === $source->request_result_id, 'CASH_HANDOVER_SOURCE_ORIGIN', $source->id);
                        $check($request !== null && $request->posted_at !== null && $request->site_id === $source->site_id
                            && $request->actor_user_id === $source->confirmed_by && $request->result_reference === $receipt['id'],
                            'CASH_SOURCE_COMMAND_PROOF', $source->id);
                    } catch (DomainError $error) {
                        $check(false, $error->errorCode, $source->id);
                    }

                    continue;
                }
                $check($source->handover_receipt_id === null && $source->handover_destination_type === null, 'CASH_SOURCE_TYPED_ORIGIN', $source->id);
                $check($request !== null && $request->posted_at !== null && $request->site_id === $source->site_id && $request->actor_user_id === $source->confirmed_by
                    && $request->operation === ($zero ? 'shifts.open' : 'cash.sources.confirm')
                    && $request->result_reference === ($zero ? $source->intended_shift_id : $source->id), 'CASH_SOURCE_COMMAND_PROOF', $source->id);
                if ($zero && $request !== null && ($use = $sourceUses->first()) !== null
                    && ($cash = $sessions->get($use->cash_session_id)) !== null && ($shift = $shifts->get($cash->shift_id)) !== null) {
                    try {
                        $this->openings->verifyCommitted($request->attributesToArray(), $shift->attributesToArray(), $cash->attributesToArray(),
                            ['balance' => $cash->opening_amount, 'version' => 1, 'sequence' => '1'], []);
                    } catch (DomainError $error) {
                        $check(false, $error->errorCode, $source->id);
                    }
                }
            }
            foreach ($uses as $use) {
                $source = $sources->get($use->cash_source_id);
                $session = $sessions->get($use->cash_session_id);
                $event = $events->get($use->cash_event_id);
                $check($use->status === 'POSTED' && $event !== null, 'CASH_USE_NOT_POSTED', $use->id);
                $check($source !== null && $source->site_id === $use->site_id
                    && BigDecimal::of($source->confirmed_amount)->isEqualTo($use->amount)
                    && ! $source->confirmed_at->isAfter($use->posted_at), 'CASH_USE_SOURCE_AMOUNT', $use->id);
                $check($session !== null && $session->site_id === $use->site_id && $session->shift_id === $use->shift_id
                    && $session->business_period_id === $use->business_period_id, 'CASH_USE_SESSION_SCOPE', $use->id);
                $check($event !== null && $event->cash_session_id === $use->cash_session_id && $event->site_id === $use->site_id
                    && $event->shift_id === $use->shift_id && $event->business_period_id === $use->business_period_id
                    && $event->event_type === $use->purpose && $event->actor_id === $use->actor_id, 'CASH_USE_EVENT_SCOPE', $use->id);
                if ($source?->source_kind === 'ZERO_OPENING_COUNT') {
                    $check($use->purpose === 'OPENING' && $source->intended_shift_id === $use->shift_id && $source->intended_business_period_id === $use->business_period_id
                        && $source->receiver_id === $use->actor_id && $session?->opened_by === $use->actor_id, 'CASH_ZERO_USE_PROOF', $use->id);
                }
                if ($source?->source_kind === 'HANDOVER_RECEIPT') {
                    $check($source->receiver_id === $use->actor_id, 'CASH_HANDOVER_RECEIVER', $use->id);
                    try {
                        $this->handovers->fundingReceipt($source->handover_receipt_id, $use->site_id, $use->cash_session_id, 'mysql_report', false, [$use->cash_session_id]);
                    } catch (DomainError $error) {
                        $check(false, $error->errorCode, $use->id);
                    }
                }
                if ($use->purpose === 'FUNDING') {
                    $check(in_array($source?->source_kind, ['MANAGER_FUNDING_RECEIPT', 'HANDOVER_RECEIPT'], true) && $event !== null && $event->source_type === 'CASH_SOURCE_USE'
                        && $event->source_id === $use->id && $event->cash_source_use_id === $use->id
                        && BigDecimal::of($event->signed_amount)->isEqualTo($use->amount), 'CASH_FUNDING_USE_PROOF', $use->id);
                } elseif ($use->purpose !== 'OPENING') {
                    $check(false, 'CASH_USE_UNSUPPORTED', $use->id);
                }
            }
            foreach ($events as $event) {
                $session = $sessions->get($event->cash_session_id);
                $check($session !== null && $session->site_id === $event->site_id && $session->shift_id === $event->shift_id
                    && $session->business_period_id === $event->business_period_id, 'CASH_EVENT_SESSION_SCOPE', $event->id);
                $linked = $uses->where('cash_event_id', $event->id);
                if ($event->event_type === 'OPENING') {
                    $total = BigDecimal::zero();
                    foreach ($linked as $use) {
                        $total = $total->plus($use->amount);
                    }
                    $check($event->source_type === 'CASH_SESSION' && $event->source_id === $event->cash_session_id && $event->cash_source_use_id === null && $event->payment_receipt_id === null
                        && $session?->opening_event_id === $event->id && $session->opened_by === $event->actor_id
                        && $linked->isNotEmpty() && $linked->every(fn (CashSourceUse $use): bool => $use->purpose === 'OPENING')
                        && $total->isEqualTo($event->signed_amount) && $total->isEqualTo($session->opening_amount), 'CASH_OPENING_EVENT_PROOF', $event->id);
                } elseif ($event->event_type === 'FUNDING') {
                    $use = $uses->get($event->cash_source_use_id);
                    $check($linked->count() === 1 && $use !== null && $use->cash_event_id === $event->id && $use->purpose === 'FUNDING'
                        && $event->source_type === 'CASH_SOURCE_USE' && $event->source_id === $use->id
                        && $event->payment_receipt_id === null
                        && BigDecimal::of($event->signed_amount)->isEqualTo($use->amount) && BigDecimal::of($event->signed_amount)->isPositive(), 'CASH_FUNDING_EVENT_PROOF', $event->id);
                } elseif ($event->event_type === 'CUSTOMER_RECEIPT') {
                    $receipt = $receipts->get($event->payment_receipt_id);
                    $check($receipt !== null && $receipt->status === 'POSTED' && $receipt->cash_event_id === $event->id
                        && $event->source_type === 'PAYMENT_RECEIPT' && $event->source_id === $receipt->id && $event->cash_source_use_id === null
                        && $event->cash_session_id === $receipt->cash_session_id && $event->site_id === $receipt->site_id && $event->shift_id === $receipt->shift_id
                        && $event->business_period_id === $receipt->business_period_id && $event->actor_id === $receipt->posted_by
                        && $event->signed_amount === $receipt->retained_amount && BigDecimal::of($event->signed_amount)->isPositive()
                        && $linked->isEmpty(), 'CASH_RECEIPT_EVENT_PROOF', $event->id);
                } elseif ($event->event_type === 'REFUND_PAYOUT') {
                    $payout = $payouts->get($event->refund_payout_id);
                    $check($payout !== null && $payout->status === 'POSTED' && $payout->cash_event_id === $event->id
                        && $event->source_type === 'REFUND_PAYOUT' && $event->source_id === $payout->id
                        && $event->cash_source_use_id === null && $event->payment_receipt_id === null && $linked->isEmpty()
                        && $event->cash_session_id === $payout->cash_session_id && $event->site_id === $payout->site_id
                        && $event->shift_id === $payout->shift_id && $event->business_period_id === $payout->business_period_id
                        && $event->actor_id === $payout->cashier_id && $event->signed_amount === '-'.$payout->amount,
                        'REFUND_PAYOUT_EVENT_PROOF', $event->id);
                } elseif ($event->event_type === 'MID_SHIFT_REMITTANCE') {
                    $movement = $movements->get($event->cash_fund_movement_id);
                    $check($movement !== null && $movement->status === 'POSTED' && $movement->cash_event_id === $event->id
                        && $event->source_type === 'CASH_FUND_MOVEMENT' && $event->source_id === $movement->id
                        && $event->cash_source_use_id === null && $event->payment_receipt_id === null && $event->refund_payout_id === null
                        && $linked->isEmpty() && $event->cash_session_id === $movement->cash_session_id && $event->site_id === $movement->site_id
                        && $event->shift_id === $movement->shift_id && $event->business_period_id === $movement->business_period_id
                        && $event->actor_id === $movement->recipient_id && $event->signed_amount === '-'.$movement->actual_amount,
                        'CASH_REMITTANCE_EVENT_PROOF', $event->id);
                } else {
                    $check(false, 'CASH_EVENT_UNSUPPORTED', $event->id);
                }
            }
            // Every persisted customer receipt must independently prove its one cash event.
            foreach ($receipts as $receipt) {
                try {
                    $this->corrections->read($receipt->id, 'mysql_report');
                } catch (DomainError $error) {
                    $check(false, $error->errorCode, $receipt->id);
                } catch (InvalidArgumentException|OverflowException) {
                    $check(false, 'PAYMENT_RECEIPT_MATH_INVALID', $receipt->id);
                }
            }
            foreach ($corrections as $correction) {
                $check($receipts->has($correction->receipt_id), 'CORRECTION_RECEIPT_MISSING', $correction->id);
                if ($correction->cash_projection_applied) {
                    $check($correction->status === 'POSTED' && $sessions->has($correction->cash_effect_session_id), 'CORRECTION_CASH_SESSION_MISSING', $correction->id);
                }
            }
            foreach ($obligations as $obligation) {
                try {
                    $this->refunds->read($obligation->id, 'mysql_report');
                } catch (DomainError $error) {
                    $check(false, $error->errorCode, $obligation->id);
                } catch (InvalidArgumentException|OverflowException) {
                    $check(false, 'REFUND_MATH_INVALID', $obligation->id);
                }
            }
            foreach ($payouts as $payout) {
                $check($obligations->has($payout->obligation_id) && $payout->status === 'POSTED' && $events->has($payout->cash_event_id),
                    'REFUND_PAYOUT_ORIGIN_MISSING', $payout->id);
            }
            foreach ($movements as $movement) {
                try {
                    $this->movements->read($movement->id, 'mysql_report');
                } catch (DomainError $error) {
                    $check(false, $error->errorCode, $movement->id);
                } catch (InvalidArgumentException|OverflowException) {
                    $check(false, 'CASH_MOVEMENT_MATH_INVALID', $movement->id);
                }
            }
            // A MANAGER/RETAINED handover may have no funding source at all;
            // verify every persisted custody/count graph independently of sources.
            foreach ($counts as $count) {
                try {
                    $this->counts->read($count, 'mysql_report');
                } catch (DomainError $error) {
                    $check(false, $error->errorCode, $count->id);
                } catch (InvalidArgumentException|OverflowException) {
                    $check(false, 'CASH_COUNT_MATH_INVALID', $count->id);
                }
            }
            foreach ($handovers as $handover) {
                try {
                    $this->handoverStates->read($handover, 'mysql_report');
                } catch (DomainError $error) {
                    $check(false, $error->errorCode, $handover->id);
                } catch (InvalidArgumentException|OverflowException) {
                    $check(false, 'CASH_HANDOVER_MATH_INVALID', $handover->id);
                }
            }
            foreach ($sessions as $session) {
                try {
                    $this->reservations->read($session->id, 'mysql_report');
                } catch (DomainError $error) {
                    $check(false, $error->errorCode, $session->id);
                } catch (InvalidArgumentException|OverflowException) {
                    $check(false, 'CASH_RESERVATION_MATH_INVALID', $session->id);
                }
                $shift = $shifts->get($session->shift_id);
                $check($shift !== null && $shift->site_id === $session->site_id && $shift->business_period_id === $session->business_period_id
                    && $shift->operating_mode === 'STOCK_AND_CASH' && $session->expected_operating_mode === 'STOCK_AND_CASH'
                    && $shift->responsible_user_id === $session->responsible_user_id, 'CASH_SESSION_SHIFT_SCOPE', $session->id);
                $expectedShiftState = match ($session->state) {
                    'OPEN' => 'OPEN', 'COUNTING' => 'COUNTING', 'CLOSED' => 'CLOSED', default => null,
                };
                $check($expectedShiftState !== null && $shift?->status === $expectedShiftState, 'CASH_SESSION_STATE', $session->id);
                $sessionEvents = $events->where('cash_session_id', $session->id)->sortBy('sequence')->values();
                $openingEvents = $sessionEvents->where('event_type', 'OPENING');
                $check($openingEvents->count() === 1 && $openingEvents->first()?->id === $session->opening_event_id
                    && $sessionEvents->first()?->event_type === 'OPENING', 'CASH_OPENING_COMPLETENESS', $session->id);
                $total = BigDecimal::zero();
                foreach ($sessionEvents as $index => $event) {
                    $check($event->sequence === (string) ($index + 1), 'CASH_SEQUENCE_GAP', $event->id);
                    $total = $total->plus($event->signed_amount);
                }
                // A verified same-OPEN-session correction changes the projection without
                // creating another actual cash event or advancing the event sequence.
                foreach ($corrections->where('status', 'POSTED')->where('cash_projection_applied', true)
                    ->where('cash_effect_session_id', $session->id) as $correction) {
                    $total = $total->plus($correction->cash_delta);
                }
                $check($session->last_sequence === (string) $sessionEvents->count() && $total->isEqualTo($session->posted_balance), 'CASH_SESSION_PROJECTION', $session->id);
                $openingUses = $uses->where('cash_session_id', $session->id)->where('purpose', 'OPENING');
                $openingTotal = BigDecimal::zero();
                foreach ($openingUses as $use) {
                    $openingTotal = $openingTotal->plus($use->amount);
                }
                $check($openingUses->isNotEmpty() && $openingTotal->isEqualTo($session->opening_amount)
                    && ($openingTotal->isZero() ? $openingUses->count() === 1 : $openingUses->every(fn (CashSourceUse $use): bool => BigDecimal::of($use->amount)->isPositive())), 'CASH_OPENING_USES_TOTAL', $session->id);
            }

            return ['ok' => $mismatches === [], 'counts' => ['sources' => $sources->count(), 'sessions' => $sessions->count(), 'uses' => $uses->count(), 'events' => $events->count(),
                'payment_receipts' => $receipts->count(), 'settlement_corrections' => $corrections->count(),
                'refund_obligations' => $obligations->count(), 'refund_payouts' => $payouts->count(),
                'cash_fund_movements' => $movements->count(), 'cash_counts' => $counts->count(),
                'cash_handovers' => $handovers->count()], 'mismatches' => $mismatches];
        });
    }
}
