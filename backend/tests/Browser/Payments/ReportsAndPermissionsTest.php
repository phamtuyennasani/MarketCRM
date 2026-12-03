<?php

declare(strict_types=1);

namespace Tests\Browser\Payments;

use App\Models\ReportExport;
use Facebook\WebDriver\Chrome\ChromeDevToolsDriver;
use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\Remote\DesiredCapabilities;
use Facebook\WebDriver\Remote\DriverCommand;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use Facebook\WebDriver\WebDriverKeys;
use Laravel\Dusk\Browser;
use Laravel\Dusk\Chrome\SupportsChrome;
use Laravel\Dusk\Concerns\ProvidesBrowser;
use PHPUnit\Framework\Attributes\BeforeClass;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Payments\Reporting\GoldenReportTestCase;

/** WEB12 reuses the committed real-command golden graph; only the private HTTP process has a test clock. */
#[Group('crm-b18')]
class ReportsAndPermissionsTest extends GoldenReportTestCase
{
    use ProvidesBrowser, SupportsChrome;

    #[BeforeClass]
    public static function prepare(): void
    {
        $path = getenv('DUSK_CHROMEDRIVER_PATH');
        if (! is_string($path) || ! is_executable($path)) {
            throw new \RuntimeException('Pinned native driver required.');
        }
        static::useChromedriver($path);
        static::startChromeDriver(['--port=9515']);
        for ($attempt = 0; $attempt < 50; $attempt++) {
            $socket = @fsockopen('127.0.0.1', 9515, timeout: 0.1);
            if ($socket !== false) {
                fclose($socket);

                return;
            }
            usleep(100000);
        }
        throw new \RuntimeException('Native driver did not become ready.');
    }

    protected function setUp(): void
    {
        static::closeAll();
        parent::setUp();
        Browser::$baseUrl = rtrim(config('app.url'), '/');
        Browser::$storeScreenshotsAt = base_path('tests/Browser/screenshots');
        Browser::$storeConsoleLogAt = base_path('tests/Browser/console');
        Browser::$storeSourceAt = base_path('tests/Browser/source');
        Browser::$userResolver = fn () => $this->actor;
    }

    protected function driver(): RemoteWebDriver
    {
        $binary = getenv('CHROME_BINARY');
        if (! is_string($binary) || ! is_executable($binary)) {
            throw new \RuntimeException('Pinned native browser required.');
        }
        $options = (new ChromeOptions)->setBinary($binary)->setExperimentalOption('prefs', [
            'credentials_enable_service' => false, 'profile.password_manager_enabled' => false,
        ])->addArguments(['--window-size=1440,900', '--disable-search-engine-choice-screen', '--disable-smooth-scrolling',
            '--headless=new', '--disable-gpu', '--no-sandbox']);
        $driver = RemoteWebDriver::create('http://127.0.0.1:9515', DesiredCapabilities::chrome()->setCapability(ChromeOptions::CAPABILITY, $options));
        (new ChromeDevToolsDriver($driver))->execute('Page.addScriptToEvaluateOnNewDocument', [
            'source' => file_get_contents(base_path('tests/Browser/Support/input-diagnostics.js')),
        ]);

        return $driver;
    }

