<?php

namespace Tests\Feature\Core\TransferCompensations;

use App\Models\InventoryAdjustmentLine;
use App\Models\ShiftCloseSnapshot;
use App\Models\StockEvent;
use App\Models\TransferDiscrepancy;
use App\Models\TransferResolution;
use App\Modules\Transfers\Actions\CreateTransferReturn;
use App\Modules\Transfers\Actions\ReceiveTransferReturn;
use Illuminate\Support\Facades\Artisan;

class MixedSourcesTest extends TransferCompensationTestCase
{
    public function test_compensation_preserves_the_reserved_return_and_only_the_last_source_receipt_completes_the_transfer(): void
    {
        $this->transferStock(['21']);
        $this->sourceOperator = $this->operator($this->site, ['transfers.view', 'transfers.reconcile', 'transfers.create',
            'transfers.receive', 'stock.view', 'inventory.adjust']);
        $this->destinationOperator = $this->operator($this->destination, ['transfers.view', 'transfers.reconcile', 'transfers.receive']);
        $transfer = $this->createTransfer();
        $this->dispatchTransfer($transfer);
        $first = $this->receiptInput($transfer, '15', 'mixed-first-fifteen');
        $first['inspection_completed'] = true;
        $first['notes'] = 'Đích đã kiểm xong đợt đầu, còn5kg chưa vào sổ.';
        $this->receiveTransfer($transfer, $first, 'mixed-receive-fifteen');
        $short = TransferDiscrepancy::query()->where('transfer_id', $transfer->id)->where('type', 'SHORT')->sole();
        $return = app(CreateTransferReturn::class)->handle($this->destinationOperator, $transfer->id, 'mixed-return-create', [
            'type' => 'RETURN_TO_SOURCE', 'version' => $transfer->fresh()->version, 'expected_shift_id' => $this->destinationShift,
            'code' => 'MIXED-RETURN-ONE', 'transfer_line_id' => $short->transfer_line_id, 'discrepancy_id' => $short->id,
            'qty' => '1', 'handed_over_by' => 'Người giao phần hàng trả nguồn', 'reason' => 'Dành riêng1kg đang chuyển để gửi trả nguồn.',
        ]);
        $this->assertSame('1.000', $this->transferState($transfer)['totals']['reserved_qty']);

        $additional = $this->receiptInput($transfer->fresh(), '4', 'mixed-second-physical-five');
        $additional['inspection_completed'] = true;
        $additional['notes'] = 'Cân thêm5kg, chỉ ghi4kg TRANSIT tự do; phần nhận thừa giữ riêng để đối soát.';
        $additional['lines'][0]['declared_qty'] = '5';
        $additional['lines'][0]['observed_location'] = 'Khu nhận thừa cùng lô';
        $additional['lines'][0]['reason'] = 'Nguồn thực gửi thêm1kg nhưng phiếu xuất ban đầu chỉ ghi20kg.';
        $this->receiveTransfer($transfer, $additional, 'mixed-receive-free-four');
        $this->assertSame('1.000', $short->fresh()->unresolved_qty);
        $this->assertSame('19.000', $this->siteQty($this->destination));
        $this->assertSame('1.000', $this->transferState($transfer)['totals']['transit_qty']);

        $this->originalSourceShift = $this->shift;
        $this->originalCount = $this->approveCount($this->saveCount($this->beginCount('mixed-original-count'), [
            $this->lots[0]->id.'|SELLABLE' => ['actual_qty' => '0'],
        ], 'mixed-save-count'));
        $this->closeCount($this->originalCount, 'mixed-close-source');
        $this->correctionLine = InventoryAdjustmentLine::query()->where('lot_id', $this->lots[0]->id)
            ->whereHas('document', fn ($query) => $query->where('stock_count_id', $this->originalCount->id))->sole();
        $this->originalSnapshot = ShiftCloseSnapshot::query()->where('shift_id', $this->originalSourceShift)->sole();
        $snapshot = $this->originalSnapshot->fresh()->getRawOriginal();
        $this->assertSame('-1.000', $this->correctionLine->qty_delta);
        $this->openSourceNextPeriod();
        $case = $this->createCompensation($transfer);
        $this->confirmBoth($transfer, $case);
        $events = StockEvent::count();
        $result = $this->resolveCompensation($transfer, $case);
        $this->assertPostedChain($result, true);
        $state = $this->transferState($transfer);
        $this->assertSame('0.000', $this->siteQty($this->site));
        $this->assertSame('20.000', $this->siteQty($this->destination));
        foreach (['transit_qty' => '1.000', 'reserved_qty' => '1.000', 'short_qty' => '1.000', 'excess_qty' => '0.000'] as $field => $qty) {
            $this->assertSame($qty, $state['totals'][$field], $field.' after compensation');
        }
        $this->assertSame('DISCREPANCY', $state['derived_status']);
        $this->assertSame('DISCREPANCY', $transfer->fresh()->status);
        $this->assertSame('PENDING_RECEIPT', TransferResolution::query()->findOrFail($return['resolution_id'])->status);
        $this->assertSame($events + 3, StockEvent::count());

        app(ReceiveTransferReturn::class)->handle($this->sourceOperator, $transfer->id, $return['resolution_id'], 'mixed-source-return-receipt', [
            'version' => $transfer->fresh()->version, 'resolution_version' => 1, 'expected_shift_id' => $this->shift,
            'receipt_ref' => 'mixed-source-weigh-one', 'qty' => '1', 'condition' => 'SELLABLE',
            'notes' => 'Nguồn thực nhận đủ phần1kg đã dành trả trước khi bù sai số.',
        ]);
        $state = $this->transferState($transfer);
        $this->assertSame('1.000', $this->siteQty($this->site));
        $this->assertSame('20.000', $this->siteQty($this->destination));
        foreach (['transit_qty', 'reserved_qty', 'short_qty', 'excess_qty'] as $field) {
            $this->assertSame('0.000', $state['totals'][$field], $field.' after source return receipt');
        }
        $this->assertSame('20.000', $transfer->lines()->sole()->dispatched_qty);
        $this->assertSame('21.000', $state['totals']['dispatched_qty']);
        $this->assertSame('1.000', $state['totals']['additional_dispatched_qty']);
        $this->assertSame('20.000', $state['totals']['accepted_qty']);
        $this->assertSame('1.000', $state['totals']['returned_qty']);
        $this->assertSame('COMPLETED', $state['derived_status']);
        $this->assertSame('COMPLETED', $transfer->fresh()->status);
        $this->assertSame('RECEIVED', TransferResolution::query()->findOrFail($return['resolution_id'])->status);
        $this->assertSame($events + 4, StockEvent::count());
        $this->assertSame($snapshot, $this->originalSnapshot->fresh()->getRawOriginal());
        $this->assertSame(0, Artisan::call('crm:reconcile-inventory'));
    }
}
