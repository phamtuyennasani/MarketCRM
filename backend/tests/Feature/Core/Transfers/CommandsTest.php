<?php

namespace Tests\Feature\Core\Transfers;

use App\Models\StockEvent;
use App\Models\TransferReceipt;
use App\Modules\Inventory\Queries\InventoryQuery;
use App\Support\Http\PageParameters;
use Illuminate\Support\Facades\Artisan;

class CommandsTest extends TransferTestCase
{
    public function test_ac20_ac21_ac23_ac37_actual_dispatch_then_receive_twelve_and_eight_preserves_system_total_and_original_lot(): void
    {
        $this->transferStock();
        $before = $this->lots[0]->getAttributes();
        $transfer = $this->createTransfer();
        $this->assertDatabaseCount('stock_events', 2); // Both real opening documents, including destination zero.
        $dispatch = $this->dispatchTransfer($transfer);
        $this->assertSame('IN_TRANSIT', $transfer->status);
        $this->assertSame('0.000', $this->siteQty($this->site));
        $this->assertSame('0.000', $this->siteQty($this->destination));
        $this->assertSame('20.000', $this->transferState($transfer)['totals']['transit_qty']);
        $this->assertMarket('20.000');
        $this->assertSame(2, StockEvent::query()->findOrFail($dispatch['stock_event_id'])->movements()->count());
        $this->receiveTransfer($transfer, $this->receiptInput($transfer, '12', 'weigh-12'));
        $this->assertSame('PARTIALLY_RECEIVED', $transfer->status);
        $this->assertSame('12.000', $this->siteQty($this->destination));
        $this->assertSame('8.000', $this->transferState($transfer)['totals']['transit_qty']);
        $this->assertMarket('8.000');
        $this->receiveTransfer($transfer, $this->receiptInput($transfer, '8', 'weigh-8'), 'receive-second');
        $this->assertSame('COMPLETED', $transfer->status);
        $this->assertSame('20.000', $this->siteQty($this->destination));
        $this->assertSame('0.000', $this->transferState($transfer)['totals']['transit_qty']);
        $this->assertMarket('0.000');
        $this->assertSame($before, $this->lots[0]->fresh()->getAttributes());
        $this->assertSame([$this->lots[0]->id], TransferReceipt::query()->firstOrFail()->lines()->pluck('lot_id')->all());
        $this->assertDatabaseCount('transfer_receipts', 2);
        $this->assertSame(0, Artisan::call('crm:reconcile-inventory'));
    }

    private function assertMarket(string $transit): void
    {
        $row = app(InventoryQuery::class)->market($this->actor, ['product_id' => $this->product->id], PageParameters::fromArray([]))['data'][0];
        $this->assertSame($transit, $row['transit']['sellable_qty']);
        $this->assertSame('20.000', $row['system_stock_qty']);
        $this->assertNotContains(null, array_column($row['sites'], 'site_id'));
    }
}
