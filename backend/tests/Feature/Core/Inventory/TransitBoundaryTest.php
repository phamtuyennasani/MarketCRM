<?php

namespace Tests\Feature\Core\Inventory;

use App\Models\Lot;
use App\Models\Shift;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\StockLocation;
use App\Models\StockMovement;
use App\Modules\Inventory\Actions\PostStockEvent;
use App\Support\Errors\DomainError;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Support\UsesCommittedTransferDatabase;

class TransitBoundaryTest extends InventoryPostingTestCase
{
    use UsesCommittedTransferDatabase;

    public function test_an_ordinary_source_cannot_use_transit_even_with_permission_and_a_matching_test_source_proof(): void
    {
        $site = Site::factory()->create(['opening_status' => 'READY_TO_OPERATE']);
        $actor = $this->postingActor([$site]);
        $shift = Shift::factory()->create(['site_id' => $site->id]);
        $location = StockLocation::factory()->transit()->create();
        $line = ['site_id' => $site->id, 'location_id' => $location->id, 'lot_id' => Lot::factory()->create()->id,
            'condition' => 'SELLABLE', 'qty_delta' => '1.000', 'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id];
        $source = $this->registerFixture([$site->id], [$line]);
        try {
            DB::transaction(fn () => app(PostStockEvent::class)->post($actor, 'ADJUSTMENT', 'FIXTURE', $source, 'ordinary-transit-forbidden', [$line]));
            $this->fail('A non-transfer source must never use TRANSIT.');
        } catch (DomainError $error) {
            $this->assertSame('STOCK_LINE_SCOPE_MISMATCH', $error->errorCode);
        }
        $this->assertDatabaseCount('stock_events', 0);
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertDatabaseCount('stock_balances', 0);
    }

    public function test_location_type_cannot_be_supplied_as_a_caller_bypass_and_site_type_is_derived_from_the_locked_location(): void
    {
        $site = Site::factory()->create(['opening_status' => 'READY_TO_OPERATE']);
        $actor = $this->postingActor([$site]);
        $shift = Shift::factory()->create(['site_id' => $site->id]);
        $location = StockLocation::factory()->create(['site_id' => $site->id]);
        $line = ['site_id' => $site->id, 'location_id' => $location->id, 'lot_id' => Lot::factory()->create()->id,
            'condition' => 'SELLABLE', 'qty_delta' => '1.000', 'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id];
        try {
            DB::transaction(fn () => app(PostStockEvent::class)->post($actor, 'ADJUSTMENT', 'FIXTURE', (string) Str::uuid(), 'forged-location-type', [[...$line, 'location_type' => 'TRANSIT']]));
            $this->fail('Caller-supplied location type must fail validation.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('lines.0', $error->errors());
        }
        $source = $this->registerFixture([$site->id], [$line]);
        DB::transaction(fn () => app(PostStockEvent::class)->post($actor, 'ADJUSTMENT', 'FIXTURE', $source, 'derived-site-type', [$line]));
        $movement = StockMovement::query()->sole();
        $this->assertSame('SITE', $movement->location_type);
        $this->assertSame($location->id, $movement->site_location_id);
        $this->assertSame($site->id, $movement->site_id);
        $this->assertSame('1.000', StockBalance::query()->sole()->qty);
        $this->artisan('crm:reconcile-inventory')->assertSuccessful();
    }
}
