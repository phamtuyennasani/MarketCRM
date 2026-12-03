<?php

declare(strict_types=1);

namespace App\Modules\Cash\Queries;

use App\Models\CashEvent;
use App\Models\CashSession;
use App\Models\CashSource;
use App\Models\CashSourceUse;
use App\Models\RequestResult;
use App\Models\Shift;
use App\Models\PaymentReceipt;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\PaymentRuntime;
use App\Modules\Payments\Sources\PaymentSourceProof;
use App\Support\Errors\DomainError;
use Brick\Math\BigDecimal;
use InvalidArgumentException;
use OverflowException;

/** Source -> use -> event and event -> source, plus the independent session projection. */
final class CashReconciliation
{
    public function __construct(private ReadSnapshot $snapshots, private PaymentRuntime $runtime, private PaymentSourceProof $payments) {}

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
                $check(($zero && BigDecimal::of($source->confirmed_amount)->isZero() && $source->giver_id === null
                        && $source->intended_shift_id !== null && $source->intended_business_period_id !== null && $sourceUses->count() === 1)
                    || ($manager && BigDecimal::of($source->confirmed_amount)->isPositive() && $source->giver_id !== null
                        && $source->intended_shift_id === null && $source->intended_business_period_id === null), 'CASH_SOURCE_KIND', $source->id);
                $request = $requests->get($source->request_result_id);
                $check($request !== null && $request->posted_at !== null && $request->site_id === $source->site_id && $request->actor_user_id === $source->confirmed_by
                    && $request->operation === ($zero ? 'shifts.open' : 'cash.sources.confirm')
                    && $request->result_reference === ($zero ? $source->intended_shift_id : $source->id), 'CASH_SOURCE_COMMAND_PROOF', $source->id);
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
                if ($use->purpose === 'FUNDING') {
                    $check($source?->source_kind === 'MANAGER_FUNDING_RECEIPT' && $event !== null && $event->source_type === 'CASH_SOURCE_USE'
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
                } else {
                    $check(false, 'CASH_EVENT_UNSUPPORTED', $event->id);
                }
            }
            // Every persisted customer receipt must independently prove its one cash event.
            foreach ($receipts as $receipt) {
                try {
                    $this->payments->receipt($receipt, 'POSTED');
                } catch (DomainError $error) {
                    $check(false, $error->errorCode, $receipt->id);
                } catch (InvalidArgumentException|OverflowException) {
                    $check(false, 'PAYMENT_RECEIPT_MATH_INVALID', $receipt->id);
                }
            }
            foreach ($sessions as $session) {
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
                $check($session->last_sequence === (string) $sessionEvents->count() && $total->isEqualTo($session->posted_balance), 'CASH_SESSION_PROJECTION', $session->id);
                $openingUses = $uses->where('cash_session_id', $session->id)->where('purpose', 'OPENING');
                $openingTotal = BigDecimal::zero();
                foreach ($openingUses as $use) {
                    $openingTotal = $openingTotal->plus($use->amount);
                }
                $check($openingUses->isNotEmpty() && $openingTotal->isEqualTo($session->opening_amount)
                    && ($openingTotal->isZero() ? $openingUses->count() === 1 : $openingUses->every(fn (CashSourceUse $use): bool => BigDecimal::of($use->amount)->isPositive())), 'CASH_OPENING_USES_TOTAL', $session->id);
            }

            return ['ok' => $mismatches === [], 'counts' => ['sources' => $sources->count(), 'sessions' => $sessions->count(), 'uses' => $uses->count(), 'events' => $events->count(), 'payment_receipts' => $receipts->count()], 'mismatches' => $mismatches];
        });
    }
}
