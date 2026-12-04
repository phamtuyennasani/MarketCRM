<?php

namespace Tests\Browser\Core;

use App\Models\Customer;
use App\Models\NotificationInbox;
use App\Models\NotificationPreference;
use App\Models\Permission;
use App\Models\Product;
use App\Models\RequestResult;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\DuskTestCase;

#[Group('crm-core')]
#[Group('crm-b03')]
class B03Test extends DuskTestCase
{
    protected function setUp(): void
    {
        // Each case rebuilds the database and has a different actor. Also reset the
        // WebDriver session so native dialog/focus state cannot leak across cases.
        static::closeAll();
        parent::setUp();
        $this->seed(PermissionSeeder::class);
    }

    private function actor(string $role, array $sites): User
    {
        $actor = User::factory()->create(['name' => $role === 'manager' ? 'Quản lý thử B03' : 'Nhân viên thử B03']);
        $actor->roles()->attach(Role::where('code', $role)->sole());
        $actor->sites()->attach(collect($sites)->pluck('id'));

        return $actor;
    }

    private function login(Browser $browser, User $actor): void
    {
        $browser->driver->manage()->deleteAllCookies();
        $browser->resize(1280, 900)->visit('/login')->waitForLivewireToLoad();
        $this->painted($browser);
        $browser->type('username', $actor->username)->assertInputValue('username', $actor->username)
            ->type('password', 'password')->assertInputValue('password', 'password')->press('@login-button')
            ->waitForLocation('/crm/dashboard')->waitFor('@dashboard-shell')->waitForLivewireToLoad();
    }

    private function painted(Browser $browser): void
    {
        // Chromium can acknowledge WebDriver input while suppressing its delivery
        // until the new document has painted. DOM/Livewire readiness is earlier.
        $browser->waitUntil("performance.getEntriesByType('paint').some(entry => entry.name === 'first-contentful-paint')");
        $browser->driver->executeAsyncScript(<<<'JS'
            const done = arguments[arguments.length - 1];
            requestAnimationFrame(() => requestAnimationFrame(() => done()));
            JS);
        // Capture the compositor surface so its newly painted frame has reached
        // the browser process; JavaScript frame callbacks alone do not imply this.
        $browser->driver->takeScreenshot();
    }

    private function ready(Browser $browser, string $dusk): void
    {
        $this->painted($browser);
        $selector = json_encode('[dusk="'.$dusk.'"]', JSON_THROW_ON_ERROR);
        $browser->waitFor('@'.$dusk)->waitForLivewireToLoad()->waitUntil(<<<JS
            (() => {
                const element = document.querySelector({$selector});
                if (! element || ! window.Livewire) return false;
                try {
                    if (! window.Livewire.find(element.getAttribute('wire:id'))) return false;
                    // Registration precedes Alpine's directive setup during wire:navigate.
                    // Wait for the form controls, not only the component registry entry.
                    return Array.from(element.querySelectorAll('input, select, textarea'))
                        .filter(input => input.type !== 'file' && input.getAttributeNames().some(name => name.startsWith('wire:model')))
                        .every(input => !! input._x_model && ! input.disabled && ! input.closest('[inert]'));
                } catch { return false; }
            })()
            JS);
    }

    private function switchSite(Browser $browser, Site $site): void
    {
        $this->painted($browser);
        if ($browser->script("return !!document.querySelector('[data-flux-sidebar-on-mobile][data-flux-sidebar-collapsed-mobile]');")[0]) {
            $browser->waitFor('@sidebar-toggle');
            $this->nativeClick($browser, '@sidebar-toggle');
            $browser->waitUntil("!document.querySelector('[data-flux-sidebar-on-mobile][data-flux-sidebar-collapsed-mobile]')");
        }
        $this->ready($browser, 'site-switcher');
        $expectedSite = json_encode($site->id, JSON_THROW_ON_ERROR);
        $browser->select('@site-select', $site->id)->assertSelected('@site-select', $site->id);
        $this->exitNativeSelect($browser);
        $browser->waitUntil(<<<JS
                window.Livewire.find(document.querySelector('[dusk="site-switcher"]').getAttribute('wire:id')).siteId === {$expectedSite}
                JS);
        $this->painted($browser);
        $browser->waitUntil(<<<'JS'
            (() => {
                const button = document.querySelector('[dusk="site-confirm"]');
                if (! button || button.disabled || typeof button.__livewire_confirm !== 'function') return false;
                const box = button.getBoundingClientRect();
                return document.elementFromPoint(box.x + box.width / 2, box.y + box.height / 2) === button;
            })()
            JS)
            ->waitForLivewire(function (Browser $browser): void {
                $this->nativeClick($browser, '@site-confirm');
                $browser->waitForDialog()->acceptDialog();
            })->waitUntil(<<<JS
                document.querySelector('[dusk="site-select"]')?.value === {$expectedSite}
                JS)->assertSelected('@site-select', $site->id);
        if ($browser->script("return !!document.querySelector('[data-flux-sidebar-on-mobile]:not([data-flux-sidebar-collapsed-mobile])');")[0]) {
            $this->nativeClick($browser, '[data-flux-sidebar-collapse] button');
            $browser->waitUntil("!!document.querySelector('[data-flux-sidebar-on-mobile][data-flux-sidebar-collapsed-mobile]')");
        }
    }

