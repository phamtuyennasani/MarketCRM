<?php

namespace Tests\Browser\Design;

use App\Models\Role;
use App\Models\User;
use Facebook\WebDriver\Chrome\ChromeDevToolsDriver;
use Facebook\WebDriver\WebDriverKeys;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Support\SettlementCorrectionsBrowserTestCase;

#[Group('crm-ui')]
class FinalUiReviewTest extends SettlementCorrectionsBrowserTestCase
{
    private array $screens = [];

    public function test_final_roles_viewports_keyboard_and_system_appearance(): void
    {
        $actors = ['manager' => $this->actor];
        foreach (['leader', 'staff', 'restricted'] as $role) {
            $actor = User::factory()->create(['name' => 'Tham chiếu giao diện '.$role]);
            $actor->sites()->attach($this->site);
            if ($role !== 'restricted') {
                $actor->roles()->attach(Role::query()->where('code', $role)->sole());
            }
            $actors[$role] = $actor;
        }
        foreach ($actors as $role => $actor) {
            static::closeAll();
            $this->browse(function (Browser $browser) use ($role, $actor): void {
                $cdp = new ChromeDevToolsDriver($browser->driver);
                $cdp->execute('Page.addScriptToEvaluateOnNewDocument', ['source' => 'window.__crmUiShift=0;new PerformanceObserver(l=>{for(const e of l.getEntries())if(!e.hadRecentInput)window.__crmUiShift+=e.value;}).observe({type:"layout-shift",buffered:true});']);
                $browser->resize(1440, 900)->visit('/login')->waitFor('input[name=username]');
                $this->nativeReplaceText($browser, 'input[name=username]', $actor->username);
                $this->nativeReplaceText($browser, 'input[name=password]', 'password');
                $this->nativeClick($browser, '@login-button');
                $browser->waitForLocation('/crm/dashboard')->waitFor('@dashboard-shell');
                $pages = [
                    'dashboard' => ['/crm/dashboard', '[dusk=dashboard-shell]'],
                    'stock' => ['/crm/stock', $role === 'restricted' ? '[data-error-page="403"]' : '[dusk=stock-index]'],
                    'sale' => ['/crm/sales/create', '[data-error-page="403"]'],
                    'receipt' => ['/crm/payment-receipts/'.$this->receipt->id, $role === 'manager' ? '[dusk=payment-receipt-show]' : '[data-error-page="403"]'],
                    'users' => ['/crm/users', $role === 'manager' ? '[dusk=identity-users]' : '[data-error-page="403"]'],
                ];
                foreach ($pages as $page => [$url, $selector]) {
                    $profiles = [[1440, 900, 'light'], [1280, 720, 'light'], [768, 1024, 'light'], [390, 844, 'light'], [390, 844, 'dark']];
                    if ($role === 'manager') {
                        $profiles = [...$profiles, [320, 640, 'light'], [1024, 768, 'dark'], [2560, 1440, 'light']];
                    }
                    foreach ($profiles as [$width, $height, $theme]) {
                        $browser->resize($width, $height)->visit($url)->waitFor($selector, 15);
                        if ($page === 'dashboard' && $role === 'manager') {
                            $browser->waitFor('@report-page', 15);
                        }
                        $this->appearance($browser, $theme);
                        if ($role === 'manager' && $page === 'dashboard' && $width === 1440) {
                            $this->activateBrowser($browser);
                            $browser->driver->action()->sendKeys(null, WebDriverKeys::TAB)->perform();
                            $browser->assertFocused('.crm-skip-link')
                                ->keys('.crm-skip-link', WebDriverKeys::ENTER);
                            $browser->waitUntil('document.activeElement.id === "crm-main-content"');
                        }
                        $metrics = $this->capture($browser, $role.'-'.$page.'-'.$theme.'-'.$width.'x'.$height);
                        if ($role !== 'manager') {
                            $this->assertNotContains('Người dùng', $metrics['navigationLabels']);
                        }
                    }
                }
                if ($role === 'manager') {
                    $browser->resize(390, 844)->visit('/settings/appearance')->waitFor('@settings-appearance');
                    $browser->assertTitleContains('Giao diện');
                    $browser->script('window.Flux.appearance="system"');
                    $cdp->execute('Emulation.setEmulatedMedia', ['features' => [['name' => 'prefers-color-scheme', 'value' => 'dark']]]);
                    $browser->waitUntil('document.documentElement.classList.contains("dark")');
                    $this->capture($browser, 'manager-appearance-system-dark-390x844');
                    $cdp->execute('Emulation.setEmulatedMedia', ['features' => [['name' => 'prefers-color-scheme', 'value' => 'light']]]);
                    $browser->waitUntil('!document.documentElement.classList.contains("dark")');
                    $this->capture($browser, 'manager-appearance-system-light-390x844');
                    $cdp->execute('Emulation.setEmulatedMedia', ['features' => []]);
                }
            });
        }
    }

