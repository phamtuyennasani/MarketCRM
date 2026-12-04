<?php

declare(strict_types=1);

namespace Tests\Browser\Design;

use App\Models\StockBalance;
use App\Support\Crm\Presentation;
use Facebook\WebDriver\Chrome\ChromeDevToolsDriver;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Process\Process;
use Tests\Browser\Support\SalesBrowserTestCase;

/** Remaining baseline states, using real read responses in the legacy presentation. */
#[Group('crm-ui')]
class OfficeBaselineStatesTest extends SalesBrowserTestCase
{
    /** @var array<string, array<string, mixed>> */
    private array $captures = [];

    public function test_legacy_stock_empty_error_and_dashboard_deferred_states_are_native(): void
    {
        $this->assertFalse(Presentation::enabled('stock'), 'This evidence must use the legacy stock template.');
        $this->assertSame(0, StockBalance::query()->where('condition', 'HOLD')->count());
        $this->assertSame(2, StockBalance::query()->where('condition', 'SELLABLE')->count());
        $directory = $this->artifactDirectory();

        $this->browse(function (Browser $browser) use ($directory): void {
            $browser->resize(1440, 900)->visit('/login')->waitFor('@login-button')->waitForLivewireToLoad();
            $this->nativeReplaceText($browser, 'input[name="username"]', $this->actor->username);
            $this->nativeReplaceText($browser, 'input[name="password"]', 'password');
            $this->nativeClick($browser, '@login-button');
            $browser->waitForLocation('/crm/dashboard')->waitFor('@report-page', 15);
            $browser->script('window.Flux.appearance = "light";');

            $browser->visit('/crm/stock');
            $this->ready($browser, 'stock-index');
            $browser->assertSelected('@stock-tab', 'balances')->assertSee('WEB-FIFO-A')->assertSee('WEB-FIFO-B');
            $this->capture($browser, $directory, 'stock-full-1440x900', 'full', 'Two SELLABLE fixture lots, 8 kg and 30 kg, returned by the legacy balances read.');

            $browser->visit('/crm/stock?condition=HOLD');
            $this->ready($browser, 'stock-index');
            $browser->assertSelected('@stock-condition', 'HOLD')->assertSee('Chưa có dữ liệu kho phù hợp.')
                ->assertDontSee('WEB-FIFO-A')->assertDontSee('WEB-FIFO-B');
            $this->capture($browser, $directory, 'stock-empty-1440x900', 'empty', 'Real HOLD filter; the private fixture contains no HOLD balances.');

            $browser->visit('/crm/stock?as_of=2099-01-01T00%3A00');
            $this->ready($browser, 'stock-index');
            $browser->assertSee('Mốc tra cứu không được ở tương lai.')->assertDontSee('WEB-FIFO-A');
            $this->capture($browser, $directory, 'stock-filter-error-1440x900', 'error', 'Real future as_of validation error; no response or DOM replacement.');

            $cdp = new ChromeDevToolsDriver($browser->driver);
            $cdp->execute('Network.enable');
            $cdp->execute('Network.emulateNetworkConditions', [
                'offline' => false, 'latency' => 1200, 'downloadThroughput' => -1, 'uploadThroughput' => -1,
            ]);
            try {
                $browser->waitForNavigate(function (Browser $page): void {
                    $this->nativeClick($page, '[data-crm-navigation] a[href="'.route('dashboard').'"]');
                })->waitForLocation('/crm/dashboard')->waitFor('@dashboard-shell')->waitFor('@dashboard-report-loading')
                    ->assertVisible('@dashboard-report-loading')->assertMissing('@report-page')
                    ->assertSee('Đang tải số liệu báo cáo…');
                $this->capture($browser, $directory, 'dashboard-loading-1440x900', 'loading', 'Native sidebar navigation; Chromium CDP adds 1200 ms latency to the actual deferred report request.');
                $browser->waitFor('@report-page', 15)->waitUntilMissing('@dashboard-report-loading')
                    ->assertSeeIn('@report-page', 'Tổng quan kinh doanh');
                $this->capture($browser, $directory, 'dashboard-full-1440x900', 'full', 'Same real deferred report completed; no loading placeholder remains.');
            } finally {
                $cdp->execute('Network.emulateNetworkConditions', [
                    'offline' => false, 'latency' => 0, 'downloadThroughput' => -1, 'uploadThroughput' => -1,
                ]);
            }
        });

        $root = dirname(__DIR__, 4);
        $head = new Process(['git', 'rev-parse', 'HEAD'], $root);
        $head->mustRun();
        $status = new Process(['git', 'status', '--short'], $root);
        $status->mustRun();
        $sources = [];
        foreach ([
            'backend/tests/Browser/Design/OfficeBaselineStatesTest.php',
            'backend/tests/Browser/Support/SalesBrowserTestCase.php',
            'backend/resources/views/livewire/inventory/stock/index.blade.php',
            'backend/app/Livewire/Inventory/Stock/Index.php',
            'backend/app/Modules/Inventory/Queries/InventoryQuery.php',
            'backend/resources/views/dashboard.blade.php',
            'backend/resources/views/livewire/reports/dashboard-loading.blade.php',
            'backend/app/Livewire/Reports/ReportPage.php',
            'backend/resources/views/layouts/app.blade.php',
            'backend/resources/views/partials/head.blade.php',
            'backend/resources/js/app.js',
            'backend/resources/js/navigation-feedback.js',
            'backend/resources/js/presentation-boundary.js',
            'backend/config/crm_ui.php',
            'backend/app/Support/Crm/Presentation.php',
        ] as $path) {
            $this->assertFileExists($root.'/'.$path);
            $sources[$path] = hash_file('sha256', $root.'/'.$path);
        }
        $metadata = [
            'schema_version' => 1,
            'captured_at_utc' => gmdate(DATE_ATOM),
            'test' => self::class.'::'.$this->name(),
            'role' => 'manager',
            'fixture' => 'SalesBrowserTestCase real domain opening stock and shift; one authorized site, two SELLABLE lots, 38 kg; no browser field commands.',
            'source_provenance' => [
                'head' => trim($head->getOutput()),
                'working_tree_status' => trim($status->getOutput()),
                'runtime_basis' => 'Current working tree with original legacy templates selected; not an immutable exact runtime capture of 494efc9.',
                'stock_office_enabled' => false,
                'source_sha256' => $sources,
            ],
            'scope_limits' => 'Manager, light, desktop only. Does not claim all routes, roles, states, themes or viewport combinations verified.',
            'captures' => $this->captures,
        ];
        file_put_contents($directory.'/native-read-states.json', json_encode($metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
    }

    private function artifactDirectory(): string
    {
        $directory = dirname(__DIR__, 4).'/docs/evidence/assets/crm-ui-rw-baseline-states-20261204';
        if (! is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        return $directory;
    }

    private function capture(Browser $browser, string $directory, string $name, string $state, string $trigger): void
    {
        $browser->driver->executeAsyncScript('const done=arguments[arguments.length-1];document.fonts.ready.then(()=>requestAnimationFrame(()=>requestAnimationFrame(done)));');
        $metrics = $browser->driver->executeScript(<<<'JS'
            return {
                url: location.href, width: innerWidth, height: innerHeight,
                scrollWidth: document.documentElement.scrollWidth,
                theme: document.documentElement.classList.contains('dark') ? 'dark' : 'light',
                presentation: document.querySelector('meta[name="crm-presentation"]')?.content,
                legacyBody: document.body.classList.contains('crm-app'),
                heading: document.querySelector('h1')?.textContent.trim(),
                tableRows: document.querySelectorAll('tbody tr').length,
                stockCondition: document.querySelector('[dusk="stock-condition"]')?.value ?? null,
                loadingVisible: !!document.querySelector('[dusk="dashboard-report-loading"]'),
                reportVisible: !!document.querySelector('[dusk="report-page"]'),
            };
            JS);
        $this->assertSame('legacy', $metrics['presentation']);
        $this->assertTrue($metrics['legacyBody']);
        $this->assertSame('light', $metrics['theme']);
        $this->assertLessThanOrEqual($metrics['width'], $metrics['scrollWidth'], 'The captured body must not overflow horizontally.');
        $path = $directory.'/'.$name.'.png';
        $browser->driver->takeScreenshot($path);
        $this->captures[$name] = [
            'file' => basename($path), 'sha256' => hash_file('sha256', $path),
            'state' => $state, 'trigger' => $trigger, 'observed' => $metrics,
        ];
    }
}