    #[Group('crm-b03-scope')]
    public function test_web01_staff_selects_only_assigned_sites_and_menu_and_direct_urls_enforce_permissions(): void
    {
        $siteA = Site::factory()->create(['code' => 'DIEM-A', 'name' => 'Điểm A']);
        $siteB = Site::factory()->create(['code' => 'DIEM-B', 'name' => 'Điểm B']);
        $unassigned = Site::factory()->create(['code' => 'DIEM-C', 'name' => 'Điểm ngoài phân công']);
        $actor = $this->actor('staff', [$siteA, $siteB]);
        $product = Product::factory()->create(['code' => 'WEB-SCOPE', 'name' => 'Rau trong danh mục chung']);

        $this->browse(function (Browser $browser) use ($actor, $siteA, $siteB, $unassigned, $product): void {
            $this->login($browser, $actor);
            $browser->assertPresent('a[href$="/crm/products"]')->assertPresent('a[href$="/crm/customers"]')
                ->assertMissing('a[href$="/crm/suppliers"]')->assertMissing('a[href$="/crm/users"]')
                ->assertMissing('option[value="'.$unassigned->id.'"]')
                ->visit('/crm/products')->waitFor('@catalog-index')->assertSee($product->name);
            $this->switchSite($browser, $siteA);
            $browser->waitFor('@catalog-index')->assertSee($product->name)->assertDontSee('Tạo mới')
                ->assertMissing('@catalog-edit');
            $this->switchSite($browser, $siteB);
            $browser->visit('/crm/products')->waitFor('@catalog-index')->assertSelected('@site-select', $siteB->id)
                ->assertSee($product->name)->screenshot('B03-site-scope-desktop');
            // Keep the same Chrome session through native confirms, SPA navigation,
            // logout and another real login so browser isolation cannot hide a UI bug.
            $browser->click('@account-menu')->press('@logout-button')->waitForLocation('/login');
            $this->login($browser, $actor);
            $browser->visit('/crm/products');
            $this->switchSite($browser, $siteB);
            $browser->waitFor('@catalog-index')->assertSee($product->name);
            $browser->resize(768, 1024);
            $this->switchSite($browser, $siteA);
            $browser->waitFor('@catalog-index')->assertSelected('@site-select', $siteA->id)
                ->assertVisible('@sidebar-toggle')->assertMissing('@operating-context')
                ->screenshot('B03-site-scope-tablet')->resize(390, 844);
            $this->switchSite($browser, $siteB);
            $browser->waitFor('@catalog-index')->assertSelected('@site-select', $siteB->id)
                ->assertVisible('@sidebar-toggle')->assertMissing('@operating-context')
                ->screenshot('B03-site-scope-mobile')->resize(1280, 900);
            $browser->visit('/crm/products/'.$product->id.'/edit')->assertSee('403')
                ->visit('/crm/suppliers')->assertSee('403')->visit('/crm/users')->assertSee('403');
        });
    }

    public function test_web01_locked_account_cannot_continue_an_existing_browser_session(): void
    {
        $site = Site::factory()->create();
        $actor = $this->actor('staff', [$site]);

        $this->browse(function (Browser $browser) use ($actor): void {
            $this->login($browser, $actor);
            $browser->visit('/crm/products')->waitFor('@catalog-index')->assertSee('Sản phẩm');
            $actor->forceFill(['is_active' => false])->save();
            $browser->visit('/crm/dashboard')->waitForLocation('/login')->waitFor('@login-button')
                ->assertPresent('@login-button')->assertMissing('@account-menu');
        });
    }