    public function test_web12_two_shift_golden_filters_original_effective_source_links_and_same_key_export_after_response_loss(): void
    {
        $g = $this->goldenReports();
        $this->assertSame('2026-12-05T10:03:00.000000Z', $g['as_of']);
        $this->browse(function (Browser $browser) use ($g): void {
            $browser->visit('/login');
            $this->ready($browser, 'login-button');
            $this->nativeInput($browser, 'input[name="username"]', $this->actor->username);
            $this->nativeInput($browser, 'input[name="password"]', 'password');
            $browser->click('@login-button')->waitForLocation('/crm/dashboard');
            $input = ['site_ids' => [$this->site->id], 'business_period_id' => $g['period_a'], 'as_of' => $g['as_of'], 'mode' => 'ORIGINAL'];
            $browser->visit('/crm/reports/payments/collections?'.http_build_query($input));
            $this->ready($browser, 'financial-report-page');
            $browser->assertSeeIn('@financial-summary-current_sale_amount', '7.000.000 đ')
                ->assertSeeIn('@financial-summary-debt_collection_amount', '2.000.000 đ')
                ->assertSeeIn('@financial-summary-historical_refund_amount', '0 đ')->assertSeeIn('@financial-summary-retained_amount', '9.000.000 đ');
            $browser->scrollIntoView('@financial-report-summary');
            $this->viewport($browser, 1440, 900, 'B18-golden-original-1440x900');
            $this->select($browser, '@financial-report-mode', 'EFFECTIVE');
            $this->apply($browser);
            $browser->assertSeeIn('@financial-summary-debt_collection_amount', '1.800.000 đ')
                ->assertSeeIn('@financial-summary-historical_refund_amount', '200.000 đ')->assertSeeIn('@financial-summary-retained_amount', '9.000.000 đ');
            $browser->scrollIntoView('@financial-report-summary');
            $this->viewport($browser, 1440, 900, 'B18-golden-effective-1440x900');
            $this->select($browser, '@financial-report-seller', $g['seller_id']);
            $this->apply($browser);
            $browser->assertSeeIn('@financial-summary-retained_amount', '7.000.000 đ');
            $this->select($browser, '@financial-report-seller', '');
            $this->select($browser, '@financial-report-collector', $g['collector_id']);
            $this->apply($browser);
            $browser->assertSeeIn('@financial-summary-retained_amount', '2.000.000 đ')
                ->assertSeeIn('@financial-summary-debt_collection_amount', '1.800.000 đ')->assertSee('Người thu C');
            $browser->scrollIntoView('@financial-report-summary');
            $this->viewport($browser, 768, 1024, 'B18-golden-collector-768x1024');
            $browser->waitForLivewire(fn (Browser $page) => $page->click('@financial-report-export-prepare'));
            $state = $this->exportState($browser);
            $browser->script(<<<'JS'
                const original = window.fetch.bind(window);
                window.__b18Lost = null;
                window.fetch = async (input, options) => {
                    let request;
                    try { request = JSON.parse(options?.body ?? '{}'); } catch {}
                    if (!request?.components?.some(c => c.calls?.some(call => call.method === 'exportCsv'))) return original(input, options);
                    window.fetch = original;
                    const response = await original(input, options);
                    const body = await response.clone().text();
                    window.__b18Lost = {status: response.status, received: body.length > 0};
                    throw new TypeError('Injected loss after actual report export committed.');
                };
                JS);
            $browser->click('@financial-report-export')->waitUntil('window.__b18Lost?.status === 200 && window.__b18Lost.received');
            $this->assertSame($state, $this->exportState($browser));
            $this->assertSame(1, ReportExport::query()->count());
            $record = ReportExport::query()->sole();
            $this->assertSame($g['collector_id'], $state['exportInput']['collector_id']);
            $this->assertArrayNotHasKey('seller_id', $state['exportInput']);
            $this->assertSame(['2000000', '1800000'], [$record->result_snapshot['summary']['retained_amount'],
                $record->result_snapshot['summary']['debt_collection_amount']]);
            $this->assertSame($state['exportInput']['expected_source_fingerprint'], $record->source_manifest['source_fingerprint']);
            $before = $this->rowDigests();
            unset($before['sessions']); // HTTP session activity is not business/claim history.
            $browser->waitForLivewire(fn (Browser $page) => $page->click('@financial-report-export-lookup'))->waitFor('@financial-report-download');
            $this->assertSame($state['exportKey'], $this->exportState($browser)['exportKey']);
            $this->assertSame($before, $this->rowDigests(array_keys($before)));
            $this->assertSame($record->id, $this->exportState($browser)['exportId']);
            $file = $browser->driver->executeAsyncScript(<<<'JS'
                const done = arguments[arguments.length - 1];
                fetch(document.querySelector('[dusk="financial-report-download"]').href).then(async response => {
                    const bytes = await response.arrayBuffer();
                    const digest = await crypto.subtle.digest('SHA-256', bytes);
                    done({status: response.status, header: response.headers.get('X-Content-SHA256'), sha256: [...new Uint8Array(digest)].map(b => b.toString(16).padStart(2,'0')).join('')});
                }).catch(error => done({error: String(error)}));
                JS);
            $this->assertRefundResult(['status' => 200, 'header' => $record->sha256, 'sha256' => $record->sha256], $file);
            foreach ([
                ['revenue', 'period_a', 'financial-summary-net_sales_amount', '10.000.000 đ'],
                ['receivables', 'period_b', 'financial-summary-closing_amount', '3.300.000 đ'],
                ['refunds', 'period_b', 'financial-summary-actual_paid_amount', '200.000 đ'],
                ['cash', 'period_a', 'financial-row-difference_amount', '-10.000 đ'],
                ['handovers', 'period_a', 'financial-summary-accepted_amount', '1.190.000 đ'],
            ] as [$kind, $period, $selector, $expected]) {
                $browser->visit('/crm/reports/payments/'.$kind.'?'.http_build_query([...$input, 'business_period_id' => $g[$period], 'mode' => 'EFFECTIVE']));
                $this->ready($browser, 'financial-report-page');
                $browser->assertSeeIn('@'.$selector, $expected);
            }
            $browser->scrollIntoView('@financial-report-summary');
            $this->viewport($browser, 768, 1024, 'B18-golden-handover-768x1024');
            $browser->visit('/crm/customers/'.$g['x'])->waitFor('@customer-financial-reports')->assertSeeIn('@customer-financial-total', '3.000.000 đ');
            $browser->visit('/crm/reports/payments/refunds?'.http_build_query([...$input, 'mode' => 'EFFECTIVE']));
            $this->ready($browser, 'financial-report-page');
            $browser->assertPresent('a[href^="/crm/return-financial-resolutions/"]');
        });
        $this->assertSame('540000', $this->checkoutSession->fresh()->posted_balance);
        $this->assertLedgersReconcile();
    }

