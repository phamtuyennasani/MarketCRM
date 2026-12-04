<?php

namespace Tests\Browser\Design;

use Facebook\WebDriver\Chrome\ChromeDevToolsDriver;
use Facebook\WebDriver\WebDriverKeys;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Support\SalesBrowserTestCase;

#[Group('crm-ui')]
class OfficeStockTest extends SalesBrowserTestCase
{
    public function test_grouped_stock_details_filters_keyboard_themes_and_presentation_boundary(): void
    {
        $this->assertTrue((bool) config('crm_ui.modules.stock.enabled'), 'Run this pilot with CRM_UI_OFFICE_STOCK=true.');
        $this->browse(function (Browser $browser): void {
            $browser->resize(1440, 900)->visit('/login')->waitFor('@login-button');
            $this->nativeReplaceText($browser, 'input[name=username]', $this->actor->username);
            $this->nativeReplaceText($browser, 'input[name=password]', 'password');
            $this->nativeClick($browser, '@login-button');
            $browser->waitForLocation('/crm/dashboard')->waitFor('@dashboard-shell');
            $browser->script('window.__presentationBoundaryProbe = true');
            $this->nativeClick($browser, '[data-crm-navigation] a[href="'.route('crm.stock.index').'"]');
            $this->ready($browser, 'stock-index');
            $browser->assertScript('window.__presentationBoundaryProbe === undefined', true)
                ->assertScript('document.querySelector("meta[name=crm-presentation]").content', 'office')
                ->assertSeeIn('.office-stock-table', '38')->assertDontSee('WEB-FIFO-A')->assertDontSee('WEB-FIFO-B');
            $this->assertSame(1, $browser->script('return document.querySelectorAll(".office-stock-table tbody tr").length')[0]);
            $this->assertSame('38', $browser->script('return document.querySelector(".office-stock-table tbody td:nth-child(3)").textContent.trim()')[0]);
            $this->assertOneBundle($browser, 'office');
            $this->capture($browser, 'full-desktop');

            $browser->visit('/crm/stock');
            $this->ready($browser, 'stock-index');
            $this->activateBrowser($browser);
            $browser->driver->action()->sendKeys(null, WebDriverKeys::TAB)->perform();
            $browser->assertFocused('.office-skip-link')->keys('.office-skip-link', WebDriverKeys::ENTER)
                ->waitUntil('document.activeElement.id === "crm-main-content"');

            $trigger = '@stock-details-WEB-FIFO-RAU-WEB-FIFO';
            $browser->waitForLivewire(fn (Browser $page) => $this->nativeClick($page, $trigger))
                ->waitFor('@stock-detail')->assertSeeIn('@stock-detail', 'WEB-FIFO-A')->assertSeeIn('@stock-detail', 'WEB-FIFO-B');
            $this->capture($browser, 'lots-desktop');
            $browser->waitForLivewire(fn (Browser $page) => $this->nativeClick($page, '[aria-label="Đóng chi tiết tồn kho"]'))
                ->waitUntilMissing('@stock-detail')->waitUntil('document.activeElement.hasAttribute("data-stock-detail-trigger")');

            $cdp = new ChromeDevToolsDriver($browser->driver);
            $cdp->execute('Network.enable');
            $cdp->execute('Network.emulateNetworkConditions', ['offline' => false, 'latency' => 700, 'downloadThroughput' => -1, 'uploadThroughput' => -1]);
            try {
                $this->nativeReplaceText($browser, '#stock-search', 'không tồn tại');
                $browser->waitFor('[aria-label="Đang tải tồn kho"]');
                $this->capture($browser, 'loading-desktop');
                $browser->waitForText('Chưa có sản phẩm phù hợp')->assertQueryStringHas('search', 'không tồn tại');
                $this->capture($browser, 'empty-desktop');
            } finally {
                $cdp->execute('Network.emulateNetworkConditions', ['offline' => false, 'latency' => 0, 'downloadThroughput' => -1, 'uploadThroughput' => -1]);
            }
            $browser->visit('/crm/stock?as_of=2099-01-01T00%3A00')->waitFor('@stock-index')->assertSee('Mốc tra cứu không được ở tương lai.');
            $this->capture($browser, 'invalid-filter-desktop');

            foreach ([[1280, 800, 'light'], [1024, 768, 'dark'], [768, 1024, 'light'], [390, 844, 'light'], [320, 640, 'dark'], [2560, 1440, 'light']] as [$width, $height, $theme]) {
                $browser->resize($width, $height)->visit('/crm/stock')->waitFor('@stock-index');
                $browser->script('window.Flux.appearance='.json_encode($theme));
                if ($width <= 768) {
                    $browser->waitForText('Cuộn ngang để xem đầy đủ bảng.');
                }
                $this->capture($browser, 'full-'.$theme.'-'.$width.'x'.$height);
            }
            $browser->resize(1440, 900)->visit('/crm/stock')->waitFor('@stock-index');
            $browser->script('window.__presentationBoundaryProbe = true');
            $this->nativeClick($browser, '[data-crm-navigation] a[href="'.route('dashboard').'"]');
            $browser->waitFor('@dashboard-shell')->assertScript('window.__presentationBoundaryProbe === undefined', true);
            $this->assertOneBundle($browser, 'app');
            $browser->back()->waitFor('@stock-index');
            $this->assertOneBundle($browser, 'office');
            $browser->driver->navigate()->forward();
            $browser->waitFor('@dashboard-shell');
            $this->assertOneBundle($browser, 'app');
        });
        $this->assertRemaining('8.000', '30.000');
    }

    private function assertOneBundle(Browser $browser, string $entry): void
    {
        $styles = $browser->script('return Array.from(document.querySelectorAll("link[rel=stylesheet]")).map(link => new URL(link.href).pathname).filter(path => /\/(app|office)-/.test(path))')[0];
        $this->assertCount(1, $styles);
        $this->assertStringContainsString('/'.$entry.'-', $styles[0]);
    }

    private function capture(Browser $browser, string $name): void
    {
        $browser->driver->executeAsyncScript('const done=arguments[arguments.length-1];document.fonts.ready.then(()=>requestAnimationFrame(()=>requestAnimationFrame(done)));');
        $this->assertTrue($browser->script('return document.documentElement.scrollWidth <= innerWidth')[0], 'Body must not overflow.');
        $directory = dirname(__DIR__, 4).'/docs/evidence/assets/crm-office-stock-20261204';
        if (! is_dir($directory)) {
            mkdir($directory, 0777, true);
        }
        $browser->driver->takeScreenshot($directory.'/'.$name.'.png');
    }
}
