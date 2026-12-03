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

    public function test_stock_only_public_opening_context_and_crm_review_keep_legacy_stock_only_mode(): void
    {
        $this->stock();
        $this->closeCount($this->approveCount($this->saveCount($this->beginCount())));
        $period = app(CreateBusinessPeriod::class)->handle($this->actor, 'surface-next-period', ['start_date' => '2026-12-03', 'end_date' => '2026-12-04']);
        app(ActivateBusinessPeriod::class)->handle($this->actor, 'surface-next-activate', ['business_period_id' => $period['document_id'], 'version' => 1]);
        $this->authenticateApiDevice($this->actor);
        $this->getJson('/api/v1/shifts/opening-context?site_id='.$this->site->id)->assertOk()->assertJsonPath('data.mode', 'STOCK_ONLY')
            ->assertJsonPath('data.source_options', [])->assertJsonPath('data.cash_opening_required', false);
        $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);
        $form = Livewire::test(Index::class)->call('openForm')->assertSee('Chỉ kho')->assertDontSee('shift-cash-opening', false)
            ->call('review')->call('post')->assertSet('result.operating_mode', 'STOCK_ONLY')->assertSet('formOpen', false);
        $this->assertArrayNotHasKey('cash_session', $form->get('result'));
        $this->assertDatabaseCount('cash_sessions', 0);
        $this->assertDatabaseCount('cash_source_uses', 0);
    }
}
