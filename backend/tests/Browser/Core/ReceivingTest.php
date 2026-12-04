<?php

namespace Tests\Browser\Core;

use App\Models\GoodsReceipt;
use App\Models\Product;
use App\Models\PurchasePlan;
use App\Models\Role;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\Supplier;
use App\Models\User;
use App\Modules\Inventory\Actions\PostOpeningBalance;
use App\Modules\Inventory\Actions\SaveOpeningBalance;
use App\Modules\Purchasing\Actions\ReceiveGoods;
use App\Modules\Purchasing\PurchasePlanCommands;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use App\Modules\Shifts\Actions\OpenShift;
use App\Support\Clock\BusinessCalendar;
use App\Support\Clock\Clock;
use Carbon\CarbonImmutable;
use Database\Seeders\PermissionSeeder;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\DuskTestCase;

#[Group('crm-core')]
#[Group('crm-b05')]
class ReceivingTest extends DuskTestCase
{
    private Site $site;

    private User $manager;

    private Product $product;

    private Supplier $supplier;

    private string $shiftId;

    protected function setUp(): void
    {
        static::closeAll();
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        $this->site = Site::factory()->create(['code' => 'WEB-NH', 'name' => 'Điểm nhận rau sáng']);
        $this->manager = User::factory()->create(['name' => 'Quản lý thử thực nhận']);
        $this->manager->roles()->attach(Role::query()->where('code', 'manager')->sole());
        $this->manager->sites()->attach($this->site);
        $this->product = Product::factory()->create(['code' => 'WEB-NH-TOM', 'name' => 'Cà chua thử thực nhận']);
        $this->supplier = Supplier::factory()->create(['code' => 'WEB-NCC', 'name' => 'Nhà cung cấp rau riêng']);
        $opening = app(SaveOpeningBalance::class)->handle($this->manager, 'web-opening-save', [
            'site_id' => $this->site->id, 'code' => 'WEB-NH-OPEN', 'opening_at' => app(Clock::class)->now()->modify('-1 minute')->format('Y-m-d\TH:i:s.u\Z'),
            'lines' => [], 'counted_total_qty' => '0', 'count_confirmed' => true,
        ]);
        app(PostOpeningBalance::class)->handle($this->manager, 'web-opening-post', ['opening_balance_id' => $opening['document_id'], 'version' => 1]);
        $today = app(BusinessCalendar::class)->today();
        $period = app(CreateBusinessPeriod::class)->handle($this->manager, 'web-period-create', ['start_date' => $today, 'end_date' => CarbonImmutable::parse($today)->addDay()->format('Y-m-d')]);
        app(ActivateBusinessPeriod::class)->handle($this->manager, 'web-period-activate', ['business_period_id' => $period['document_id'], 'version' => 1]);
        $shift = app(OpenShift::class)->handle($this->manager, 'web-shift-open', ['site_id' => $this->site->id, 'business_period_id' => $period['document_id']]);
        $this->shiftId = $shift['document_id'];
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
                const root = element.closest('[wire\\\\:id]');
                if (root && !window.Livewire.find(root.getAttribute('wire:id'))) return false;
                return Array.from(element.querySelectorAll('input, select, textarea'))
                    .filter(input => input.type !== 'file')
                    .filter(input => input.getAttributeNames().some(name => name.startsWith('wire:model')))
                    .every(input => !!input._x_model && !input.disabled && !input.closest('[inert]'));
            })()
            JS);
        $this->activateBrowser($browser);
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

    public function test_office_plans_receipt_and_reads_actual_goods_received_by_the_field_channel(): void
    {
        $this->browse(function (Browser $browser): void {
            $this->login($browser, $this->manager);
            $browser->visit('/crm/purchase-plans');
            $this->ready($browser, 'purchase-plans-index');
            $browser->click('@purchase-plan-create')->waitFor('@purchase-plan-form');
            $this->ready($browser, 'purchase-plan-form');
            $browser->type('@purchase-plan-code', 'WEB-PLAN-100')->assertInputValue('@purchase-plan-code', 'WEB-PLAN-100')
                ->select('@purchase-plan-supplier', $this->supplier->id)->assertSelected('@purchase-plan-supplier', $this->supplier->id)
                ->keys('@purchase-plan-supplier', '{escape}', '{tab}')
                ->select('@purchase-plan-product-0', $this->product->id)->assertSelected('@purchase-plan-product-0', $this->product->id)
                ->keys('@purchase-plan-product-0', '{escape}', '{tab}')
                ->type('@purchase-plan-qty-0', '0')->assertInputValue('@purchase-plan-qty-0', '0');
            $browser->waitForLivewire(fn (Browser $page) => $page->click('@purchase-plan-save'))
                ->assertSee('Số kg phải lớn hơn 0')->assertEnabled('@purchase-plan-qty-0');
            $this->assertDatabaseCount('purchase_plans', 0);
            $browser->type('@purchase-plan-qty-0', '100')->assertInputValue('@purchase-plan-qty-0', '100')
                ->click('@purchase-plan-save')->waitFor('@purchase-plan-show');
            $plan = PurchasePlan::query()->sole();
            $this->assertSame('DRAFT', $plan->status);
            $browser->assertSee($this->product->name)->assertSee('100.000');
            $this->ready($browser, 'purchase-plan-show');
            $browser->waitForLivewire(fn (Browser $page) => $page->click('@purchase-plan-send'));
            $this->ready($browser, 'purchase-plan-action');
            $browser->waitForLivewire(fn (Browser $page) => $page->click('@purchase-plan-confirm'));
            $this->assertSame('SENT', $plan->fresh()->status);
            $this->assertDatabaseCount('goods_receipts', 0);
            $this->assertDatabaseCount('stock_movements', 0);
            $this->ready($browser, 'purchase-plan-show');
            $browser->assertMissing('@purchase-plan-receive')
                ->visit('/crm/purchase-plans/'.$plan->id.'/receive')->waitFor('[data-error-page="403"]')
                ->assertSee('Thực hiện thao tác này trên ứng dụng Flutter.');
            $source = $plan->lines()->sole();
            $receipt = app(ReceiveGoods::class)->handle($this->manager, $plan->id, 'office-field-receive-96', [
                'site_id' => $this->site->id, 'expected_shift_id' => $this->shiftId, 'version' => $plan->fresh()->version,
                'lines' => [['purchase_plan_line_id' => $source->id, 'accepted_qty' => '96']],
            ]);
            $browser->visit('/crm/goods-receipts/'.$receipt['document_id'])->waitFor('@goods-receipt-show')
                ->assertSee('96.000')->screenshot('office-receipt-96-desktop');
            $this->assertSame('PARTIAL', $plan->fresh()->status);
            $this->assertDatabaseCount('lots', 1);
            $this->assertSame('96.000', StockBalance::query()->sole()->qty);
            $browser->visit('/crm/purchase-plans/'.$plan->id);
            $this->ready($browser, 'purchase-plan-show');
            $browser->assertSee('4.000')->assertMissing('@purchase-plan-receive');
            $receipt = app(ReceiveGoods::class)->handle($this->manager, $plan->id, 'office-field-receive-4', [
                'site_id' => $this->site->id, 'expected_shift_id' => $this->shiftId, 'version' => $plan->fresh()->version,
                'lines' => [['purchase_plan_line_id' => $source->id, 'accepted_qty' => '4']],
            ]);
            $browser->visit('/crm/goods-receipts/'.$receipt['document_id'])->waitFor('@goods-receipt-show')->assertSee('4.000')
                ->resize(768, 1024)->screenshot('office-receipt-4-tablet');
            $browser->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true);
            $this->assertSame('RECEIVED', $plan->fresh()->status);
            $this->assertSame('100.000', StockBalance::query()->sum('qty'));
            $this->assertDatabaseCount('goods_receipts', 2);
            $this->assertDatabaseCount('lots', 2);
            $this->assertDatabaseCount('stock_movements', 2);
            $browser->visit('/crm/stock')->waitFor('@stock-index')->assertSee('96.000')->assertSee('4.000');
            $this->artisan('crm:reconcile-inventory')->assertSuccessful();
        });
    }

    public function test_native_receipt_reader_sees_own_lot_without_supplier_or_cost_fields(): void
    {
        $plan = app(PurchasePlanCommands::class)->save($this->manager, 'web-hidden-save', ['site_id' => $this->site->id, 'code' => 'WEB-HIDDEN',
            'supplier_id' => $this->supplier->id, 'expected_date' => app(BusinessCalendar::class)->today(),
            'lines' => [['product_id' => $this->product->id, 'planned_qty' => '1', 'optional_expected_cost' => '12345.6789']]]);
        app(PurchasePlanCommands::class)->send($this->manager, $plan['document_id'], 'web-hidden-send', ['site_id' => $this->site->id, 'version' => 1]);
        $source = PurchasePlan::query()->whereKey($plan['document_id'])->sole()->lines()->sole();
        $receipt = app(ReceiveGoods::class)->handle($this->manager, $plan['document_id'], 'web-hidden-receive', ['site_id' => $this->site->id,
            'expected_shift_id' => $this->shiftId, 'version' => 2, 'lines' => [['purchase_plan_line_id' => $source->id, 'accepted_qty' => '1', 'unit_cost' => '12345.6789']]]);
        $staff = User::factory()->create(['name' => 'Nhân viên đọc phiếu nhận']);
        $staff->roles()->attach(Role::query()->where('code', 'staff')->sole());
        $staff->sites()->attach($this->site);
        $this->browse(function (Browser $browser) use ($staff, $receipt): void {
            $this->login($browser, $staff);
            $browser->visit('/crm/goods-receipts/'.$receipt['document_id']);
            $this->ready($browser, 'goods-receipt-show');
            $browser->assertSee($this->product->name)->assertSee('1.000')
                ->assertDontSee($this->supplier->name)->assertDontSee('12345.6789')->assertDontSee('Giá vốn/kg')
                ->resize(768, 1024)->screenshot('B05-receipt-staff-tablet');
            $browser->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true);
            $this->assertDatabaseCount('goods_receipts', 1);
            $this->assertSame('1.000', GoodsReceipt::query()->sole()->total_qty);
        });
    }
}
