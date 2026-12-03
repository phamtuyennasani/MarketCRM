<?php

declare(strict_types=1);

namespace Tests\Browser\Design;

use App\Models\Role;
use App\Models\User;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Support\SettlementCorrectionsBrowserTestCase;

#[Group('crm-ui')]
class UiReferenceTest extends SettlementCorrectionsBrowserTestCase
{
    public function test_reference_screens_preserve_role_access_at_desktop_tablet_and_mobile_sizes(): void
    {
        $directory = $this->artifactDirectory();
        $actors = ['manager' => $this->actor];
        foreach (['leader', 'staff', 'restricted'] as $role) {
            $actor = User::factory()->create(['name' => 'Tham chiếu giao diện '.$role]);
            $actor->sites()->attach($this->site);
            if ($role !== 'restricted') {
                $actor->roles()->attach(Role::query()->where('code', $role)->sole());
            }
            $actors[$role] = $actor;
        }
        $records = [];

        foreach ($actors as $role => $actor) {
            static::closeAll();
            $this->browse(function (Browser $browser) use ($actor, $role, $directory, &$records): void {
                $browser->resize(1440, 900)->visit('/login')->waitFor('input[name="username"]');
                $this->nativeReplaceText($browser, 'input[name="username"]', $actor->username);
                $this->nativeReplaceText($browser, 'input[name="password"]', 'password');
                $this->nativeClick($browser, '@login-button');
                $browser->waitForLocation('/crm/dashboard')->waitFor('@dashboard-shell');
                $pages = [
                    'dashboard' => ['/crm/dashboard', '[dusk="dashboard-shell"]'],
                    'stock' => ['/crm/stock', $role === 'restricted' ? '[data-error-page="403"]' : '[dusk="stock-index"]'],
                    'sale' => ['/crm/sales/create', $role === 'manager' ? '[dusk="sales-create"]' : '[data-error-page="403"]'],
                    'receipt' => ['/crm/payment-receipts/'.$this->receipt->id, $role === 'manager' ? '[dusk="payment-receipt-show"]' : '[data-error-page="403"]'],
                    'users' => ['/crm/users', $role === 'manager' ? '[dusk="identity-users"]' : '[data-error-page="403"]'],
                ];
                foreach ($pages as $page => [$url, $selector]) {
                    foreach ([[1440, 900], [1280, 720], [768, 1024], [390, 844]] as [$width, $height]) {
                        $browser->resize($width, $height)->visit($url)->waitFor($selector, 15);
                        if ($page === 'dashboard' && $role === 'manager') {
                            $browser->waitFor('@report-page', 15);
                        }
                        $browser->driver->executeAsyncScript('const done=arguments[arguments.length-1];document.fonts.ready.then(()=>requestAnimationFrame(()=>requestAnimationFrame(done)));');
                        $metrics = $browser->driver->executeScript(<<<'JS'
                            const navigation = performance.getEntriesByType('navigation')[0];
                            return {
                                width: innerWidth, height: innerHeight,
                                scrollWidth: document.documentElement.scrollWidth,
                                scrollHeight: document.documentElement.scrollHeight,
                                heading: document.querySelector('h1')?.textContent.trim() ?? null,
                                tableRows: document.querySelectorAll('tbody tr').length,
                                controls: document.querySelectorAll('input,select,textarea,button').length,
                                documentMs: navigation ? navigation.responseEnd-navigation.requestStart : null,
                                resources: performance.getEntriesByType('resource').length,
                                livewireRequests: performance.getEntriesByType('resource').filter(x=>x.name.includes('/update')).length,
                                navigationLabels: Array.from(document.querySelectorAll('[data-crm-navigation] a')).map(x=>x.textContent.trim()),
                            };
                            JS);
                        if (! str_starts_with(getenv('CRM_UI_CAPTURE_STAGE') ?: '', 'baseline')) {
                            $this->assertLessThanOrEqual($metrics['width'], $metrics['scrollWidth'], $role.'/'.$page.' must not overflow the body horizontally.');
                        }
                        if ($role !== 'manager') {
                            $this->assertNotContains('Người dùng', $metrics['navigationLabels']);
                        }
                        $name = $role.'-'.$page.'-'.$width.'x'.$height;
                        $browser->driver->takeScreenshot($directory.'/'.$name.'.png');
                        $records[$name] = $metrics;
                    }
                }
            });
        }

        file_put_contents($directory.'/screens.json', json_encode($records, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    private function artifactDirectory(): string
    {
        $stage = getenv('CRM_UI_CAPTURE_STAGE') ?: 'verification';
        if (preg_match('/\A[a-z][a-z0-9-]{0,39}\z/', $stage) !== 1) {
            throw new \LogicException('Use a safe UI evidence stage.');
        }
        $directory = dirname(__DIR__, 4).'/docs/evidence/assets/crm-ui-'.$stage;
        if (! is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        return $directory;
    }
}
