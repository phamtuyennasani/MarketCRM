<?php

namespace Tests\Feature\Core\Inventory;

use App\Models\Shift;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\StockEvent;
use App\Models\StockLocation;
use App\Models\StockMovement;
use App\Models\Transfer;
use App\Support\Clock\Clock;
use DateTimeImmutable;
use Tests\Feature\Core\StockCounts\StockCountTestCase;
use Tests\Support\AuthenticatesApiDevice;
use Tests\Support\UsesCommittedTransferDatabase;
use Tests\Unit\Shared\FrozenClock;

class TransitQueriesTest extends StockCountTestCase
{
    use AuthenticatesApiDevice, UsesCommittedTransferDatabase;

    public function test_site_history_does_not_cancel_dispatch_with_transit_and_market_conserves_site_plus_transit_in_current_and_as_of_reads(): void
    {
        $this->stock(['20']);
        $sourceLocation = StockLocation::query()->where('site_id', $this->site->id)->sole();
        $destination = Site::factory()->create(['opening_status' => 'READY_TO_OPERATE']);
        $this->actor->sites()->attach($destination);
        $destinationLocation = StockLocation::factory()->create(['site_id' => $destination->id]);
        $destinationShift = Shift::factory()->create(['site_id' => $destination->id]);
        $transfer = Transfer::factory()->dispatched()->create(['source_site_id' => $this->site->id, 'destination_site_id' => $destination->id,
            'dispatch_shift_id' => $this->shift, 'created_by' => $this->actor->id]);
        $transit = StockLocation::factory()->transit()->create(['transfer_id' => $transfer->id]);
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-02T10:00:02Z')));
        $dispatch = StockEvent::factory()->create(['type' => 'TRANSFER_DISPATCH', 'source_document_type' => 'TRANSFER',
            'source_document_id' => $transfer->id, 'actor_id' => $this->actor->id]);
        // Query-only ledger fixture. Real source proof/dispatch/receipt atomicity
        // is verified by the transfer action tests, not inferred from this setup.
        $this->movement($dispatch, 1, $this->site->id, $this->shift, $sourceLocation, '-20');
        $this->movement($dispatch, 2, $this->site->id, $this->shift, $transit, '20');
        StockBalance::query()->where('location_id', $sourceLocation->id)->update(['qty' => '0']);
        StockBalance::factory()->create(['location_id' => $transit->id, 'lot_id' => $this->lots[0]->id, 'qty' => '20']);
        $this->authenticateApiDevice($this->actor);
        $this->getJson('/api/v1/inventory/movements?site_id='.$this->site->id)->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.event_type', 'TRANSFER_DISPATCH')->assertJsonPath('data.0.qty_delta', '-20.000');
        $atDispatch = http_build_query(['site_id' => $this->site->id, 'as_of' => '2026-12-02T10:00:02Z']);
        $this->getJson('/api/v1/inventory/balances?'.$atDispatch)->assertOk()->assertJsonCount(0, 'data');
        $market = $this->getJson('/api/v1/inventory/market')->assertOk()->assertJsonPath('data.0.transit.sellable_qty', '20.000')
            ->assertJsonPath('data.0.system_stock_qty', '20.000')->json('data.0');
        $this->assertNotContains(null, array_column($market['sites'], 'site_id'));
        $before = $this->getJson('/api/v1/inventory/market?'.http_build_query(['as_of' => '2026-12-02T10:00:01Z']))->assertOk()
            ->assertJsonPath('data.0.transit.sellable_qty', '0.000')->assertJsonPath('data.0.system_stock_qty', '20.000');
        $this->assertSame('20.000', $before->json('data.0.sites.0.sellable_qty'));
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-02T10:00:03Z')));
        $receipt = StockEvent::factory()->create(['type' => 'TRANSFER_RECEIPT', 'source_document_type' => 'TRANSFER_RECEIPT', 'actor_id' => $this->actor->id]);
        $this->movement($receipt, 1, $destination->id, $destinationShift->id, $transit, '-12');
        $this->movement($receipt, 2, $destination->id, $destinationShift->id, $destinationLocation, '12');
        StockBalance::query()->where('location_id', $transit->id)->update(['qty' => '8']);
        StockBalance::factory()->create(['location_id' => $destinationLocation->id, 'lot_id' => $this->lots[0]->id, 'qty' => '12']);
        $this->getJson('/api/v1/inventory/market')->assertOk()->assertJsonPath('data.0.transit.sellable_qty', '8.000')->assertJsonPath('data.0.system_stock_qty', '20.000');
        $this->getJson('/api/v1/inventory/balances?site_id='.$destination->id)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.qty', '12.000');
        $this->getJson('/api/v1/inventory/movements?site_id='.$destination->id)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.qty_delta', '12.000');
        $this->getJson('/api/v1/inventory/market?'.http_build_query(['as_of' => '2026-12-02T10:00:02Z']))->assertOk()
            ->assertJsonPath('data.0.transit.sellable_qty', '20.000')->assertJsonPath('data.0.system_stock_qty', '20.000');
        $this->artisan('crm:reconcile-inventory')->assertSuccessful();
        $count = $this->beginCount();
        $this->assertSame('-20.000', $count->cutoff_totals['movements']['TRANSFER_DISPATCH']);
        $this->assertSame('20.000', $count->cutoff_totals['transit_responsibility_movements']['TRANSFER_DISPATCH']);
        $this->assertSame($dispatch->id, $count->cutoff_totals['transit_source_manifest'][0]['event_id']);
        $this->assertSame('0.000', $count->cutoff_total_qty);
    }

    private function movement(StockEvent $event, int $number, string $siteId, string $shiftId, StockLocation $location, string $qty): void
    {
        StockMovement::factory()->create(['event_id' => $event->id, 'event_type' => $event->type, 'line_no' => $number,
            'site_id' => $siteId, 'location_id' => $location->id, 'location_type' => $location->type,
            'lot_id' => $this->lots[0]->id, 'condition' => 'SELLABLE', 'qty_delta' => $qty,
            'shift_id' => $shiftId, 'business_period_id' => Shift::query()->findOrFail($shiftId)->business_period_id]);
    }
}
