<?php

namespace Tests\Browser\Core;

use App\Models\User;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\DuskTestCase;

#[Group('crm-core')]
class BootstrapTest extends DuskTestCase
{
    public function test_user_can_login_view_crm_and_logout_on_desktop_and_tablet(): void
    {
        $user = User::factory()->create(['name' => 'Nhân viên thử', 'email' => 'browser@example.test']);

        $this->browse(function (Browser $browser) use ($user): void {
            $browser->resize(1280, 800)
                ->visit('/login')->waitFor('input[name="email"]')->waitForLivewireToLoad()
                ->type('email', $user->email)->type('password', 'password')
                ->press('@login-button')->waitForLocation('/crm/dashboard')->waitFor('@dashboard-shell')->waitForLivewireToLoad()
                ->assertPresent('@dashboard-shell')->assertSee('MarketCRM')
                ->assertSee('Chưa có dữ liệu')->screenshot('B01-desktop')
                ->resize(768, 1024)->assertPresent('@dashboard-shell')
                ->screenshot('B01-tablet');

            $browser->resize(1280, 800);
            $this->waitForAccountMenuAfterResize($browser);
            $browser->click('@account-menu')->waitFor('@logout-button')->press('@logout-button')
                ->waitForLocation('/login')->visit('/crm/dashboard')->assertPathIs('/login');
        });
    }

    private function waitForAccountMenuAfterResize(Browser $browser): void
    {
        $browser->waitFor('@account-menu')->waitUsing(5, 100, function () use ($browser): bool {
            return $browser->driver->executeAsyncScript(<<<'JS'
                const done = arguments[arguments.length - 1];
                const button = document.querySelector('[dusk="account-menu"]');
                if (!button || button.disabled || button.closest('[inert]')) return done(false);
                const before = button.getBoundingClientRect();
                requestAnimationFrame(() => requestAnimationFrame(() => {
                    const after = button.getBoundingClientRect();
                    const top = document.elementFromPoint(after.x + after.width / 2, after.y + after.height / 2);
                    done(button.isConnected && after.width > 0 && after.height > 0
                        && after.x >= 0 && after.y >= 0 && after.right <= innerWidth && after.bottom <= innerHeight
                        && before.x === after.x && before.y === after.y && before.width === after.width && before.height === after.height
                        && (top === button || button.contains(top)));
                }));
                JS);
        }, 'Account menu did not settle inside the viewport after resizing.');
    }
}