    public function test_web02_manager_creates_edits_deactivates_and_rereads_product_on_desktop_and_tablet(): void
    {
        $site = Site::factory()->create(['code' => 'DIEM-A', 'name' => 'Điểm A']);
        $actor = $this->actor('manager', [$site]);

        $this->browse(function (Browser $browser) use ($actor): void {
            $this->login($browser, $actor);
            $browser->visit('/crm/products/create');
            $this->ready($browser, 'catalog-form');
            $browser->type('@catalog-code', 'WEB-B03-P1')->assertInputValue('@catalog-code', 'WEB-B03-P1')
                ->type('@catalog-name', 'Rau B03 ban đầu')->assertInputValue('@catalog-name', 'Rau B03 ban đầu')
                ->press('@catalog-save')->waitFor('@catalog-show')->assertSee('Rau B03 ban đầu');
            $product = Product::where('code', 'WEB-B03-P1')->sole();
            $this->assertSame(1, $product->version);
            $browser->click('@catalog-edit');
            $this->ready($browser, 'catalog-form');
            $browser->type('@catalog-name', 'Rau B03 đã ngừng')->assertInputValue('@catalog-name', 'Rau B03 đã ngừng')
                ->click('@catalog-active')
                ->press('@catalog-save')->waitFor('@catalog-show')->assertSee('Rau B03 đã ngừng')
                ->assertSee('Ngừng sử dụng')
                ->assertSee($product->fresh()->updated_at->setTimezone(config('crm.business_timezone'))->format('d/m/Y H:i:s'))
                ->screenshot('B03-catalog-desktop');
            $browser->refresh()->waitFor('@catalog-show')->assertSee('Rau B03 đã ngừng')
                ->assertSee('Ngừng sử dụng')->resize(768, 1024)->assertPresent('@catalog-show')
                ->screenshot('B03-catalog-tablet');
            $this->assertFalse($product->fresh()->is_active);
            $this->assertSame(2, $product->fresh()->version);
            $this->assertSame(1, Product::count());
            $this->assertSame(2, RequestResult::where('operation', 'catalog.products.save')->count());
        });
    }

    public function test_web02_staff_confirms_duplicate_phone_and_creates_a_separate_customer_without_merging(): void
    {
        $site = Site::factory()->create(['code' => 'DIEM-A', 'name' => 'Điểm A']);
        $actor = $this->actor('staff', [$site]);
        $existing = Customer::factory()->create(['code' => 'KH-GOC', 'name' => 'Khách gốc B03', 'phone' => '0901 234 567', 'phone_normalized' => '0901234567']);

        $this->browse(function (Browser $browser) use ($actor, $existing): void {
            $this->login($browser, $actor);
            $browser->visit('/crm/customers/create');
            $this->ready($browser, 'catalog-form');
            $browser->type('@catalog-code', 'KH-RIENG')->assertInputValue('@catalog-code', 'KH-RIENG')
                ->type('@catalog-name', 'Khách riêng B03')->assertInputValue('@catalog-name', 'Khách riêng B03')
                ->type('@catalog-phone', '+84 901 234 567')->assertInputValue('@catalog-phone', '+84 901 234 567')
                ->press('@catalog-save')->waitFor('@catalog-confirm-duplicate')->assertSee($existing->name)
                ->assertSee('Số điện thoại đã được dùng.')->screenshot('B03-customer-warning-desktop');
            $this->assertSame(1, Customer::count());
            $this->assertSame(0, RequestResult::where('operation', 'catalog.customers.save')->count());
            $browser->press('@catalog-confirm-duplicate')->waitFor('@catalog-show')->assertSee('Khách riêng B03');
            $this->assertSame(2, Customer::where('phone_normalized', '0901234567')->count());
            $this->assertSame('Khách gốc B03', $existing->fresh()->name);
            $this->assertSame('KH-GOC', $existing->fresh()->code);
        });
    }

    #[Group('crm-b03-notifications')]
    public function test_notifications_empty_inbox_and_preferences_save_and_reload_in_real_browser_database(): void
    {
        $site = Site::factory()->create(['code' => 'DIEM-A', 'name' => 'Điểm A']);
        $actor = $this->actor('staff', [$site]);

        $this->browse(function (Browser $browser) use ($actor): void {
            $this->login($browser, $actor);
            $browser->visit('/crm/notifications')->waitFor('@notification-inbox')->assertSee('Chưa có thông báo phù hợp')
                ->assertSeeIn('@unread-count', '0 chưa đọc')->assertDisabled('@notifications-read-all')
                ->screenshot('B03-inbox-desktop');
            $this->ready($browser, 'notification-inbox');
            $browser->click('a[href$="/notification-preferences"]');
            $this->ready($browser, 'notification-preferences');
            $purchase = 'input[aria-label="Nhận push Nhập hàng"]';
            $browser->assertChecked($purchase)->click($purchase)->assertNotChecked($purchase)
                ->waitForLivewire(fn (Browser $browser) => $browser->press('@preferences-save'))
                ->waitForText('Đã lưu tùy chọn thông báo.')->assertNotChecked($purchase)
                ->refresh()->waitFor('@notification-preferences')->assertNotChecked($purchase)
                ->resize(768, 1024)->assertPresent('@notification-preferences')->screenshot('B03-preferences-tablet');
            $this->assertSame(0, NotificationInbox::count());
            $this->assertFalse(NotificationPreference::where('user_id', $actor->id)->where('category', 'purchase')->sole()->push_enabled);
            $actor->roles()->first()->permissions()->detach(Permission::where('code', 'notifications.view')->sole());
            $browser->refresh()->assertSee('403')->visit('/crm/notifications')->assertSee('403');
        });
    }
}
