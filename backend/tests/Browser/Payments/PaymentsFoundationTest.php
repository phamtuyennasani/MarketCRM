<?php

namespace Tests\Browser\Payments;

use App\Models\BusinessPeriod;
use App\Models\CashSession;
use App\Models\CashSource;
use App\Models\Customer;
use App\Models\CustomerSiteAccount;
use App\Models\OpeningReceivable;
use App\Models\ReceivableCutoverBatch;
use App\Models\ReceivableEntry;
use App\Models\Role;
use App\Models\ShiftCloseSnapshot;
use App\Models\Site;
use App\Models\SitePaymentSetting;
use App\Models\StockCount;
use App\Models\User;
use App\Modules\Cash\Actions\ConfirmCashSource;
use App\Modules\Inventory\Actions\ApproveStockCount;
use App\Modules\Inventory\Actions\BeginStockCount;
use App\Modules\Inventory\Actions\SaveStockCount;
use App\Modules\Inventory\Actions\SubmitStockCount;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CloseShift;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use App\Support\Clock\Clock;
use App\Support\Display\MoneyFormatter;
use Facebook\WebDriver\Chrome\ChromeDevToolsDriver;
use Facebook\WebDriver\WebDriverBy;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Support\SalesBrowserTestCase;
use Tests\Support\CashOpeningCommand;

#[Group('crm-payments')]
#[Group('crm-b13')]
class PaymentsFoundationTest extends SalesBrowserTestCase
{
    private Customer $customer;