    private function appearance(Browser $browser, string $theme): void
    {
        $browser->script('if(window.Flux){window.Flux.appearance='.json_encode($theme).';}else{document.documentElement.dataset.appearance='.json_encode($theme).';document.documentElement.classList.toggle("dark",'.json_encode($theme === 'dark').');}');
    }

    private function capture(Browser $browser, string $name): array
    {
        $browser->driver->executeAsyncScript('const d=arguments[arguments.length-1];document.fonts.ready.then(()=>requestAnimationFrame(()=>requestAnimationFrame(d)));');
        $metrics = $browser->driver->executeScript(<<<'JS'
            const navigation=performance.getEntriesByType('navigation')[0];
            return {width:innerWidth,height:innerHeight,clientWidth:document.documentElement.clientWidth,
                scrollWidth:document.documentElement.scrollWidth,scrollHeight:document.documentElement.scrollHeight,
                heading:document.querySelector('h1')?.textContent.trim(),title:document.title,
                theme:document.documentElement.classList.contains('dark')?'dark':'light',
                tableRows:document.querySelectorAll('tbody tr').length,controls:document.querySelectorAll('input,select,textarea,button').length,
                documentMs:navigation.responseEnd-navigation.requestStart,resources:performance.getEntriesByType('resource').length,
                livewireRequests:performance.getEntriesByType('resource').filter(x=>x.name.includes('/update')).length,
                layoutShift:window.__crmUiShift??null,shell:document.body.classList.contains('crm-app') || document.body.classList.contains('office-app'),
                presentation:document.querySelector('meta[name="crm-presentation"]')?.content ?? 'legacy',
                progressColor:getComputedStyle(document.body).getPropertyValue('--livewire-progress-bar-color').trim().toLowerCase(),
                navigationLabels:[...document.querySelectorAll('[data-crm-navigation] a')].map(x=>x.textContent.trim())};
            JS);
        $this->assertLessThanOrEqual($metrics['clientWidth'], $metrics['scrollWidth'], $name.' horizontal overflow');
        if ($metrics['shell']) {
            $this->assertSame($metrics['theme'] === 'dark' ? '#9ed5b0' : '#286047', $metrics['progressColor']);
        }
        $stage = getenv('CRM_UI_CAPTURE_STAGE') ?: 'final-review';
        if (! preg_match('/\A[a-z][a-z0-9-]{0,39}\z/', $stage)) {
            throw new \LogicException('Use a safe evidence stage.');
        }
        $directory = dirname(__DIR__, 4).'/docs/evidence/assets/crm-ui-'.$stage;
        if (! is_dir($directory)) {
            mkdir($directory, 0777, true);
        }
        $browser->driver->takeScreenshot($directory.'/'.$name.'.png');
        $this->screens[$name] = $metrics;
        file_put_contents($directory.'/screens.json', json_encode($this->screens, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return $metrics;
    }
}
