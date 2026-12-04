<?php

namespace Tests\Browser\Core;

use App\Models\BusinessPeriod;
use App\Models\OpeningBalance;
use App\Models\Product;
use App\Models\Role;
use App\Models\Shift;
use App\Models\Site;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\DuskTestCase;

#[Group('crm-core')]
#[Group('crm-b04')]
class OpeningAndShiftTest extends DuskTestCase
{
    protected function setUp(): void
    {
        static::closeAll();
        parent::setUp();
        $this->seed(PermissionSeeder::class);
    }

    private function actor(Site ...$sites): User
    {
        $user = User::factory()->create(['name' => 'Quản lý thử tồn đầu']);
        $user->roles()->attach(Role::where('code', 'manager')->sole());
        $user->sites()->attach(array_map(fn (Site $site) => $site->id, $sites));

        return $user;
    }

    private function ready(Browser $browser, string $dusk): void
    {
        $browser->waitFor('@'.$dusk)->waitForLivewireToLoad()
            ->waitUntil("performance.getEntriesByType('paint').some(entry => entry.name === 'first-contentful-paint')");
        $selector = json_encode('[dusk="'.$dusk.'"]', JSON_THROW_ON_ERROR);
        $browser->waitUntil(<<<JS
            (() => {
                const element = document.querySelector({$selector});
                if (!element || !window.Livewire) return false;
                return Array.from(element.querySelectorAll('input, select, textarea'))
                    .filter(input => input.getAttributeNames().some(name => name.startsWith('wire:model')))
                    .every(input => !!input._x_model);
            })()
            JS);
        $browser->driver->executeAsyncScript('const done = arguments[arguments.length - 1]; requestAnimationFrame(() => requestAnimationFrame(done));');
        $browser->driver->takeScreenshot();
    }

    private function login(Browser $browser, User $actor): void
    {
        $browser->resize(1280, 900)->visit('/login');
        $this->ready($browser, 'login-button');
        $browser->type('username', $actor->username)->assertInputValue('username', $actor->username)
            ->type('password', 'password')->assertInputValue('password', 'password')
            ->press('@login-button')->waitForLocation('/crm/dashboard')->waitFor('@dashboard-shell');
    }

    private function chooseSite(Browser $browser, Site $site, bool $accept = true): void
    {
        $this->ready($browser, 'site-switcher');
        $browser->select('@site-select', $site->id)->assertSelected('@site-select', $site->id)
            ->keys('@site-select', '{escape}', '{tab}');
        $expected = json_encode($site->id, JSON_THROW_ON_ERROR);
        $browser->waitUntil(<<<JS
            window.Livewire.find(document.querySelector('[dusk="site-switcher"]').getAttribute('wire:id')).siteId === {$expected}
            JS);
        $this->ready($browser, 'site-switcher');
        $browser->waitUntil(<<<'JS'
            (() => {
                const button = document.querySelector('[dusk="site-confirm"]');
                if (!button || button.disabled || typeof button.__livewire_confirm !== 'function') return false;
                const box = button.getBoundingClientRect();
                return document.elementFromPoint(box.x + box.width / 2, box.y + box.height / 2) === button;
            })()
            JS);
        if ($accept) {
            $browser->waitForLivewire(fn (Browser $page) => $page->click('@site-confirm')->waitForDialog()->acceptDialog());
        } else {
            $browser->click('@site-confirm')->waitForDialog()->dismissDialog();
        }
    }