    private ReceivableCutoverBatch $batch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('full', config('crm.schema_profile'));
        $this->customer = Customer::factory()->create(['code' => 'WEB-B13-CUSTOMER', 'name' => 'Khách đối chiếu sổ cũ']);
        $this->freezeFixture();
    }

    public function test_native_opening_review_post_reload_and_current_read_only_site_scope(): void
    {
        $reader = $this->reader();
        $privateSite = Site::factory()->create(['code' => 'WEB-B13-PRIVATE', 'name' => 'Điểm ngoài phân công người đọc']);
        $before = $this->businessCounts();
        $this->browse(function (Browser $writer, Browser $readOnly) use ($reader, $privateSite): void {
            $this->loginAt($writer, $this->actor);
            $this->openAndReview($writer, '1000000', 'WEB-NO-DAU-ONE');
            $this->assertSame(0, OpeningReceivable::count());
            $this->assertSame(0, ReceivableEntry::count());
            $writer->assertSee('Nợ đầu đã đối chiếu:')->assertSee('1.000.000 đ');
            $this->postReviewed($writer, 'opening-receivable-form');
            $writer->assertSee('WEB-NO-DAU-ONE')->assertSee('1.000.000 đ')->refresh()->waitFor('@opening-receivable-form');
            $writer->assertSee('WEB-NO-DAU-ONE')->assertMissing($this->field('opening-receivable-form', 'opening_amount'));
            $this->viewport($writer, 1440, 900, 'B13-opening-posted-1440x900');
            $account = CustomerSiteAccount::query()->sole();
            $writer->visit('/crm/customer-accounts/'.$account->id)->waitFor('@customer-account-show')->assertSee('Còn nợ: 1.000.000 đ')->assertSee('Nợ đầu');
            $this->viewport($writer, 768, 1024, 'B13-opening-ledger-768x1024');
            $this->loginAt($readOnly, $reader);
            $readOnly->visit($this->openingPath())->waitFor('@opening-receivable-form')->assertSee('WEB-NO-DAU-ONE')
                ->assertMissing($this->field('opening-receivable-form', 'opening_amount'));
            $this->viewport($readOnly, 1280, 800, 'B13-opening-reader-1280x800');
            $readOnly->visit('/crm/opening-receivables/'.$this->customer->id.'?site_id='.$privateSite->id)
                ->assertSee('403')->assertMissing('@opening-receivable-form')->assertDontSee('WEB-NO-DAU-ONE');
            $this->assertSame(1, OpeningReceivable::count());
            $this->assertSame(1, ReceivableEntry::count());
            $this->assertSame('1000000', $account->fresh()->balance);
        });
        $this->assertSame($before, $this->businessCounts());
        $this->assertSame(0, Artisan::call('crm:reconcile-receivables'));
    }

    public function test_native_explicit_zero_opening_remains_a_document_and_entry_after_reload(): void
    {
        $this->browse(function (Browser $browser): void {
            $this->loginAt($browser, $this->actor);
            $this->openAndReview($browser, '0', 'WEB-NO-DAU-ZERO');
            $browser->assertSee('0 đ');
            $this->postReviewed($browser, 'opening-receivable-form');
            $browser->refresh()->waitFor('@opening-receivable-form')->assertSee('WEB-NO-DAU-ZERO')->assertSee('0 đ');
            $this->viewport($browser, 1280, 800, 'B13-opening-zero-1280x800');
        });
        $this->assertSame('0', CustomerSiteAccount::query()->sole()->balance);
        $this->assertSame('1', CustomerSiteAccount::query()->sole()->last_sequence);
        $this->assertSame('0', ReceivableEntry::query()->sole()->signed_amount);
        $this->assertSame(1, OpeningReceivable::count());
        $this->assertSame(0, DB::table('cash_events')->count());
        $this->assertSame(0, Artisan::call('crm:reconcile-receivables'));
    }

    public function test_native_cash_receipt_pagination_funding_and_session_history_preserve_one_use(): void
    {
        $this->activateFixture();
        $session = $this->zeroCashSession();
        $giver = $this->salesActor('Người giao tiền kiểm thử B13');
        for ($index = 1; $index <= 20; $index++) {
            app(ConfirmCashSource::class)->handle($this->actor, 'web-source-seed-'.$index, ['site_id' => $this->site->id,
                'code' => 'WEB-PAGE-'.str_pad((string) $index, 2, '0', STR_PAD_LEFT), 'confirmed_amount' => '1000',
                'giver_id' => $giver->id, 'receiver_id' => $this->actor->id, 'evidence_note' => 'Nguồn thực nhận để kiểm tra phân trang.']);
        }
        $receiver = $this->salesActor('Người khác đã nhận tiền cho cùng điểm B13');
        $cross = app(ConfirmCashSource::class)->handle($receiver, 'web-source-other-receiver', ['site_id' => $this->site->id,
            'code' => 'WEB-RECEIPT-OTHER-RECEIVER', 'confirmed_amount' => '3000', 'giver_id' => $giver->id, 'receiver_id' => $receiver->id,
            'evidence_note' => 'Người nhận khác xác nhận tiền dùng cho quỹ chung cùng điểm.']);
        $this->browse(function (Browser $browser) use ($giver, $session, $cross): void {
            $this->loginAt($browser, $this->actor);
            $browser->visit('/crm/cash-sources?site_id='.$this->site->id);
            $this->ready($browser, 'cash-sources');
            $browser->type($this->field('cash-sources', 'code'), 'WEB-RECEIPT-NATIVE')->assertInputValue($this->field('cash-sources', 'code'), 'WEB-RECEIPT-NATIVE')
                ->type($this->field('cash-sources', 'confirmed_amount'), '25000')->assertInputValue($this->field('cash-sources', 'confirmed_amount'), '25.000')
                ->select($this->field('cash-sources', 'giver_id'), $giver->id)->assertSelected($this->field('cash-sources', 'giver_id'), $giver->id)
                ->keys($this->field('cash-sources', 'giver_id'), '{escape}', '{tab}')
                ->click($this->field('cash-sources', 'evidence_note'))->type($this->field('cash-sources', 'evidence_note'), 'Đã nhận đủ 25000 đ tiền mặt từ người giao.')
                ->assertInputValue($this->field('cash-sources', 'evidence_note'), 'Đã nhận đủ 25000 đ tiền mặt từ người giao.')
                ->waitForLivewire(fn (Browser $page) => $page->click('[dusk="cash-sources"] button[type="submit"]'))->waitForText('Kiểm tra trước khi ghi sổ');
            $this->assertSame(22, CashSource::count());
            $this->postReviewed($browser, 'cash-sources');
            $browser->assertSee('WEB-RECEIPT-NATIVE')->assertDontSee('WEB-PAGE-01');
            $this->viewport($browser, 1440, 900, 'B13-cash-sources-1440x900');
            $browser->waitForLivewire(function (Browser $page): void {
                $this->nativeNextPage($page);
            })->waitForText('WEB-PAGE-01')->assertDontSee('WEB-RECEIPT-NATIVE');
            $this->viewport($browser, 768, 1024, 'B13-cash-sources-page2-768x1024');
            $source = CashSource::query()->where('code', 'WEB-RECEIPT-NATIVE')->sole();
            $browser->visit('/crm/cash-sessions/'.$session->id);
            $this->ready($browser, 'cash-session-show');
            $browser->assertSee('Tiền đầu ca: 0 đ')->select($this->field('cash-session-show', 'cash_source_id'), $source->id)
                ->assertSelected($this->field('cash-session-show', 'cash_source_id'), $source->id)->keys($this->field('cash-session-show', 'cash_source_id'), '{escape}', '{tab}')
                ->waitForLivewire(fn (Browser $page) => $page->click('[dusk="cash-session-show"] button[type="submit"]'))->waitForText('Kiểm tra trước khi ghi sổ');
            $this->postReviewed($browser, 'cash-session-show');
            $browser->assertSee('25.000 đ')->assertSee('Cấp thêm tiền')->refresh()->waitFor('@cash-session-show')->assertSee('25.000 đ');
            $browser->select($this->field('cash-session-show', 'cash_source_id'), $cross['document_id'])
                ->assertSelected($this->field('cash-session-show', 'cash_source_id'), $cross['document_id'])
                ->keys($this->field('cash-session-show', 'cash_source_id'), '{escape}', '{tab}')
                ->waitForLivewire(fn (Browser $page) => $page->click('[dusk="cash-session-show"] button[type="submit"]'))->waitForText('Kiểm tra trước khi ghi sổ');
            $this->postReviewed($browser, 'cash-session-show');
            $browser->assertSee('28.000 đ')->refresh()->waitFor('@cash-session-show')->assertSee('28.000 đ');
            $this->viewport($browser, 768, 1024, 'B13-cash-session-history-768x1024');
            $this->assertSame('28000', $session->fresh()->posted_balance);
            $this->assertSame(3, DB::table('cash_events')->where('cash_session_id', $session->id)->count());
            $this->assertSame(1, DB::table('cash_source_uses')->where('cash_source_id', $source->id)->count());
            $this->assertSame(1, DB::table('cash_source_uses')->where('cash_source_id', $cross['document_id'])->count());
        });
        $this->assertSame(0, Artisan::call('crm:reconcile-cash'));
    }

    private function freezeFixture(): void
    {
        $countResult = app(BeginStockCount::class)->handle($this->actor, 'web-b13-count-begin', ['site_id' => $this->site->id, 'expected_shift_id' => $this->shiftId, 'version' => 1]);
        $count = StockCount::query()->findOrFail($countResult['document_id']);
        $lines = $count->lines()->orderBy('line_no')->get()->map(fn ($line) => ['id' => $line->id, 'actual_qty' => $line->book_qty, 'new_waste_qty' => '0'])->all();
        app(SaveStockCount::class)->handle($this->actor, $count->id, 'web-b13-count-save', ['version' => $count->version, 'lines' => $lines]);
        $count->refresh();
        app(SubmitStockCount::class)->handle($this->actor, $count->id, 'web-b13-count-submit', ['version' => $count->version]);
        $count->refresh();
        app(ApproveStockCount::class)->handle($this->actor, $count->id, 'web-b13-count-approve', ['version' => $count->version]);
        $count->refresh();
        app(CloseShift::class)->handle($this->actor, $this->shiftId, 'web-b13-count-close', ['version' => 2, 'stock_count_id' => $count->id, 'stock_count_version' => $count->version]);
        $snapshot = ShiftCloseSnapshot::query()->where('shift_id', $this->shiftId)->sole();
        $this->batch = ReceivableCutoverBatch::query()->create(['site_id' => $this->site->id, 'code' => 'WEB-B13-CUTOVER', 'state' => 'LEGACY_FROZEN',
            'version' => 1, 'final_cutoff_at' => app(Clock::class)->now(), 'legacy_shift_id' => $this->shiftId,
            'legacy_business_period_id' => $snapshot->business_period_id, 'legacy_close_snapshot_id' => $snapshot->id,
            'legacy_basis_fingerprint' => $snapshot->snapshot_fingerprint, 'source_note' => 'Fixture sổ cũ đã đối chiếu; không phải thao tác kích hoạt công khai.',
            'created_by' => $this->actor->id, 'frozen_by' => $this->actor->id, 'frozen_at' => app(Clock::class)->now()]);
        SitePaymentSetting::query()->create(['site_id' => $this->site->id, 'enabled' => false, 'cutover_batch_id' => $this->batch->id, 'version' => 1]);
    }

    private function activateFixture(): void
    {
        $old = BusinessPeriod::query()->findOrFail($this->batch->legacy_business_period_id);
        $next = $old->start_date->addDay();
        $period = app(CreateBusinessPeriod::class)->handle($this->actor, 'web-b13-next-period', ['start_date' => $next->format('Y-m-d'), 'end_date' => $next->addDay()->format('Y-m-d')]);
        app(ActivateBusinessPeriod::class)->handle($this->actor, 'web-b13-next-period-active', ['business_period_id' => $period['document_id'], 'version' => 1]);
        DB::transaction(function () use ($period): void {
            $epoch = (string) Str::uuid();
            $this->batch->fill(['state' => 'ACTIVE', 'version' => 2, 'activation_epoch_id' => $epoch, 'activated_by' => $this->actor->id,
                'activated_at' => app(Clock::class)->now(), 'effective_business_period_id' => $period['document_id']])->save();
            SitePaymentSetting::query()->where('site_id', $this->site->id)->firstOrFail()->fill(['enabled' => true,
                'activation_epoch_id' => $epoch, 'activated_by' => $this->actor->id, 'activated_at' => app(Clock::class)->now(), 'version' => 2])->save();
        });
        config(['payments.enabled' => true]);
    }

    private function zeroCashSession(): CashSession
    {
        $result = app(CashOpeningCommand::class)->handle($this->actor, 'web-b13-cash-open-zero', $this->site->id,
            $this->batch->effective_business_period_id, ['opening_amount' => '0', 'cash_source_ids' => []]);

        return CashSession::query()->findOrFail($result['cash_session_id']);
    }

    private function reader(): User
    {
        $role = Role::query()->create(['code' => 'WEB-FINANCE-READER', 'name' => 'Đọc tài chính tại một điểm', 'version' => 1]);
        $role->permissions()->attach(Role::query()->where('code', 'manager')->sole()->permissions()->whereNotIn('code', [
            'receivables.initialize', 'receivables.adjust', 'cash.sources.confirm', 'cash.sessions.open', 'cash.sessions.fund', 'payments.cutover.manage',
        ])->pluck('permissions.id')->all());
        $reader = User::factory()->create(['name' => 'Người đọc công nợ một điểm']);
        $reader->roles()->attach($role);
        $reader->sites()->attach($this->site);

        return $reader;
    }

    private function loginAt(Browser $browser, User $actor): void
    {
        $this->activateBrowser($browser);
        $browser->resize(1280, 800)->visit('/login');
        $this->ready($browser, 'login-button');
        $browser->type('username', $actor->username)->assertInputValue('username', $actor->username)->type('password', 'password')->assertInputValue('password', 'password')
            ->click('@login-button')->waitForLocation('/crm/dashboard');
        $this->ready($browser, 'site-switcher');
        $browser->select('@site-select', $this->site->id)->keys('@site-select', '{escape}', '{tab}');
        $site = json_encode($this->site->id, JSON_THROW_ON_ERROR);
        $browser->waitUntil("window.Livewire.find(document.querySelector('[dusk=\"site-switcher\"]').getAttribute('wire:id')).siteId === ".$site);
    }

    private function openingPath(): string
    {
        return '/crm/opening-receivables/'.$this->customer->id.'?site_id='.$this->site->id;
    }

    private function field(string $root, string $name): string
    {
        return '[dusk="'.$root.'"] [name="form.'.$name.'"]';
    }

    private function openAndReview(Browser $browser, string $amount, string $code): void
    {
        $browser->visit($this->openingPath());
        $this->ready($browser, 'opening-receivable-form');
        $this->activateBrowser($browser);
        $browser->type($this->field('opening-receivable-form', 'code'), $code)->assertInputValue($this->field('opening-receivable-form', 'code'), $code)
            ->type($this->field('opening-receivable-form', 'opening_amount'), $amount)->assertInputValue($this->field('opening-receivable-form', 'opening_amount'), MoneyFormatter::format($amount))
            ->type($this->field('opening-receivable-form', 'source_note'), 'Đã đối chiếu sổ cũ và tất cả khoản ngoài CRM tới mốc khóa.')
            ->assertInputValue($this->field('opening-receivable-form', 'source_note'), 'Đã đối chiếu sổ cũ và tất cả khoản ngoài CRM tới mốc khóa.')
            ->waitForLivewire(fn (Browser $page) => $page->click('[dusk="opening-receivable-form"] button[type="submit"]'))
            ->waitForText('Kiểm tra trước khi ghi sổ');
    }

    private function postReviewed(Browser $browser, string $root): void
    {
        $browser->waitForLivewire(fn (Browser $page) => $page->click('[dusk="'.$root.'"] [dusk="financial-command-confirm"]'))
            ->waitForText('Đã ghi nhận thành công.');
    }

    private function nativeNextPage(Browser $browser): void
    {
        foreach ($browser->driver->findElements(WebDriverBy::cssSelector('button[wire\\:click^="nextPage"]')) as $button) {
            if ($button->isDisplayed() && $button->isEnabled()) {
                $button->click();

                return;
            }
        }
        $this->fail('No visible next-page control.');
    }

    private function viewport(Browser $browser, int $width, int $height, string $image): void
    {
        (new ChromeDevToolsDriver($browser->driver))->execute('Emulation.setDeviceMetricsOverride', [
            'width' => $width, 'height' => $height, 'deviceScaleFactor' => 1, 'mobile' => false,
        ]);
        $browser->waitUntil('window.innerWidth === '.$width.' && window.innerHeight === '.$height);
        $browser->driver->executeAsyncScript('const done = arguments[arguments.length - 1]; requestAnimationFrame(() => requestAnimationFrame(done));');
        $this->assertTrue($browser->script('return document.documentElement.scrollWidth <= window.innerWidth + 2;')[0]);
        $browser->screenshot($image);
    }

    /** @return array<string,int> */
    private function businessCounts(): array
    {
        return collect(['sales', 'stock_events', 'stock_movements', 'cash_events'])->mapWithKeys(fn (string $table) => [$table => DB::table($table)->count()])->all();
    }
}
