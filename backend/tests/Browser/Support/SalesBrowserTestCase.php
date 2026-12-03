<?php

namespace Tests\Browser\Support;

use App\Models\Lot;
use App\Models\Product;
use App\Models\Role;
use App\Models\Site;
use App\Models\StockBalance;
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
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

abstract class SalesBrowserTestCase extends DuskTestCase
{
    protected Site $site;

    protected User $actor;

    protected Product $product;

    protected string $shiftId;

    /** @var list<Lot> */
    protected array $lots;

    protected function setUp(): void
    {
        static::closeAll();
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        $this->site = Site::factory()->create(['code' => 'WEB-FIFO', 'name' => 'Điểm bán FIFO trình duyệt']);
        $this->actor = $this->salesActor('Người bán FIFO');
        $this->product = Product::factory()->create(['code' => 'WEB-FIFO-RAU', 'name' => 'Rau bán FIFO riêng']);
        $clock = app(Clock::class);
        $opening = app(SaveOpeningBalance::class)->handle($this->actor, 'web-sale-opening-save', [
            'site_id' => $this->site->id, 'code' => 'WEB-SALE-OPENING', 'opening_at' => $clock->now()->modify('-1 minute')->format('Y-m-d\TH:i:s.u\Z'),
            'counted_total_qty' => '38', 'count_confirmed' => true,
            'lines' => [
                ['lot_code' => 'WEB-FIFO-A', 'product_id' => $this->product->id, 'condition' => 'SELLABLE', 'qty' => '8', 'origin_received_at' => $clock->now()->modify('-2 days')->format('Y-m-d\TH:i:s.u\Z'), 'cost_due_date' => $this->openingCostDueDate()],
                ['lot_code' => 'WEB-FIFO-B', 'product_id' => $this->product->id, 'condition' => 'SELLABLE', 'qty' => '30', 'origin_received_at' => $clock->now()->modify('-1 day')->format('Y-m-d\TH:i:s.u\Z'), 'cost_due_date' => $this->openingCostDueDate()],
            ],
        ]);
        app(PostOpeningBalance::class)->handle($this->actor, 'web-sale-opening-post', ['opening_balance_id' => $opening['document_id'], 'version' => 1]);
        $today = app(BusinessCalendar::class)->today();
        $period = app(CreateBusinessPeriod::class)->handle($this->actor, 'web-sale-period-create', ['start_date' => $today, 'end_date' => CarbonImmutable::parse($today)->addDay()->format('Y-m-d')]);
        app(ActivateBusinessPeriod::class)->handle($this->actor, 'web-sale-period-activate', ['business_period_id' => $period['document_id'], 'version' => 1]);
        $this->shiftId = app(OpenShift::class)->handle($this->actor, 'web-sale-shift-open', ['site_id' => $this->site->id, 'business_period_id' => $period['document_id']])['document_id'];
        $this->lots = Lot::query()->orderBy('fifo_at')->orderBy('id')->get()->all();
    }

    protected function openingCostDueDate(): ?string
    {
        return null;
    }

    protected function salesActor(string $name): User
    {
        $actor = User::factory()->create(['name' => $name]);
        $actor->roles()->attach(Role::query()->where('code', 'manager')->sole());
        $actor->sites()->attach($this->site);

        return $actor;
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
                    .filter(input => input.type !== 'file' && input.getAttributeNames().some(name => name.startsWith('wire:model')))
                    .every(input => !!input._x_model && !input.disabled && !input.closest('[inert]'));
            })()
            JS);
        $browser->driver->executeAsyncScript('const done = arguments[arguments.length - 1]; requestAnimationFrame(() => requestAnimationFrame(done));');
        $browser->driver->takeScreenshot();
    }

    protected function openCart(Browser $browser, ?User $actor = null): void
    {
        $actor ??= $this->actor;
        $this->activateBrowser($browser);
        $browser->resize(1280, 900)->visit('/login');
        $this->ready($browser, 'login-button');
        $browser->type('username', $actor->username)->assertInputValue('username', $actor->username)
            ->type('password', 'password')->assertInputValue('password', 'password')
            ->press('@login-button')->waitForLocation('/crm/dashboard')->visit('/crm/sales/create');
        $this->ready($browser, 'sales-create');
    }

    protected function fillAndPreview(Browser $browser, string $qty = '12'): void
    {
        $this->activateBrowser($browser);
        $browser->select('@sale-product-0', $this->product->id)->assertSelected('@sale-product-0', $this->product->id)
            ->keys('@sale-product-0', '{escape}', '{tab}')
            ->click('@sale-qty-0')->waitUntil('document.activeElement === document.querySelector(\'[dusk="sale-qty-0"]\')')
            ->type('@sale-qty-0', $qty)->assertInputValue('@sale-qty-0', $qty)
            ->type('@sale-price-0', '15000')->assertInputValue('@sale-price-0', '15.000')
            ->waitForLivewire(fn (Browser $page) => $page->press('@sale-preview'))->waitFor('@sale-confirm');
    }

    /** @return array<string, mixed> */
    protected function cartState(Browser $browser): array
    {
        return $browser->script(<<<'JS'
            const root = document.querySelector('[dusk="sales-create"]');
            const component = window.Livewire.find(root.getAttribute('wire:id'));
            return {requestKey: component.requestKey, confirmedInput: component.confirmedInput,
                preview: component.preview, pending: component.pending, needsReview: component.needsReview};
            JS)[0];
    }

    protected function assertRemaining(string $first, string $second): void
    {
        $this->assertSame($first, StockBalance::query()->whereHas('location', fn ($query) => $query->where('site_id', $this->site->id))->where('lot_id', $this->lots[0]->id)->sole()->qty);
        $this->assertSame($second, StockBalance::query()->whereHas('location', fn ($query) => $query->where('site_id', $this->site->id))->where('lot_id', $this->lots[1]->id)->sole()->qty);
    }
}
