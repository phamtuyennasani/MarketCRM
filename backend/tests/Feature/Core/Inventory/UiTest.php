<?php

namespace Tests\Feature\Core\Inventory;

use App\Livewire\Inventory\Opening\Form;
use App\Livewire\Inventory\Opening\Show;
use App\Livewire\Inventory\Stock\Index as StockIndex;
use App\Livewire\Inventory\Stock\Market;
use App\Models\Lot;
use App\Models\OpeningBalance;
use App\Models\Product;
use App\Models\Site;
use App\Models\StockEvent;
use App\Models\User;
use App\Modules\Inventory\Actions\PostOpeningBalance;
use App\Modules\Inventory\Actions\SaveOpeningBalance;
use App\Modules\Inventory\Queries\OpeningQuery;
use App\Support\Clock\Clock;
use Database\Seeders\PermissionSeeder;
use DateTimeImmutable;
use Livewire\Livewire;
use Tests\Unit\Shared\FrozenClock;

class UiTest extends InventoryPostingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-02T10:00:00.123456Z')));
    }

    public function test_zero_opening_saves_draft_then_requires_explicit_separate_post_confirmation(): void
    {
        $site = Site::factory()->create();
        $actor = $this->manager([$site]);
        $this->actingAs($actor, 'web')->withSession(['crm.site_id' => $site->id]);
        Livewire::test(Form::class)->call('zeroOpening')->set('form.count_confirmed', true)->call('save')->assertHasNoErrors()->assertRedirect();
        $draft = OpeningBalance::query()->sole();
        $this->assertSame('DRAFT', $draft->status);
        $this->assertSame(0, StockEvent::count());
        Livewire::test(Show::class, ['opening' => $draft->id])->call('preparePost')->assertSet('confirmOpen', true)->call('post')->assertHasNoErrors()->assertSee('Sẵn sàng vận hành');
        $this->assertSame('POSTED', $draft->fresh()->status);
        $this->assertSame('READY_TO_OPERATE', $site->fresh()->opening_status);
    }

    public function test_draft_edit_uses_product_labels_and_derives_fifo_flag_without_sending_server_fields(): void
    {
        $site = Site::factory()->create();
        $actor = $this->manager([$site]);
        $draft = $this->draft($actor, $site, 'TD-EDIT', 'LOT-EDIT');
        $this->actingAs($actor, 'web');
        $this->get(route('crm.opening.show', $draft->id))->assertOk()->assertSee(Product::query()->sole()->name);
        Livewire::test(Form::class, ['opening' => $draft->id])->set('form.notes', 'Ghi chú mới')->call('save')->assertHasNoErrors()->assertRedirect();
        $draft->refresh();
        $this->assertSame(2, $draft->version);
        $this->assertSame('Ghi chú mới', $draft->notes);
        $this->assertTrue($draft->draft_lines[0]['fifo_date_estimated']);
        $this->assertArrayNotHasKey('kind', $draft->draft_lines[0]);
    }

    public function test_stale_version_keeps_form_and_request_key_for_review_without_auto_posting(): void
    {
        $site = Site::factory()->create();
        $actor = $this->manager([$site]);
        $draft = $this->draft($actor, $site, 'TD-STALE', 'LOT-STALE');
        $this->actingAs($actor, 'web');
        $component = Livewire::test(Form::class, ['opening' => $draft->id])->set('form.notes', 'Chưa được lưu');
        $key = $component->get('requestKey');
        $draft->update(['version' => 2]);
        $component->call('save')->assertSet('requestKey', $key)->assertSet('form.notes', 'Chưa được lưu')->assertSee('đã thay đổi');
        $this->assertSame(0, StockEvent::count());
    }

    public function test_shared_lot_picker_uses_codes_and_products_from_all_authorized_origins_without_prices(): void
    {
        $sourceSite = Site::factory()->create();
        $destination = Site::factory()->create();
        $hiddenSite = Site::factory()->create();
        $manager = $this->manager([$sourceSite, $destination, $hiddenSite]);
        $source = $this->draft($manager, $sourceSite, 'TD-SOURCE', 'LOT-VISIBLE');
        app(PostOpeningBalance::class)->handle($manager, 'post-source', ['opening_balance_id' => $source->id, 'version' => 1]);
        $hidden = $this->draft($manager, $hiddenSite, 'TD-HIDDEN', 'LOT-HIDDEN');
        app(PostOpeningBalance::class)->handle($manager, 'post-hidden', ['opening_balance_id' => $hidden->id, 'version' => 1]);
        $actor = $this->postingActor([$sourceSite, $destination], ['opening-balances.manage', 'stock.view']);
        $choices = app(OpeningQuery::class)->sharedLots($actor);
        $this->assertCount(1, $choices);
        $this->assertSame('LOT-VISIBLE', $choices[0]['lot_code']);
        $this->assertEqualsCanonicalizing(['id', 'lot_code', 'product'], array_keys($choices[0]));
        $this->actingAs($actor, 'web')->withSession(['crm.site_id' => $destination->id]);
        $component = Livewire::test(Form::class)->call('addLine')->set('form.lines.0.kind', 'shared')->assertSee('LOT-VISIBLE')->assertDontSee('LOT-HIDDEN');
        $component->set('form.lines.0.lot_id', $choices[0]['id'])->set('form.lines.0.qty', '1.000')->set('form.counted_total_qty', '1.000')->set('form.count_confirmed', true)->call('save')->assertHasNoErrors()->assertRedirect();
        $draft = OpeningBalance::query()->where('site_id', $destination->id)->sole();
        $this->assertSame($choices[0]['id'], $draft->draft_lines[0]['lot_id']);
        $this->assertArrayNotHasKey('lot_code', $draft->draft_lines[0]);
        $this->assertArrayNotHasKey('unit_cost', $draft->draft_lines[0]);
    }

    public function test_hidden_price_or_due_date_draft_cannot_be_opened_for_edit_and_no_price_is_in_html(): void
    {
        $site = Site::factory()->create();
        $manager = $this->manager([$site]);
        $draft = $this->draft($manager, $site, 'TD-PRICE', 'LOT-PRICE', ['unit_cost' => null, 'cost_due_date' => '2026-12-05']);
        $reader = $this->postingActor([$site], ['opening-balances.manage']);
        $this->actingAs($reader, 'web');
        $this->get(route('crm.opening.show', $draft->id))->assertOk()->assertDontSee('2026-12-05')->assertDontSee('Chốt tồn đầu');
        Livewire::test(Form::class, ['opening' => $draft->id])->assertForbidden();
    }

    public function test_stock_ui_local_time_validation_retains_invalid_and_future_filter_values(): void
    {
        $site = Site::factory()->create();
        $actor = $this->manager([$site]);
        $draft = $this->draft($actor, $site, 'TD-STOCK', 'LOT-STOCK');
        app(PostOpeningBalance::class)->handle($actor, 'stock-post', ['opening_balance_id' => $draft->id, 'version' => 1]);
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-02T10:02:00Z')));
        $this->actingAs($actor, 'web')->withSession(['crm.site_id' => $site->id]);
        Livewire::test(StockIndex::class)->set('asOf', '2026-02-30T10:00:00')->assertSet('asOf', '2026-02-30T10:00:00')->assertSee('không');
        Livewire::test(StockIndex::class)->set('asOf', '2027-01-01T10:00:00')->assertSet('asOf', '2027-01-01T10:00:00')->assertSee('tương lai');
        Livewire::test(StockIndex::class)->set('asOf', '2026-12-02T17:00:00')->assertDontSee('LOT-STOCK');
        Livewire::test(StockIndex::class)->set('asOf', '2026-12-02T17:00:01')->assertSee('LOT-STOCK');
    }

    public function test_market_only_account_reads_the_limited_crm_projection_and_revocation_applies_on_refresh(): void
    {
        $site = Site::factory()->create(['code' => 'MARKET-SITE']);
        $manager = $this->manager([$site]);
        $draft = $this->draft($manager, $site, 'TD-MARKET-PRIVATE', 'LOT-MARKET-PRIVATE', ['unit_cost' => '76543.2100']);
        app(PostOpeningBalance::class)->handle($manager, 'market-crm-post', ['opening_balance_id' => $draft->id, 'version' => 1]);
        $actor = $this->postingActor([], ['stock.market.view']);
        $this->actingAs($actor, 'web');
        $this->get(route('crm.stock.market'))->assertOk()->assertSee('MARKET-SITE')->assertSee('2.500')
            ->assertDontSee('LOT-MARKET-PRIVATE')->assertDontSee('TD-MARKET-PRIVATE')->assertDontSee('76543.2100');
        $this->get(route('crm.stock.index'))->assertForbidden();
        $this->get(route('crm.lots.show', ['lot' => Lot::query()->sole()->id, 'site_id' => $site->id]))->assertForbidden();
        $component = Livewire::test(Market::class)->assertSee(Product::query()->sole()->name)->assertDontSee('LOT-MARKET-PRIVATE');
        $actor->roles()->detach();
        $component->call('$refresh')->assertForbidden();
    }

    private function manager(array $sites): User
    {
        return $this->postingActor($sites, ['opening-balances.manage', 'stock.view', 'costs.view', 'costs.manage', 'suppliers.view', 'stock.market.view']);
    }

    private function draft(User $actor, Site $site, string $code, string $lotCode, array $lineOverrides = []): OpeningBalance
    {
        $result = app(SaveOpeningBalance::class)->handle($actor, 'save-'.$code, ['site_id' => $site->id, 'code' => $code, 'opening_at' => '2026-12-01T16:00:00Z',
            'lines' => [[...['lot_code' => $lotCode, 'product_id' => Product::factory()->create()->id, 'condition' => 'SELLABLE', 'qty' => '2.500', 'fifo_estimation_reason' => 'Đối chiếu sổ cũ'], ...$lineOverrides]], 'counted_total_qty' => '2.500', 'count_confirmed' => true]);

        return OpeningBalance::query()->findOrFail($result['document_id']);
    }
}
