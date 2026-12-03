<?php

namespace Tests\Feature\Core\TransferResolutions;

use App\Models\InventoryAdjustmentLine;
use App\Models\Shift;
use App\Models\StockCount;
use App\Models\StockCountLine;
use App\Models\TransferCompensation;
use App\Models\TransferCompensationConfirmation;
use App\Models\TransferDiscrepancy;
use App\Models\User;

/** Synthetic FK graphs only; these fixtures never prove a real stock posting. */
trait CompensationSchemaFixtures
{
    private function compensation(bool $correction = false): TransferCompensation
    {
        $excess = TransferDiscrepancy::factory()->excess()->create();
        $transfer = $excess->transfer;
        $original = $correction ? $this->correctionLine($excess) : null;

        return TransferCompensation::query()->create(['code' => 'COMPENSATION-STABLE',
            'mode' => $correction ? 'COUNT_CORRECTION' : 'AVAILABLE_STOCK',
            'transfer_id' => $transfer->id, 'transfer_line_id' => $excess->transfer_line_id,
            'discrepancy_id' => $excess->id, 'lot_id' => $excess->lot_id, 'product_id' => $excess->product_id,
            'source_site_id' => $transfer->source_site_id, 'destination_site_id' => $transfer->destination_site_id,
            'site_id' => $transfer->destination_site_id, 'correction_of_line_id' => $original?->id,
            'qty' => '1.000', 'receipt_condition' => 'HOLD', 'created_by' => $excess->created_by,
            'reason' => 'Đối soát phần cân thừa của đúng chuyến hàng'])->refresh();
    }

    private function correctionLine(TransferDiscrepancy $excess, string $condition = 'SELLABLE'): InventoryAdjustmentLine
    {
        $source = $excess->transfer->source_site_id;
        $shift = Shift::query()->where('site_id', $source)->first()
            ?? Shift::factory()->create(['site_id' => $source]);
        $count = StockCount::factory()->posted()->create(['shift_id' => $shift->id]);
        $line = StockCountLine::factory()->create(['stock_count_id' => $count->id,
            'lot_id' => $excess->lot_id, 'product_id' => $excess->product_id, 'condition' => $condition]);

        return InventoryAdjustmentLine::factory()->create(['stock_count_line_id' => $line->id]);
    }

    private function compensationConfirmation(TransferCompensation $case, string $endpoint = 'SOURCE', int $sequence = 1): TransferCompensationConfirmation
    {
        return TransferCompensationConfirmation::query()->create(['compensation_id' => $case->id,
            'endpoint' => $endpoint, 'site_id' => $endpoint === 'SOURCE' ? $case->source_site_id : $case->destination_site_id,
            'plan_version' => $case->plan_version, 'sequence' => $sequence, 'basis_fingerprint' => str_repeat('a', 64),
            'confirmed_by' => User::factory()->create()->id, 'confirmed_at' => '2026-12-02 12:01:02.123456',
            'proof_note' => 'Đã kiểm tra chứng từ và lượng của đầu này']);
    }

    /** @return array<string, mixed> */
    private function compensationPostingAttributes(TransferCompensation $case, string $stage = 'SUPPLEMENT_DISPATCH'): array
    {
        $source = $this->compensationConfirmation($case);
        $destination = $this->compensationConfirmation($case, 'DESTINATION');
        $site = $stage === 'SUPPLEMENT_RECEIPT' ? $case->destination_site_id : $case->source_site_id;
        $shift = Shift::query()->where('site_id', $site)->first() ?? Shift::factory()->create(['site_id' => $site]);

        return ['compensation_id' => $case->id, 'transfer_id' => $case->transfer_id, 'code' => 'COMP-POST-'.$case->id,
            'stage' => $stage, 'status' => 'POSTING', 'version' => 1,
            'source_confirmation_id' => $source->id, 'destination_confirmation_id' => $destination->id,
            'site_id' => $site, 'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id,
            'qty' => $case->qty, 'condition' => $stage === 'SUPPLEMENT_RECEIPT' ? $case->receipt_condition : 'SELLABLE',
            'created_by' => $case->created_by, 'posted_by' => $stage === 'SUPPLEMENT_RECEIPT' ? $destination->confirmed_by : $source->confirmed_by,
            'posted_at' => '2026-12-02 12:01:02.123456'];
    }
}
