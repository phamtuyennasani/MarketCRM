<?php

declare(strict_types=1);

namespace App\Modules\Payments\Corrections\Queries;

use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\Corrections\Services\EffectiveReceiptState;
use App\Modules\Payments\PaymentRuntime;
use App\Support\Errors\DomainError;
use Illuminate\Database\Connection;
use InvalidArgumentException;
use OverflowException;

/** Both directions of every correction source graph, including detached rows. Strictly read-only. */
final class SettlementCorrectionReconciliation
{
    public function __construct(private PaymentRuntime $runtime, private ReadSnapshot $snapshots, private EffectiveReceiptState $effective) {}

    /** @return array{ok:bool,counts:array<string,int>,mismatches:list<array{code:string,id:string}>} */
    public function reconcile(): array
    {
        $this->runtime->assertFull();

        return $this->snapshots->run(function (Connection $db): array {
            $read = fn (string $table) => $db->table($table)->orderBy('id')->get()->keyBy('id');
            $receipts = $read('payment_receipts');
            $roots = $read('settlement_correction_roots');
            $headers = $read('settlement_corrections');
            $postings = $read('settlement_correction_postings');
            $segments = $read('settlement_correction_segments');
            $effects = $read('settlement_correction_account_effects');
            $refunds = $read('correction_refund_sources');
            $obligations = $db->table('refund_obligations')->where(fn ($q) => $q->where('source_type', 'CORRECTION')
                ->orWhereNotNull('settlement_correction_id')->orWhereNotNull('correction_refund_source_id'))->orderBy('id')->get()->keyBy('id');
            $entries = $db->table('receivable_entries')->where(fn ($q) => $q->where('source_type', 'SETTLEMENT_CORRECTION')
                ->orWhereNotNull('settlement_correction_id')->orWhereNotNull('settlement_correction_effect_id')->orWhereNotNull('correction_effect_no'))->orderBy('id')->get();
            $mismatches = [];
            $check = static function (bool $valid, string $code, string $id) use (&$mismatches): void {
                if (! $valid) {
                    $mismatches[$code.':'.$id] = ['code' => $code, 'id' => $id];
                }
            };
            foreach ([$roots, $headers, $postings, $segments, $effects, $refunds] as $rows) {
                foreach ($rows as $row) {
                    $check($receipts->has($row->receipt_id), 'CORRECTION_RECEIPT_MISSING', $row->id);
                }
            }
            foreach ($headers as $header) {
                $check($roots->has($header->root_id), 'CORRECTION_ROOT_MISSING', $header->id);
            }
            foreach ([$postings, $segments, $effects, $refunds] as $rows) {
                foreach ($rows as $row) {
                    $check($roots->has($row->root_id), 'CORRECTION_ROOT_MISSING', $row->id);
                    if ($row->correction_id !== null) {
                        $check($headers->has($row->correction_id), 'CORRECTION_ORPHAN_SOURCE', $row->id);
                    }
                }
            }
            foreach ($obligations as $row) {
                $check($row->source_type === 'CORRECTION' && $headers->has($row->source_id)
                    && $refunds->has($row->correction_refund_source_id), 'CORRECTION_ORPHAN_OBLIGATION', $row->id);
            }
            foreach ($entries as $entry) {
                $check($entry->source_type === 'SETTLEMENT_CORRECTION' && $headers->has($entry->settlement_correction_id)
                    && $effects->has($entry->settlement_correction_effect_id), 'CORRECTION_ORPHAN_ENTRY', $entry->id);
            }
            foreach ($receipts as $receipt) {
                try {
                    $this->effective->read($receipt->id, $db->getName());
                } catch (DomainError $error) {
                    $check(false, $error->errorCode, $receipt->id);
                } catch (InvalidArgumentException|OverflowException) {
                    $check(false, 'CORRECTION_MATH_INVALID', $receipt->id);
                }
            }
            ksort($mismatches, SORT_STRING);

            return ['ok' => $mismatches === [], 'counts' => ['receipts' => $receipts->count(), 'roots' => $roots->count(), 'corrections' => $headers->count(),
                'postings' => $postings->count(), 'segments' => $segments->count(), 'effects' => $effects->count(), 'refund_sources' => $refunds->count(),
                'obligations' => $obligations->count(), 'entries' => $entries->count()], 'mismatches' => array_values($mismatches)];
        });
    }
}
