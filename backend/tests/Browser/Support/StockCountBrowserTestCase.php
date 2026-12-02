<?php

namespace Tests\Browser\Support;

use App\Models\Lot;
use App\Models\Product;
use App\Models\Reason;
use App\Models\Role;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\StockCount;
use App\Models\User;
use App\Modules\Inventory\Actions\PostOpeningBalance;
use App\Modules\Inventory\Actions\SaveOpeningBalance;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use App\Modules\Shifts\Actions\OpenShift;
use App\Support\Clock\BusinessCalendar;
use App\Support\Clock\Clock;
use Carbon\CarbonImmutable;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

abstract class StockCountBrowserTestCase extends DuskTestCase
{
    use DatabaseMigrations;

    protected Site $site;

    protected User $actor;

    protected Lot $lot;

    protected Reason $adjustmentReason;

    protected string $shiftId;

    protected function setUp(): void
    {
        static::closeAll();
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        $this->site = Site::factory()->create(['code' => 'WEB-COUNT', 'name' => 'Điểm kiểm kê trình duyệt']);
        $this->actor = User::factory()->create(['name' => 'Quản lý kiểm kê trình duyệt']);
        $this->actor->roles()->attach(Role::query()->where('code', 'manager')->sole());
        $this->actor->sites()->attach($this->site);
        $product = Product::factory()->create(['code' => 'WEB-COUNT-RAU', 'name' => 'Rau kiểm kê trình duyệt']);
        $this->adjustmentReason = Reason::factory()->create(['type' => 'ADJUSTMENT', 'name' => 'Chênh lệch cân thực tế']);
        $clock = app(Clock::class);
        $opening = app(SaveOpeningBalance::class)->handle($this->actor, 'web-count-opening-save', [
            'site_id' => $this->site->id, 'code' => 'WEB-COUNT-OPENING',
            'opening_at' => $clock->now()->modify('-1 minute')->format('Y-m-d\TH:i:s.u\Z'),
            'counted_total_qty' => '27', 'count_confirmed' => true,
            'lines' => [['lot_code' => 'WEB-COUNT-LOT', 'product_id' => $product->id, 'condition' => 'SELLABLE',
                'qty' => '27', 'origin_received_at' => $clock->now()->modify('-1 day')->format('Y-m-d\TH:i:s.u\Z')]],
        ]);
        app(PostOpeningBalance::class)->handle($this->actor, 'web-count-opening-post', ['opening_balance_id' => $opening['document_id'], 'version' => 1]);
        $today = app(BusinessCalendar::class)->today();
        $period = app(CreateBusinessPeriod::class)->handle($this->actor, 'web-count-period-create', ['start_date' => $today,
            'end_date' => CarbonImmutable::parse($today)->addDay()->format('Y-m-d')]);
        app(ActivateBusinessPeriod::class)->handle($this->actor, 'web-count-period-activate', ['business_period_id' => $period['document_id'], 'version' => 1]);
        $this->shiftId = app(OpenShift::class)->handle($this->actor, 'web-count-shift-open', ['site_id' => $this->site->id,
            'business_period_id' => $period['document_id']])['document_id'];
        $this->lot = Lot::query()->sole();
    }

    protected function ready(Browser $browser, string $dusk): void
    {
        $browser->waitFor('@'.$dusk)->waitForLivewireToLoad()
            ->waitUntil("performance.getEntriesByType('paint').some(entry => entry.name === 'first-contentful-paint')");
        $selector = json_encode('[dusk="'.$dusk.'"]', JSON_THROW_ON_ERROR);
        $browser->waitUntil(<<<JS
            (() => {
                const element = document.querySelector({$selector});
                if (!element || !window.Livewire) return false;
                const root = element.closest('[wire\\\\:id]');
                if (root && !window.Livewire.find(root.getAttribute('wire:id'))) return false;
                return Array.from(element.querySelectorAll('input,select,textarea'))
                    .filter(input => input.type !== 'file' && !input.disabled && !input.closest('[inert]')
                        && input.getAttributeNames().some(name => name.startsWith('wire:model')))
                    .every(input => !!input._x_model);
            })()
            JS);
        $browser->driver->executeAsyncScript('const done = arguments[arguments.length - 1]; requestAnimationFrame(() => requestAnimationFrame(done));');
        $browser->driver->takeScreenshot();
    }