    public function test_web03_zero_opening_gates_shift_and_cancelled_site_change_keeps_draft(): void
    {
        $site = Site::factory()->create(['code' => 'WEB-ZERO', 'name' => 'Điểm tồn bằng không']);
        $other = Site::factory()->create(['code' => 'WEB-OTHER']);
        $actor = $this->actor($site, $other);

        $this->browse(function (Browser $browser) use ($actor, $site, $other): void {
            $this->login($browser, $actor);
            $this->chooseSite($browser, $site);
            $browser->visit('/crm/periods');
            $this->ready($browser, 'periods-index');
            $browser->waitForLivewire(fn (Browser $page) => $page->click('@period-create'));
            $this->ready($browser, 'period-form');
            $browser->waitForLivewire(fn (Browser $page) => $page->click('@period-save'))
                ->assertSee('Đã tạo kỳ nháp');
            $period = BusinessPeriod::sole();
            $browser->visit('/crm/periods/'.$period->id);
            $this->ready($browser, 'period-show');
            $browser->waitForLivewire(fn (Browser $page) => $page->click('@period-activate'));
            $this->ready($browser, 'period-action-form');
            $browser->waitForLivewire(fn (Browser $page) => $page->click('@period-confirm'));
            $this->assertSame('ACTIVE', $period->fresh()->status);

            $browser->visit('/crm/shifts');
            $this->ready($browser, 'shifts-index');
            $browser->waitForLivewire(fn (Browser $page) => $page->click('@shift-open'));
            $this->ready($browser, 'shift-form');
            $browser->waitForLivewire(fn (Browser $page) => $page->click('@shift-save'))
                ->assertSee('tồn đầu');
            $this->assertDatabaseCount('shifts', 0);

            $browser->visit('/crm/opening-balances/create');
            $this->ready($browser, 'opening-form');
            $browser->type('@opening-code', 'WEB-ZERO-OPENING')->assertInputValue('@opening-code', 'WEB-ZERO-OPENING')
                ->type('@opening-counted', '0.000')->assertInputValue('@opening-counted', '0.000');
            $this->chooseSite($browser, $other, false);
            $browser->assertInputValue('@opening-code', 'WEB-ZERO-OPENING')->assertInputValue('@opening-counted', '0.000');
            $browser->keys('@opening-confirm-count', '{space}')->assertChecked('@opening-confirm-count');
            $this->ready($browser, 'opening-form');
            $browser->click('@opening-save')->waitFor('@opening-show');
            $document = OpeningBalance::sole();
            $this->assertSame('DRAFT', $document->status);
            $this->assertSame('OPENING_IN_PROGRESS', $site->fresh()->opening_status);
            $this->ready($browser, 'opening-show');
            $browser->waitForLivewire(fn (Browser $page) => $page->click('@opening-prepare-post'));
            $this->ready($browser, 'opening-show');
            $browser->waitForLivewire(fn (Browser $page) => $page->click('@opening-post'))
                ->assertSee('Đã chốt')->screenshot('B04-zero-opening-desktop');
            $this->assertSame('READY_TO_OPERATE', $site->fresh()->opening_status);
            $this->assertDatabaseCount('stock_events', 1);
            $this->assertDatabaseCount('stock_movements', 0);
            $this->assertDatabaseCount('stock_balances', 0);

            $browser->visit('/crm/shifts');
            $this->ready($browser, 'shifts-index');
            $browser->waitForLivewire(fn (Browser $page) => $page->click('@shift-open'));
            $this->ready($browser, 'shift-form');
            $browser->waitForLivewire(fn (Browser $page) => $page->click('@shift-save'));
            $browser->waitForLivewire(fn (Browser $page) => $page->click('@financial-command-confirm'))->assertSee('Đã mở ca');
            $this->assertDatabaseCount('shifts', 1);
            // The shell stays compact; shift details remain on the shift page.
            $browser->visit('/crm/dashboard')->waitFor('@dashboard-shell')->assertMissing('@operating-context')
                ->visit('/crm/shifts/'.Shift::sole()->id)->waitFor('@shift-show')
                ->assertSeeIn('@shift-show', $period->label)
                ->assertSeeIn('@shift-show', 'Đang mở')->assertSeeIn('@shift-show', 'Chỉ kho')
                ->resize(768, 1024)->screenshot('B04-shift-detail-tablet');
        });
    }

    public function test_web03_nonzero_opening_is_read_back_as_stock_and_ledger_in_the_browser(): void
    {
        $site = Site::factory()->create(['code' => 'WEB-STOCK']);
        $actor = $this->actor($site);
        $product = Product::factory()->create(['code' => 'WEB-RAU', 'name' => 'Rau tồn đầu trình duyệt']);

        $this->browse(function (Browser $browser) use ($actor, $product): void {
            $this->login($browser, $actor);
            $browser->visit('/crm/opening-balances/create');
            $this->ready($browser, 'opening-form');
            $browser->type('@opening-code', 'WEB-STOCK-OPENING')->assertInputValue('@opening-code', 'WEB-STOCK-OPENING')
                ->type('@opening-counted', '7.125')->assertInputValue('@opening-counted', '7.125')
                ->waitForLivewire(fn (Browser $page) => $page->click('@opening-add-line'));
            $this->ready($browser, 'opening-form');
            $browser->type('@opening-lot-code-0', 'WEB-STOCK-LOT')->assertInputValue('@opening-lot-code-0', 'WEB-STOCK-LOT')
                ->select('@opening-product-0', $product->id)->keys('@opening-product-0', '{escape}', '{tab}')
                ->type('@opening-qty-0', '7.125')->assertInputValue('@opening-qty-0', '7.125')
                ->type('input[wire\\:model="form.lines.0.fifo_estimation_reason"]', 'Kiểm kê mở đầu, chưa biết ngày gốc.')
                ->keys('@opening-confirm-count', '{space}')->assertChecked('@opening-confirm-count');
            $browser->click('@opening-save')->waitFor('@opening-show');
            $this->ready($browser, 'opening-show');
            $browser->assertSee($product->name)->assertSee('7.125')
                ->waitForLivewire(fn (Browser $page) => $page->click('@opening-prepare-post'));
            $this->ready($browser, 'opening-show');
            $browser->waitForLivewire(fn (Browser $page) => $page->click('@opening-post'))->assertSee('Đã chốt');
            $browser->visit('/crm/stock')->waitFor('@stock-index');
            $this->ready($browser, 'stock-index');
            $browser->assertSee($product->name)->assertSee('WEB-STOCK-LOT')->assertSee('7.125')
                ->screenshot('B04-stock-desktop')
                ->waitForLivewire(fn (Browser $page) => $page->select('@stock-tab', 'movements'))
                ->assertSee($product->name)->assertSee('7.125')->resize(768, 1024)
                ->screenshot('B04-ledger-tablet');
            $this->assertDatabaseCount('stock_movements', 1);
            $this->assertDatabaseHas('stock_balances', ['qty' => '7.125']);
        });
    }
}
