<?php

declare(strict_types=1);

namespace Tests\Browser\Payments;

use App\Models\CashSession;
use App\Models\CashSource;
use App\Models\CashSourceUse;
use App\Models\Customer;
use App\Models\CustomerSiteAccount;
use App\Models\OpeningReceivable;
use App\Models\ReceivableCutoverBatch;
use App\Models\Site;
use App\Models\User;
use Facebook\WebDriver\Chrome\ChromeDevToolsDriver;
use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\Remote\DesiredCapabilities;
use Facebook\WebDriver\Remote\DriverCommand;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use Facebook\WebDriver\WebDriverKeys;
use Illuminate\Support\Facades\Artisan;
use Laravel\Dusk\Browser;
use Laravel\Dusk\Chrome\SupportsChrome;
use Laravel\Dusk\Concerns\ProvidesBrowser;
use PHPUnit\Framework\Attributes\BeforeClass;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Payments\Cutover\CutoverApiTestCase;

/** Real public cutover and opening; keyboard/pointer inputs are trusted native WebDriver actions. */
#[Group('crm-b19')]
class CutoverAndCashOpeningTest extends CutoverApiTestCase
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

    protected function tearDown(): void
    {
        foreach (static::$browsers as $index => $browser) {
            $label = getenv('DUSK_DIAGNOSTICS_RUN') ?: 'b19-native';
            file_put_contents(base_path('storage/logs/'.$label.'-'.$this->name().'-'.$index.'-diagnostics.json'), json_encode(
                $browser->script('return window.__crmInputDiagnostics?.() ?? {url: location.href};')[0], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        }
        parent::tearDown();
    }

    public function test_actual_prepare_freeze_zero_and_positive_opening_activate_and_public_cash_open(): void
    {
        $this->stock();
        $this->closeLegacy();
        $period = $this->nextCutoverPeriod();
        $positive = Customer::factory()->create(['code' => 'B19-OLD-POSITIVE', 'name' => 'Khách nợ sổ cũ']);
        $untouched = Customer::factory()->create(['code' => 'B19-UNCONFIRMED', 'name' => 'Khách chưa đối chiếu']);
        $giver = User::factory()->create(['name' => 'Người giao tiền B19']);
        $giver->sites()->attach($this->site);
        $other = Site::factory()->create(['code' => 'B19-OTHER', 'name' => 'Điểm riêng chưa chuyển sổ']);
        $this->actor->sites()->attach($other);
        $this->saveHandoff($other, $giver);
        $this->browse(function (Browser $browser) use ($period, $positive, $untouched, $giver): void {
            $this->login($browser);
            $browser->visit('/crm/receivable-cutovers/prepare');
            $this->ready($browser, 'cutover-form');
            $this->nativeInput($browser, '[dusk="cutover-code"]', 'B19-NATIVE-CUTOVER');
            $this->nativeInput($browser, '[dusk="cutover-source-note"]', 'Đã đối chiếu biên bản chốt kho cuối với sổ ngoài CRM.');
            $browser->waitForLivewire(fn (Browser $page) => $page->click('@cutover-review'));
            $this->postReviewed($browser);
            $this->batch = ReceivableCutoverBatch::query()->sole();
            $browser->click('@cutover-result-link')->waitFor('@cutover-show')->assertSeeIn('@cutover-state', 'Đang chuẩn bị');
            $browser->click('@cutover-freeze-link')->waitFor('@cutover-form');
            $browser->waitForLivewire(fn (Browser $page) => $page->click('@cutover-review'));
            $browser->assertSeeIn('@cutover-reviewed-basis', 'không mở lại sổ kho cũ');
            $this->postReviewed($browser);
            $this->batch->refresh();
            $browser->click('@cutover-result-link')->waitFor('@cutover-show')->assertSeeIn('@cutover-state', 'Đã khóa sổ kho cũ');
            $this->viewport($browser, 1440, 900, 'B19-actual-frozen-1440x900');
            foreach ([[$this->customer, '0', 'B19-OPENING-ZERO'], [$positive, '125000', 'B19-OPENING-POSITIVE']] as [$customer, $amount, $code]) {
                $browser->visit('/crm/opening-receivables/'.$customer->id.'?site_id='.$this->site->id);
                $this->ready($browser, 'opening-receivable-form');
                $this->nativeInput($browser, '[name="form.code"]', $code);
                $this->nativeInput($browser, '[name="form.opening_amount"]', $amount, $amount === '0' ? '0' : '125.000');
                $this->nativeInput($browser, '[name="form.source_note"]', 'Đã đối chiếu toàn bộ sổ ngoài tới mốc khóa thực tế.');
                $browser->waitForLivewire(fn (Browser $page) => $page->click('[dusk="opening-receivable-form"] button[type="submit"]'));
                $this->postReviewed($browser);
                $browser->assertSee($code)->refresh()->waitFor('@opening-receivable-form')->assertSee($code);
            }
            $this->assertSame(2, OpeningReceivable::count());
            $this->assertSame('0', CustomerSiteAccount::query()->where('customer_id', $this->customer->id)->sole()->balance);
            $this->assertSame('125000', CustomerSiteAccount::query()->where('customer_id', $positive->id)->sole()->balance);
            $this->assertFalse(CustomerSiteAccount::query()->where('customer_id', $untouched->id)->exists());
            $browser->visit('/crm/receivable-cutovers/'.$this->batch->id)->waitFor('@cutover-show')->click('@cutover-activate-link')->waitFor('@cutover-form');
            $this->select($browser, '@cutover-effective-period', $period);
            $browser->waitForLivewire(fn (Browser $page) => $page->click('@cutover-review'));
            $this->postReviewed($browser);
            $browser->click('@cutover-result-link')->waitFor('@cutover-active')->assertSeeIn('@cutover-state', 'Đã kích hoạt');
            $browser->visit('/crm/cash-sources?site_id='.$this->site->id);
            $this->ready($browser, 'cash-sources');
            $this->nativeInput($browser, '[name="form.code"]', 'B19-NATIVE-FUNDING');
            $this->nativeInput($browser, '[name="form.confirmed_amount"]', '250000', '250.000');
            $this->select($browser, '[name="form.giver_id"]', $giver->id);
            $this->nativeInput($browser, '[name="form.evidence_note"]', 'Tôi đã thực nhận đủ 250000 đồng tiền mặt từ người giao.');
            $browser->waitForLivewire(fn (Browser $page) => $page->click('[dusk="cash-sources"] button[type="submit"]'));
            $this->postReviewed($browser);
            $source = CashSource::query()->where('code', 'B19-NATIVE-FUNDING')->sole();
            $browser->visit('/crm/shifts');
            $this->ready($browser, 'shifts-index');
            $browser->waitForLivewire(fn (Browser $page) => $page->click('@shift-open'));
            $browser->assertSeeIn('@shift-opening-mode', 'Kho và tiền')->assertSee('B19-NATIVE-FUNDING');
            $this->nativeInput($browser, '[dusk="shift-opening-amount"]', '250000');
            $browser->check('@shift-source-'.$source->id);
            $browser->waitForLivewire(fn (Browser $page) => $page->click('@shift-save'));
            $browser->assertSeeIn('@shift-opening-reviewed-amount', '250.000 đ')->assertSee('B19-NATIVE-FUNDING');
            $this->viewport($browser, 768, 1024, 'B19-public-cash-review-768x1024');
            $this->postReviewed($browser);
            $cash = CashSession::query()->sole();
            $this->assertSame('250000', $cash->opening_amount);
            $this->assertSame(1, CashSourceUse::query()->where('cash_source_id', $source->id)->count());
            $browser->visit('/crm/shifts/'.$cash->shift_id)->waitFor('@shift-cash-session')
                ->assertSeeIn('@shift-cash-session', '250.000 đ')->assertSeeIn('@shift-cash-session', 'Phiên ca 1 · phiên quỹ 1');
            $this->viewport($browser, 1440, 900, 'B19-public-cash-opened-1440x900');
            $browser->refresh()->waitFor('@shift-cash-session')->assertSeeIn('@shift-cash-session', '250.000 đ');
        });
        $this->assertSame(0, Artisan::call('crm:reconcile-cash'));
        $this->assertSame(0, Artisan::call('crm:reconcile-receivables'));
    }

    public function test_public_zero_cash_open_lost_response_keeps_exact_key_and_payload_for_read_only_lookup(): void
    {
        $this->actualActivatedPeriod();
        $this->browse(function (Browser $browser): void {
            $this->login($browser);
            $browser->visit('/crm/shifts');
            $this->ready($browser, 'shifts-index');
            $browser->waitForLivewire(fn (Browser $page) => $page->click('@shift-open'));
            $this->nativeInput($browser, '[dusk="shift-opening-amount"]', '0');
            $browser->waitForLivewire(fn (Browser $page) => $page->click('@shift-save'));
            $browser->assertSee('Xác nhận đã kiểm đếm tiền đầu ca bằng 0.');
            $before = $this->commandState($browser);
            $browser->script(<<<'JS'
                const original = window.fetch.bind(window);
                window.__b19Lost = null;
                window.fetch = async (input, options) => {
                    let request;
                    try { request = JSON.parse(options?.body ?? '{}'); } catch {}
                    if (!request?.components?.some(c => c.calls?.some(call => call.method === 'post'))) return original(input, options);
                    window.fetch = original;
                    const response = await original(input, options);
                    const body = await response.clone().text();
                    window.__b19Lost = {status: response.status, received: body.length > 0};
                    throw new TypeError('Injected loss after public cash opening committed.');
                };
                JS);
            $browser->click('@financial-command-confirm')->waitUntil('window.__b19Lost?.status === 200 && window.__b19Lost.received');
            $this->assertSame($before, $this->commandState($browser));
            $this->assertSame(1, CashSession::count());
            $this->assertSame(1, CashSourceUse::count());
            $source = CashSource::query()->sole();
            $this->assertSame('ZERO_OPENING_COUNT', $source->source_kind);
            $cash = CashSession::query()->sole();
            $this->assertSame($cash->shift_id, $source->intended_shift_id);
            $digest = $this->adapterDigest();
            unset($digest['sessions']);
            $this->viewport($browser, 768, 1024, 'B19-zero-open-response-lost-768x1024');
            $browser->waitForLivewire(fn (Browser $page) => $page->click('@financial-command-lookup'))->assertSee('Đã mở ca.');
            $state = $this->commandState($browser);
            $this->assertSame($before['requestKey'], $state['requestKey']);
            $this->assertSame([], $state['confirmedInput']);
            $after = $this->adapterDigest();
            unset($after['sessions']);
            $this->assertSame($digest, $after);
            $browser->visit('/crm/shifts/'.$cash->shift_id)->waitFor('@shift-cash-session')->assertSeeIn('@shift-cash-session', '0 đ');
        });
    }

    private function login(Browser $browser): void
    {
        $browser->visit('/login');
        $this->ready($browser, 'login-button');
        $this->nativeInput($browser, 'input[name="username"]', $this->actor->username);
        $this->nativeInput($browser, 'input[name="password"]', 'password');
        $browser->click('@login-button')->waitForLocation('/crm/dashboard')->waitFor('@site-switcher');
        $this->select($browser, '@site-select', $this->site->id);
        $browser->waitUntil('window.Livewire.find(document.querySelector(\'[dusk="site-switcher"]\').getAttribute("wire:id")).siteId === '.json_encode($this->site->id, JSON_THROW_ON_ERROR));
        $this->ready($browser, 'site-switcher');
        $browser->waitUntil('typeof document.querySelector(\'[dusk="site-confirm"]\').__livewire_confirm === "function"');
        $browser->waitForLivewire(fn (Browser $page) => $page->click('@site-confirm')->waitForDialog()->acceptDialog());
        $this->ready($browser, 'dashboard-shell');
    }

    private function postReviewed(Browser $browser): void
    {
        $browser->waitForLivewire(fn (Browser $page) => $page->click('@financial-command-confirm'))->waitForText('Đã ghi nhận thành công.');
    }

    /** @return array<string,mixed> */
    private function commandState(Browser $browser): array
    {
        return $browser->script(<<<'JS'
            const component = window.Livewire.find(document.querySelector('[dusk="shifts-index"]').getAttribute('wire:id'));
            return {requestKey: component.requestKey, confirmedInput: component.confirmedInput};
            JS)[0];
    }

    private function saveHandoff(Site $other, User $giver): void
    {
        $directory = base_path('../.runtime/b19-native-handoff');
        if (! is_dir($directory)) {
            mkdir($directory, 0700, true);
        }
        $file = $directory.'/fixture.json';
        file_put_contents($file, json_encode(['base_url' => config('app.url'), 'profile' => config('crm.schema_profile'), 'payments_enabled_http' => true,
            'site_ids' => [$this->site->id, $other->id], 'users' => [['role' => 'manager', 'id' => $this->actor->id, 'email' => $this->actor->email, 'password' => 'password'],
                ['role' => 'physical_giver', 'id' => $giver->id, 'email' => $giver->email, 'password' => 'password']],
            'entrypoint' => self::class.'::test_actual_prepare_freeze_zero_and_positive_opening_activate_and_public_cash_open',
            'ephemeral' => true], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        chmod($file, 0600);
    }

    private function ready(Browser $browser, string $dusk): void
    {
        $browser->waitFor('@'.$dusk)->waitForLivewireToLoad();
        $selector = json_encode('[dusk="'.$dusk.'"]', JSON_THROW_ON_ERROR);
        $browser->waitUntil('Array.from(document.querySelector('.$selector.').querySelectorAll("input,select,textarea")).filter(input => input.getAttributeNames().some(name => name.startsWith("wire:model"))).every(input => !!input._x_model)');
        $browser->driver->executeAsyncScript('const done = arguments[arguments.length - 1]; requestAnimationFrame(() => requestAnimationFrame(done));');
        $browser->driver->switchTo()->window($browser->driver->getWindowHandle());
        (new ChromeDevToolsDriver($browser->driver))->execute('Page.bringToFront');
        $browser->waitUntil('document.hasFocus() && document.visibilityState === "visible"');
    }

    private function select(Browser $browser, string $selector, string $value): void
    {
        $browser->select($selector, $value)->assertSelected($selector, $value);
        // WebDriver's option selection leaves the native SELECT focused. Close
        // its menu and move focus through genuine W3C keys before the next field.
        $keys = [];
        foreach ([WebDriverKeys::ESCAPE, WebDriverKeys::TAB] as $key) {
            $keys[] = ['type' => 'keyDown', 'value' => $key];
            $keys[] = ['type' => 'keyUp', 'value' => $key];
            $keys[] = ['type' => 'pause', 'duration' => 100];
        }
        $browser->driver->execute(DriverCommand::ACTIONS, ['actions' => [['type' => 'key', 'id' => 'b19-native-select-exit', 'actions' => $keys]]]);
        $browser->waitUntil('document.activeElement?.tagName !== "SELECT"');
    }

    private function nativeInput(Browser $browser, string $selector, string $value, ?string $display = null): void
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
        $browser->driver->execute(DriverCommand::ACTIONS, ['actions' => [['type' => 'key', 'id' => 'b19-native-keyboard', 'actions' => $keys]]]);
        $browser->assertInputValue($selector, $display ?? $value);
        $this->assertTrue($browser->script('return window.__crmInputDiagnostics().events.some(e => e.kind === "event" && e.type === "input" && e.trusted);')[0]);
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
