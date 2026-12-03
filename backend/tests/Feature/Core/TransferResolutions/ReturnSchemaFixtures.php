<?php

namespace Tests\Feature\Core\TransferResolutions;

use App\Models\Shift;
use App\Models\TransferDiscrepancy;
use App\Models\TransferResolution;
use App\Models\TransferReturnConfirmation;

/** Coherent FK graphs for adversarial schema tests, not stock-posting evidence. */
trait ReturnSchemaFixtures
{
    private function resolution(): TransferResolution
    {
        $discrepancy = TransferDiscrepancy::factory()->create();
        $transfer = $discrepancy->transfer;

        return TransferResolution::query()->create(['code' => 'RETURN-STABLE', 'type' => 'RETURN_TO_SOURCE',
            'transfer_id' => $transfer->id, 'transfer_line_id' => $discrepancy->transfer_line_id,
            'discrepancy_id' => $discrepancy->id, 'lot_id' => $discrepancy->lot_id, 'product_id' => $discrepancy->product_id,
            'source_site_id' => $transfer->source_site_id, 'destination_site_id' => $transfer->destination_site_id,
            'site_id' => $transfer->destination_site_id, 'shift_id' => $discrepancy->shift_id,
            'business_period_id' => $discrepancy->business_period_id,
            'qty' => '1.000', 'received_qty' => '0.000', 'reserved_qty' => '1.000', 'released_qty' => '0.000',
            'status' => 'PENDING_RECEIPT', 'version' => 1, 'created_by' => $discrepancy->created_by,
            'handed_over_by' => 'Người giao hàng thử', 'reason' => 'Trả một kg chưa nhận về nguồn']);
    }

    private function sourceShift(TransferResolution $resolution): Shift
    {
        return Shift::query()->where('site_id', $resolution->source_site_id)->first()
            ?? Shift::factory()->create(['site_id' => $resolution->source_site_id]);
    }

    /** @return array<string, mixed> */
    private function receiptAttributes(TransferResolution $resolution, string $reference = 'weighing-1'): array
    {
        $shift = $this->sourceShift($resolution);

        return ['code' => 'RETURN-RECEIPT-'.$reference, 'resolution_id' => $resolution->id,
            'transfer_id' => $resolution->transfer_id, 'receipt_ref' => $reference,
            'site_id' => $shift->site_id, 'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id,
            'qty' => '0.400', 'condition' => 'SELLABLE', 'source_fingerprint' => str_repeat('a', 64),
            'status' => 'POSTED', 'version' => 1, 'created_by' => $resolution->created_by,
            'posted_by' => $resolution->created_by, 'posted_at' => '2026-12-02 12:01:02.123456', 'notes' => null];
    }

    private function confirmation(TransferResolution $resolution): TransferReturnConfirmation
    {
        $shift = $this->sourceShift($resolution);

        return TransferReturnConfirmation::query()->create(['resolution_id' => $resolution->id,
            'site_id' => $shift->site_id, 'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id,
            'source_fingerprint' => str_repeat('b', 64), 'resolution_version' => $resolution->version,
            'shift_version' => $shift->version, 'received_qty' => $resolution->received_qty,
            'reserved_qty' => $resolution->reserved_qty, 'confirmed_by' => $resolution->created_by,
            'proof_note' => 'Nguồn đã kiểm lại phần còn chưa nhận', 'confirmed_at' => '2026-12-02 12:01:02.123456']);
    }

    /** @return array<string, mixed> */
    private function closureAttributes(TransferResolution $resolution, TransferReturnConfirmation $confirmation): array
    {
        return ['resolution_id' => $resolution->id, 'confirmation_id' => $confirmation->id,
            'site_id' => $resolution->site_id, 'shift_id' => $resolution->shift_id,
            'business_period_id' => $resolution->business_period_id, 'qty' => $resolution->reserved_qty,
            'reason' => 'Hai đầu xác minh và giải phóng phần chưa nhận', 'closed_by' => $resolution->created_by,
            'closed_at' => '2026-12-02 12:01:02.123456'];
    }
}
