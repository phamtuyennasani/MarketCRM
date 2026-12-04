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
use App\Models\User;
use App\Modules\Cash\Actions\ConfirmCashSource;
use App\Modules\Shifts\Actions\OpenShift;
use App\Support\Crm\OfficeChannel;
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

/** Public office cutover/opening debt; physical cash admission is recorded through domain fixtures. */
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

    public function test_office_prepares_freezes_reconciles_and_activates_cutover_then_reads_field_cash_opening(): void
    {
        $this->stock();
        $this->closeLegacy();
        $period = $this->nextCutoverPeriod();
        $positive = Customer::factory()->create(['code' => 'B19-OLD-POSITIVE', 'name' => 'Khách nợ sổ cũ']);
        $untouched = Customer::factory()->create(['code' => 'B19-UNCONFIRMED', 'name' => 'Khách chưa đối chiếu']);
        $giver = User::factory()->create(['name' => 'Người giao tiền B19']);
        $giver->sites()->attach($this->site);
        $this->browse(function (Browser $browser) use ($period, $positive, $untouched, $giver): void {
            $this->login($browser);
            $browser->visit('/crm/receivable-cutovers/prepare?site_id='.$this->site->id);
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
            $browser->assertSeeIn('@cutover-open-shift-link', 'Xem danh sách ca')->assertSee('Mở ca trên ứng dụng Flutter.');
            $browser->click('@cutover-open-shift-link')->waitFor('@shifts-index')->assertMissing('@shift-open');
            config(['payments.enabled' => true]);
            $source = app(ConfirmCashSource::class)->handle($this->actor, 'b19-field-funding', [
                'site_id' => $this->site->id, 'code' => 'B19-FIELD-FUNDING', 'confirmed_amount' => '250000',
                'giver_id' => $giver->id, 'receiver_id' => $this->actor->id,
                'evidence_note' => 'Tôi đã thực nhận đủ 250000 đồng tiền mặt từ người giao tại sạp.']);
            app(OpenShift::class)->handle($this->actor, 'b19-field-cash-open', [
                'site_id' => $this->site->id, 'business_period_id' => $period,
                'opening' => ['opening_amount' => '250000', 'cash_source_ids' => [$source['document_id']]]]);
            $cash = CashSession::query()->sole();
            $this->assertSame('250000', $cash->opening_amount);
            $this->assertSame(1, CashSourceUse::query()->where('cash_source_id', $source['document_id'])->count());
            $browser->visit('/crm/cash-sources?site_id='.$this->site->id)->waitFor('@cash-sources')
                ->assertSee('B19-FIELD-FUNDING')->assertSee('250.000')->assertSee('Đã dùng vào quỹ')
                ->assertMissing('input[name="form.code"]');
            $browser->visit('/crm/shifts/'.$cash->shift_id)->waitFor('@shift-cash-session')
                ->assertSeeIn('@shift-cash-session', '250.000 đ')->assertSeeIn('@shift-cash-session', 'Phiên ca 1 · phiên quỹ 1');
            $this->viewport($browser, 1440, 900, 'B19-office-field-cash-history-1440x900');
            $browser->refresh()->waitFor('@shift-cash-session')->assertSeeIn('@shift-cash-session', '250.000 đ');
            $browser->visit('/crm/shifts/'.$cash->shift_id.'/cash-count')->waitFor('@shift-cash-count')
                ->assertSee('Bắt đầu kiểm kê và nhập thực đếm trên ứng dụng Flutter.')->assertMissing('button[wire\\:click="begin"]');
            $this->assertFieldUrlForbidden($browser, '/crm/cash-sessions/'.$cash->id.'/fund-movements/create');
            $this->assertSame(1, CashSession::count());
            $this->assertSame(1, CashSourceUse::count());
        });
        $this->assertSame(0, Artisan::call('crm:reconcile-cash'));
        $this->assertSame(0, Artisan::call('crm:reconcile-receivables'));
    }

    public function test_office_reads_zero_cash_opened_in_field_without_creating_more_evidence_or_commands(): void
    {
        $period = $this->actualActivatedPeriod();
        app(OpenShift::class)->handle($this->actor, 'b19-field-zero-open', [
            'site_id' => $this->site->id, 'business_period_id' => $period,
            'opening' => ['opening_amount' => '0', 'cash_source_ids' => []]]);
        $cash = CashSession::query()->sole();
        $source = CashSource::query()->sole();
        $this->assertSame('ZERO_OPENING_COUNT', $source->source_kind);
        $this->assertSame($cash->shift_id, $source->intended_shift_id);
        $this->browse(function (Browser $browser) use ($cash): void {
            $this->login($browser);
            $digest = $this->adapterDigest();
            unset($digest['sessions']);
            $browser->visit('/crm/shifts')->waitFor('@shifts-index')->assertMissing('@shift-open')->assertMissing('@shift-form')
                ->assertSee('Mở và chốt ca tại điểm bán được thực hiện trên ứng dụng Flutter.');
            $browser->visit('/crm/shifts/'.$cash->shift_id)->waitFor('@shift-cash-session')->assertSeeIn('@shift-cash-session', '0 đ');
            $this->viewport($browser, 768, 1024, 'B19-office-zero-cash-history-768x1024');
            $browser->visit('/crm/cash-sessions/'.$cash->id)->waitFor('@cash-session-show')->assertSee('0 đ')
                ->assertMissing('select[name="form.cash_source_id"]');
            $browser->visit('/crm/shifts/'.$cash->shift_id.'/cash-count')->waitFor('@shift-cash-count')
                ->assertSee('Bắt đầu kiểm kê và nhập thực đếm trên ứng dụng Flutter.')->assertMissing('button[wire\\:click="begin"]');
            $this->assertFieldUrlForbidden($browser, '/crm/cash-sessions/'.$cash->id.'/fund-movements/create');
            $after = $this->adapterDigest();
            unset($after['sessions']);
            $this->assertSame($digest, $after);
        });
        $this->assertSame(1, CashSession::count());
        $this->assertSame(1, CashSourceUse::count());
    }

    private function assertFieldUrlForbidden(Browser $browser, string $url): void
    {
        $browser->visit($url)->waitFor('[data-error-page="403"]')->assertSee(OfficeChannel::FIELD_APP_MESSAGE);
    }

    private function login(Browser $browser): void
    {
        $browser->visit('/login');
        $this->ready($browser, 'login-button');
        $this->nativeInput($browser, 'input[name="username"]', $this->actor->username);
        $this->nativeInput($browser, 'input[name="password"]', 'password');
        $browser->click('@login-button')->waitForLocation('/crm/dashboard');
        $this->ready($browser, 'dashboard-shell');
    }

    private function postReviewed(Browser $browser): void
    {
        $browser->waitForLivewire(fn (Browser $page) => $page->click('@financial-command-confirm'))->waitForText('Đã ghi nhận thành công.');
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
