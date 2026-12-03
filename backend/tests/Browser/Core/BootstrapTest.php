<?php

namespace Tests\Browser\Core;

use App\Models\User;
use Facebook\WebDriver\Chrome\ChromeDevToolsDriver;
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
            $this->viewport($browser, 1280, 800);
            $browser->visit('/login')->waitFor('input[name="username"]')->waitForLivewireToLoad()
                ->type('username', $user->username)->type('password', 'password')
                ->press('@login-button')->waitForLocation('/crm/dashboard')->waitFor('@dashboard-shell')->waitForLivewireToLoad()
                ->assertPresent('@dashboard-shell')->assertSee('MarketCRM')
                ->assertSee('Chưa có dữ liệu')->screenshot('B01-desktop');
            $this->viewport($browser, 768, 1024);
            $browser->assertPresent('@dashboard-shell')->screenshot('B01-tablet');

            $this->viewport($browser, 1280, 800);
            $this->waitForAccountMenuAfterResize($browser);
            $this->nativeClick($browser, '@account-menu');
            $browser->waitFor('@logout-button')->press('@logout-button')
                ->waitForLocation('/login')->visit('/crm/dashboard')->assertPathIs('/login');
        });
    }

    private function viewport(Browser $browser, int $width, int $height): void
    {
        (new ChromeDevToolsDriver($browser->driver))->execute('Emulation.setDeviceMetricsOverride', [
            'width' => $width, 'height' => $height, 'deviceScaleFactor' => 1, 'mobile' => false,
        ]);
        $browser->waitUntil('window.innerWidth === '.$width.' && window.innerHeight === '.$height);
        $this->assertSame([$width, $height], $browser->script('return [window.innerWidth, window.innerHeight];')[0]);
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