    private function ready(Browser $browser, string $dusk): void
    {
        $browser->waitFor('@'.$dusk)->waitForLivewireToLoad();
        $browser->driver->switchTo()->window($browser->driver->getWindowHandle());
        (new ChromeDevToolsDriver($browser->driver))->execute('Page.bringToFront');
        $browser->waitUntil('document.hasFocus() && document.visibilityState === "visible"');
    }

    private function select(Browser $browser, string $selector, string $value): void
    {
        $browser->select($selector, $value)->keys($selector, WebDriverKeys::ESCAPE)->assertSelected($selector, $value);
    }

    private function apply(Browser $browser): void
    {
        $browser->waitForLivewire(fn (Browser $page) => $page->click('@financial-report-apply'));
    }

    private function nativeInput(Browser $browser, string $selector, string $value): void
    {
        $browser->driver->action()->click($browser->element($selector))->perform();
        $browser->waitUntil('document.activeElement === document.querySelector('.json_encode($selector, JSON_THROW_ON_ERROR).')');
        $modifier = str_contains(strtolower((string) $browser->driver->getCapabilities()->getCapability('platformName')), 'mac') ? WebDriverKeys::META : WebDriverKeys::CONTROL;
        $keys = [['type' => 'keyDown', 'value' => $modifier], ['type' => 'keyDown', 'value' => 'a'],
            ['type' => 'keyUp', 'value' => 'a'], ['type' => 'keyUp', 'value' => $modifier],
            ['type' => 'keyDown', 'value' => WebDriverKeys::BACKSPACE], ['type' => 'keyUp', 'value' => WebDriverKeys::BACKSPACE]];
        foreach (mb_str_split($value) as $character) {
            $keys[] = ['type' => 'keyDown', 'value' => $character];
            $keys[] = ['type' => 'keyUp', 'value' => $character];
        }
        $browser->driver->execute(DriverCommand::ACTIONS, ['actions' => [['type' => 'key', 'id' => 'b18-native-keyboard', 'actions' => $keys]]]);
        $browser->assertInputValue($selector, $value);
        $this->assertTrue($browser->script('return window.__crmInputDiagnostics().events.some(e => e.kind === "event" && e.type === "input" && e.trusted);')[0]);
    }

    /** @return array<string,mixed> */
    private function exportState(Browser $browser): array
    {
        return $browser->script(<<<'JS'
            const component = window.Livewire.find(document.querySelector('[dusk="financial-report-page"]').getAttribute('wire:id'));
            return {exportKey: component.exportKey, exportInput: component.exportInput, exportId: component.exportId};
            JS)[0];
    }

    private function viewport(Browser $browser, int $width, int $height, string $name): void
    {
        (new ChromeDevToolsDriver($browser->driver))->execute('Emulation.setDeviceMetricsOverride', ['width' => $width, 'height' => $height, 'deviceScaleFactor' => 1, 'mobile' => false]);
        $browser->waitUntil('window.innerWidth === '.$width.' && window.innerHeight === '.$height);
        $browser->driver->executeAsyncScript('const done = arguments[arguments.length - 1]; requestAnimationFrame(() => requestAnimationFrame(done));');
        $this->assertTrue($browser->script('return document.documentElement.scrollWidth <= window.innerWidth + 2;')[0]);
        $browser->screenshot($name);
    }
}
