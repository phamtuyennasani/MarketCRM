<?php

namespace Tests\Browser\Core;

use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Facebook\WebDriver\Chrome\ChromeDevToolsDriver;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\DuskTestCase;

#[Group('crm-core')]
class NavigationFeedbackTest extends DuskTestCase
{
    public function test_native_menu_click_shows_feedback_before_response_and_dashboard_before_deferred_report(): void
    {
        $this->seed(PermissionSeeder::class);
        $site = Site::factory()->create(['code' => 'WEB-NAV', 'name' => 'Điểm kiểm tra phản hồi menu']);
        $actor = User::factory()->create(['name' => 'Quản lý kiểm tra điều hướng']);
        $actor->roles()->attach(Role::query()->where('code', 'manager')->sole());
        $actor->sites()->attach($site);

        $this->browse(function (Browser $browser) use ($actor): void {
            $browser->resize(1440, 1000)->visit('/login')->waitFor('@login-button')->waitForLivewireToLoad();
            $this->nativeActionReady($browser);
            $browser->type('username', $actor->username)->assertInputValue('username', $actor->username)
                ->type('password', 'password')->press('@login-button')
                ->waitForLocation('/crm/dashboard')->waitFor('@dashboard-shell')->waitFor('@report-page', 15)
                ->waitUntilMissing('@dashboard-report-loading');

            // Only observe real events/DOM. Network delay is imposed by Chromium;
            // neither app responses nor user input are replaced by JavaScript.
            $browser->script(<<<'JS'
                window.__crmNavigationProbe = { trustedPresses: [], pending: [], events: [] };
                document.addEventListener('pointerdown', event => {
                    const anchor = event.target.closest('[data-crm-navigation] a[href]');
                    if (anchor) window.__crmNavigationProbe.trustedPresses.push({
                        trusted: event.isTrusted, path: new URL(anchor.href).pathname, at: performance.now()
                    });
                }, true);
                for (const name of ['livewire:navigate', 'livewire:navigating', 'livewire:navigated']) {
                    document.addEventListener(name, () => window.__crmNavigationProbe.events.push({ name, at: performance.now() }));
                }
                new MutationObserver(records => {
                    for (const record of records) {
                        if (!record.target.hasAttribute('data-crm-navigation-pending')) continue;
                        window.__crmNavigationProbe.pending.push({
                            path: new URL(record.target.href).pathname,
                            currentPath: location.pathname,
                            at: performance.now(),
                            navigating: window.__crmNavigationProbe.events.filter(event => event.name === 'livewire:navigating').length
                        });
                    }
                }).observe(document, { subtree: true, attributes: true, attributeFilter: ['data-crm-navigation-pending'] });
                JS);
            $cdp = new ChromeDevToolsDriver($browser->driver);
            $cdp->execute('Network.enable');
            $cdp->execute('Network.emulateNetworkConditions', [
                'offline' => false, 'latency' => 1200, 'downloadThroughput' => -1, 'uploadThroughput' => -1,
            ]);

            try {
                $browser->waitForNavigate(function (Browser $page): void {
                    $this->nativeClick($page, '[data-crm-navigation] a[href="'.route('crm.products.index').'"]');
                    $this->assertPendingBeforeResponse($page, '/crm/products', '/crm/dashboard', 0);
                    $page->screenshot('navigation-feedback-products-pending');
                })->waitForLocation('/crm/products')->assertMissing('[data-crm-navigation-pending]');
                $browser->waitUntil('document.activeElement?.id === "crm-main-content"');

                $browser->waitForNavigate(function (Browser $page): void {
                    $this->nativeClick($page, '[data-crm-navigation] a[href="'.route('dashboard').'"]');
                    $this->assertPendingBeforeResponse($page, '/crm/dashboard', '/crm/products', 1);
                })->waitForLocation('/crm/dashboard')->waitFor('@dashboard-shell')
                    ->waitFor('@dashboard-report-loading')->assertVisible('@dashboard-report-loading')
                    ->assertMissing('@report-page')->assertMissing('[data-crm-navigation-pending]')
                    ->screenshot('navigation-feedback-dashboard-deferred');
                $browser->waitFor('@report-page', 15)->waitUntilMissing('@dashboard-report-loading')
                    ->assertSeeIn('@report-page', 'Tổng quan kinh doanh')
                    ->assertMissing('[data-crm-navigation-pending]')
                    ->screenshot('navigation-feedback-dashboard-complete');
                $this->assertSame('crm-main-content', $browser->script('return document.activeElement?.id;')[0]);

                $this->assertSame([true, true], $browser->script('return window.__crmNavigationProbe.trustedPresses.map(event => event.trusted);')[0]);
                $this->assertTrue($browser->script(<<<'JS'
                    return window.__crmNavigationProbe.pending.every(pending => {
                        const response = performance.getEntriesByType('resource').find(entry =>
                            new URL(entry.name).pathname === pending.path && entry.responseEnd > pending.at);
                        return !!response;
                    });
                    JS)[0], 'Both menu feedback states must precede the real destination response completion.');
            } finally {
                $cdp->execute('Network.emulateNetworkConditions', [
                    'offline' => false, 'latency' => 0, 'downloadThroughput' => -1, 'uploadThroughput' => -1,
                ]);
            }
        });
    }

    private function assertPendingBeforeResponse(Browser $browser, string $destination, string $current, int $completedNavigations): void
    {
        $path = json_encode($destination, JSON_THROW_ON_ERROR);
        $browser->waitUntil(<<<JS
            Array.from(document.querySelectorAll('[data-crm-navigation-pending]'))
                .some(anchor => new URL(anchor.href).pathname === {$path})
            JS)->assertPathIs($current);
        $this->assertTrue($browser->script(<<<JS
            return window.__crmNavigationProbe.pending.some(pending => pending.path === {$path}
                && pending.currentPath === location.pathname && pending.navigating === {$completedNavigations})
                && !performance.getEntriesByType('resource').some(entry => new URL(entry.name).pathname === {$path});
            JS)[0], 'Menu feedback must be visible while its navigation response is still outstanding.');
    }
}