    protected function login(Browser $browser): void
    {
        $this->activateBrowser($browser);
        $browser->resize(1280, 900)->visit('/login');
        $this->ready($browser, 'login-button');
        $browser->type('email', $this->actor->email)->assertInputValue('email', $this->actor->email)
            ->type('password', 'password')->assertInputValue('password', 'password')
            ->press('@login-button')->waitForLocation('/crm/dashboard')->waitFor('@dashboard-shell');
    }

    protected function beginCount(Browser $browser): StockCount
    {
        $browser->visit('/crm/stock-counts');
        $this->ready($browser, 'stock-counts-index');
        $browser->waitForLivewire(fn (Browser $page) => $page->click('@count-prepare-begin'))->waitFor('@count-begin-confirmation');
        $this->ready($browser, 'count-begin-confirmation');
        $browser->click('@count-begin')->waitFor('@stock-count-show');
        $this->ready($browser, 'stock-count-show');
        $count = StockCount::query()->where('status', 'DRAFT')->sole();
        $browser->assertPathIs('/crm/stock-counts/'.$count->id)->assertSeeIn('@count-status', 'Đang nhập số cân');
        foreach ($count->lines()->orderBy('line_no')->get() as $index => $line) {
            $browser->assertInputValue('@count-actual-'.$index, '');
            $this->assertNull($line->actual_qty);
        }

        return $count;
    }

    protected function saveActual26(Browser $browser, StockCount $count, string $sellableBook = '27.000'): void
    {
        $this->activateBrowser($browser);
        $this->assertContains($sellableBook, ['24.000', '27.000']);
        $lines = $count->lines()->orderBy('line_no')->get();
        $this->assertCount(2, $lines);
        $this->assertSame(['SELLABLE' => $sellableBook, 'HOLD' => $sellableBook === '24.000' ? '3.000' : '0.000'],
            $lines->pluck('book_qty', 'condition')->all());
        foreach ($lines as $index => $line) {
            $actual = $line->condition === 'SELLABLE' ? ($sellableBook === '24.000' ? '23' : '26') : $line->book_qty;
            $browser->type('@count-actual-'.$index, $actual)->assertInputValue('@count-actual-'.$index, $actual);
            if ($line->condition === 'SELLABLE') {
                $browser->select('@count-adjustment-reason-'.$index, $this->adjustmentReason->id)
                    ->assertSelected('@count-adjustment-reason-'.$index, $this->adjustmentReason->id)
                    ->keys('@count-adjustment-reason-'.$index, '{escape}', '{tab}');
            }
        }
        $browser->waitForLivewire(fn (Browser $page) => $page->click('@count-save'))
            ->assertSee('Đã lưu số cân; sổ kho chưa thay đổi.');
        $count->refresh();
        $this->assertSame(2, $count->version);
        $this->assertSame('26.000', $count->lines()->sum('actual_qty'));
        $this->assertBalanceTotal('27.000');
        $this->assertDatabaseCount('inventory_adjustments', 0);
    }

    protected function transition(Browser $browser, string $operation, string $status): void
    {
        $browser->waitForLivewire(fn (Browser $page) => $page->click('@count-prepare-'.$operation))->waitFor('@count-action-confirmation');
        $this->ready($browser, 'count-action-confirmation');
        $browser->waitForLivewire(fn (Browser $page) => $page->click('@count-confirm'))->assertSeeIn('@count-status', $status);
    }

    protected function assertBalanceTotal(string $expected): void
    {
        $this->assertSame($expected, StockBalance::query()->whereHas('location', fn ($query) => $query->where('site_id', $this->site->id))->sum('qty'));
    }

    /** @return array<string, mixed> */
    protected function countState(Browser $browser): array
    {
        return $browser->script(<<<'JS'
            const root = document.querySelector('[dusk="stock-count-show"]');
            const component = window.Livewire.find(root.getAttribute('wire:id'));
            return {requestKey: component.requestKey, operation: component.operation, form: component.form,
                expectedVersion: component.expectedVersion, expectedShiftVersion: component.expectedShiftVersion};
            JS)[0];
    }
}
