<?php

declare(strict_types=1);

namespace Tests\Feature\Core\Payments;

use App\Livewire\Shifts\Index;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use Livewire\Livewire;
use Tests\Feature\Core\StockCounts\StockCountTestCase;
use Tests\Support\AuthenticatesApiDevice;

final class CutoverSurfaceTest extends StockCountTestCase
{
    use AuthenticatesApiDevice;

    public function test_stock_only_opening_remains_available_on_api_while_crm_denies_opening_actions(): void
    {
        $this->stock();
        $this->closeCount($this->approveCount($this->saveCount($this->beginCount())));
        $period = app(CreateBusinessPeriod::class)->handle($this->actor, 'surface-next-period', ['start_date' => '2026-12-03', 'end_date' => '2026-12-04']);
        app(ActivateBusinessPeriod::class)->handle($this->actor, 'surface-next-activate', ['business_period_id' => $period['document_id'], 'version' => 1]);
        $this->authenticateApiDevice($this->actor);
        $this->getJson('/api/v1/shifts/opening-context?site_id='.$this->site->id)->assertOk()->assertJsonPath('data.mode', 'STOCK_ONLY')
            ->assertJsonPath('data.source_options', [])->assertJsonPath('data.cash_opening_required', false);
        $this->actingAs($this->actor);
        Livewire::test(Index::class)->call('openForm')->assertForbidden();
        Livewire::test(Index::class)->call('review')->assertForbidden();
        Livewire::test(Index::class)->call('post')->assertForbidden();
        $this->assertDatabaseCount('shifts', 1);
        $this->authenticateApiDevice($this->actor);
        $opened = $this->postJson('/api/v1/shifts/open', ['business_period_id' => $period['document_id'], 'site_id' => $this->site->id],
            ['Idempotency-Key' => 'surface-api-open'])->assertOk()->assertJsonPath('operating_mode', 'STOCK_ONLY')->json();
        $this->assertArrayNotHasKey('cash_session', $opened);
        $this->assertDatabaseCount('shifts', 2);
        $this->assertDatabaseCount('cash_sessions', 0);
        $this->assertDatabaseCount('cash_source_uses', 0);
    }
}
