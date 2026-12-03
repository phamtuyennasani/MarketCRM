<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Queries;

use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\PaymentRuntime;
use App\Modules\Payments\Refunds\Data\RefundCommandResult as Results;
use App\Modules\Payments\Refunds\Services\CashReservationState;
use App\Modules\Payments\Refunds\Services\RefundObligationState;
use App\Modules\Payments\Refunds\Services\ReturnFinancialState;
use App\Support\Errors\DomainError;
use Illuminate\Database\Connection;
use InvalidArgumentException;
use OverflowException;

/** Complete source and reverse-link audit, including valid terminal command aliases. Never repairs data. */
final class RefundReconciliation
{
    public function __construct(private PaymentRuntime $runtime, private ReadSnapshot $snapshots,
        private ReturnFinancialState $returns, private RefundObligationState $obligations, private CashReservationState $cash) {}

    /** @return array{ok:bool,counts:array<string,int>,mismatches:list<array{code:string,id:string}>} */
    public function reconcile(): array
    {
        $this->runtime->assertFull();

        return $this->snapshots->run(function (Connection $db): array {
            $name = $db->getName();
            $read = fn (string $table) => $db->table($table)->orderBy('id')->get()->keyBy('id');
            $resolutions = $read('return_financial_resolutions');
            $obligations = $read('refund_obligations');
            $intents = $read('refund_payout_intents');
            $payouts = $read('refund_payouts');
            $cash = $read('cash_sessions');
            $issues = [];
            $check = static function (bool $valid, string $code, string $id) use (&$issues): void {
                if (! $valid) {
                    $issues[$code.':'.$id] = ['code' => $code, 'id' => $id];
                }
            };
            $prove = static function (string $id, callable $reader) use ($check): void {
                try {
                    $reader();
                } catch (DomainError $error) {
                    $check(false, $error->errorCode, $id);
                } catch (InvalidArgumentException|OverflowException) {
                    $check(false, 'REFUND_MATH_INVALID', $id);
                }
            };
            foreach ($resolutions as $row) {
                $prove($row->id, fn () => $this->returns->read($row->id, $name));
            }
            foreach ($obligations as $row) {
                $prove($row->id, fn () => $this->obligations->read($row->id, $name));
            }
            foreach ($cash as $row) {
                $prove($row->id, fn () => $this->cash->read($row->id, $name));
            }
            foreach ($intents as $row) {
                $check($obligations->has($row->obligation_id) && $cash->has($row->cash_session_id), 'REFUND_ORPHAN_INTENT', $row->id);
            }
            foreach ($payouts as $row) {
                $intent = $intents->get($row->payout_intent_id);
                $check($obligations->has($row->obligation_id) && $intent !== null && $intent->payout_id === $row->id
                    && $intent->status === 'POSTED' && $row->status === 'POSTED', 'REFUND_ORPHAN_PAYOUT', $row->id);
            }
            $events = $db->table('cash_events')->where(fn ($q) => $q->where('event_type', 'REFUND_PAYOUT')
                ->orWhere('source_type', 'REFUND_PAYOUT')->orWhereNotNull('refund_payout_id'))->orderBy('id')->get();
            foreach ($events as $event) {
                $source = $payouts->get($event->refund_payout_id);
                $check($source !== null && $source->cash_event_id === $event->id && $event->source_type === 'REFUND_PAYOUT'
                    && $event->source_id === $source->id && $event->event_type === 'REFUND_PAYOUT', 'REFUND_ORPHAN_CASH_EVENT', $event->id);
            }
            $entries = $db->table('receivable_entries')->where(fn ($q) => $q->where('entry_type', 'RETURN_DEBT_CANCEL')
                ->orWhere('source_type', 'RETURN_FINANCIAL_RESOLUTION')->orWhereNotNull('return_financial_resolution_id'))->orderBy('id')->get();
            foreach ($entries as $entry) {
                $source = $resolutions->get($entry->return_financial_resolution_id);
                $check($source !== null && $source->debt_entry_id === $entry->id && $entry->source_id === $source->id
                    && $entry->source_type === 'RETURN_FINANCIAL_RESOLUTION' && $entry->source_leg === 'RETURN_DEBT_CANCEL'
                    && $entry->entry_type === 'RETURN_DEBT_CANCEL', 'REFUND_ORPHAN_DEBT_ENTRY', $entry->id);
            }
            $requests = $db->table('request_results')->whereIn('operation', [Results::REGISTER, Results::APPROVE, Results::CREATE_INTENT, Results::POST, Results::CANCEL])
                ->orderBy('id')->get();
            foreach ($requests as $request) {
                $source = match ($request->operation) {
                    Results::REGISTER, Results::APPROVE => $resolutions->get($request->result_reference),
                    Results::CREATE_INTENT, Results::CANCEL => $intents->get($request->result_reference),
                    Results::POST => $payouts->get($request->result_reference),
                    default => null,
                };
                $valid = $source !== null && $request->posted_at !== null && $source->site_id === $request->site_id;
                if ($valid && in_array($request->operation, [Results::REGISTER, Results::APPROVE, Results::CREATE_INTENT], true)) {
                    $field = $request->operation === Results::APPROVE ? 'approve_request_result_id' : 'create_request_result_id';
                    $valid = $source->{$field} === $request->id;
                }
                // POST/CANCEL aliases are independently checked by the obligation proof's exact immutable terminal payload/result.
                $check($valid, 'REFUND_ORPHAN_COMMAND', $request->id);
            }
            ksort($issues, SORT_STRING);

            return ['ok' => $issues === [], 'counts' => ['resolutions' => $resolutions->count(), 'obligations' => $obligations->count(),
                'intents' => $intents->count(), 'payouts' => $payouts->count(), 'cash_sessions' => $cash->count(),
                'cash_events' => $events->count(), 'debt_entries' => $entries->count(), 'requests' => $requests->count()],
                'mismatches' => array_values($issues)];
        });
    }
}
