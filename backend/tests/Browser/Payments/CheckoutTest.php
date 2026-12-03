<?php

namespace Tests\Browser\Payments;

use App\Models\BusinessPeriod;
use App\Models\CashSession;
use App\Models\Customer;
use App\Models\CustomerSiteAccount;
use App\Models\PaymentReceipt;
use App\Models\ReceivableCutoverBatch;
use App\Models\Sale;
use App\Models\SaleSettlementSnapshot;
use App\Models\ShiftCloseSnapshot;
use App\Models\SitePaymentSetting;
use App\Models\StockCount;
use App\Modules\Inventory\Actions\ApproveStockCount;
use App\Modules\Inventory\Actions\BeginStockCount;
use App\Modules\Inventory\Actions\SaveStockCount;
use App\Modules\Inventory\Actions\SubmitStockCount;
use App\Modules\Payments\Actions\CollectDebt;
use App\Modules\Payments\Actions\PreviewDebtCollection;
use App\Modules\Receivables\Actions\PostOpeningReceivable;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CloseShift;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use App\Support\Clock\Clock;
use App\Support\Display\MoneyFormatter;
use Facebook\WebDriver\Chrome\ChromeDevToolsDriver;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Support\SalesBrowserTestCase;
use Tests\Support\CashOpeningCommand;

#[Group('crm-payments')]
#[Group('crm-b14')]
class CheckoutTest extends SalesBrowserTestCase
{
    private Customer $customer;

    private ReceivableCutoverBatch $batch;

    private CashSession $cash;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('full', config('crm.schema_profile'));
        $this->assertTrue(config('payments.enabled'));
        $this->customer = Customer::factory()->create(['code' => 'WEB-B14-CUSTOMER', 'name' => 'Khách thanh toán tại điểm']);
        $this->prepareCashCheckout();
    }

    public function test_native_partial_checkout_then_collection_response_loss_preserves_snapshot_and_writes_once(): void
    {
        $this->browse(function (Browser $browser): void {
            $this->loginAt($browser);
            $this->reviewCheckout($browser, '250000');
            $browser->assertSeeIn('@sale-settlement-preview', '250.000 đ')->assertSeeIn('@sale-settlement-preview', '150.000 đ')
                ->assertSeeIn('@sale-settlement-preview', '1.150.000 đ');
            $this->viewport($browser, 1440, 900, 'B14-checkout-partial-review-1440x900');
            $browser->click('@sale-confirm')->waitFor('@sale-show')->assertSeeIn('@sale-checkout-payment', 'Đã trả một phần lúc mua')
                ->assertSeeIn('@sale-checkout-payment', '250.000 đ')->assertSeeIn('@sale-checkout-payment', '150.000 đ');
            $sale = Sale::query()->sole();
            $snapshot = SaleSettlementSnapshot::query()->sole();
            $original = $snapshot->getAttributes();
            $stock = $this->tableHashes(['sales', 'sale_groups', 'sale_items', 'stock_events', 'stock_movements', 'stock_balances', 'lots', 'lot_cost_versions']);
            $this->assertSame('1150000', CustomerSiteAccount::query()->sole()->balance);
            $this->assertRemaining('0.000', '28.000');
            $this->assertSame(1, PaymentReceipt::count());
            $this->reviewCollection($browser, '1200000', 'WEB-B14-COLLECT-ALL');
            $browser->assertSeeIn('@debt-collection-preview', '1.150.000 đ')->assertSeeIn('@debt-collection-preview', '50.000 đ')
                ->assertSeeIn('@debt-collection-preview', '0 đ');
            $before = $this->collectionState($browser);
            // Lose only a received HTTP body after the server has committed.
            // Native input and the signed component state are never synthesized.
            $browser->script(<<<'JS'
                const originalFetch = window.fetch.bind(window);
                window.__crmLostCollectionResponse = null;
                window.fetch = async (input, options) => {
                    let request;
                    try { request = JSON.parse(options?.body ?? '{}'); } catch {}
                    if (!request?.components?.some(component => component.calls?.some(call => call.method === 'post'))) return originalFetch(input, options);
                    window.fetch = originalFetch;
                    const response = await originalFetch(input, options);
                    const body = await response.clone().text();
                    window.__crmLostCollectionResponse = {status: response.status, bodyReceived: body.length > 0};
                    throw new TypeError('Injected response loss after real collection commit.');
                };
                JS);
            $browser->click('@financial-command-confirm')
                ->waitUntil('window.__crmLostCollectionResponse?.status === 200 && window.__crmLostCollectionResponse.bodyReceived')
                ->waitFor('@financial-command-lookup')->assertVisible('@financial-command-retry')
                ->waitUntil("document.querySelector('[dusk=\"financial-command-content\"]').inert");
            $this->assertSame($before, $this->collectionState($browser));
            $this->assertSame(2, PaymentReceipt::count());
            $this->assertSame('0', CustomerSiteAccount::query()->sole()->balance);
            $committed = $this->tableHashes(['payment_receipts', 'receipt_components', 'sale_settlement_snapshots', 'cash_events', 'cash_sessions', 'customer_site_accounts', 'receivable_entries', 'request_results']);
            $this->viewport($browser, 1280, 800, 'B14-collection-lost-response-1280x800');
            $browser->waitForLivewire(fn (Browser $page) => $page->click('@financial-command-lookup'))
                ->waitForText('Đã ghi nhận thành công.')->assertInputValue('@debt-amount-tendered', '');
            $this->assertSame($before['requestKey'], $this->collectionState($browser)['requestKey']);
            $this->assertSame($committed, $this->tableHashes(array_keys($committed)));
            $receipt = PaymentReceipt::query()->where('kind', 'DEBT_COLLECTION')->sole();
            $browser->visit('/crm/payment-receipts/'.$receipt->id)->waitFor('@payment-receipt-show')
                ->assertSee('Thu nợ riêng')->assertSee('1.150.000 đ')->assertSee('50.000 đ');
            $this->viewport($browser, 768, 1024, 'B14-collection-receipt-768x1024');
            $browser->visit('/crm/sales/'.$sale->id)->waitFor('@sale-show')->assertSeeIn('@sale-checkout-payment', 'Đã trả một phần lúc mua')
                ->assertSeeIn('@sale-checkout-payment', '250.000 đ')->assertSeeIn('@sale-checkout-payment', '150.000 đ');
            $this->viewport($browser, 768, 1024, 'B14-sale-snapshot-after-collection-768x1024');
            $this->assertSame($original, $snapshot->fresh()->getAttributes());
            $this->assertSame($stock, $this->tableHashes(array_keys($stock)));
            $this->assertSame('1400000', $this->cash->fresh()->posted_balance);
            $this->assertSame(1, DB::table('request_results')->where('operation', 'payments.debt-collections.post')->where('request_key', $before['requestKey'])->count());
        });
        $this->assertReconciled();
    }

    public function test_native_stale_collection_keeps_input_and_requires_a_new_review(): void
    {
        $this->browse(function (Browser $browser): void {
            $this->loginAt($browser);
            $this->reviewCollection($browser, '500000', 'WEB-B14-STALE');
            $before = $this->collectionState($browser);
            $this->collectOutsideBrowser('100000');
            $browser->waitForLivewire(fn (Browser $page) => $page->click('@financial-command-confirm'))
                ->waitForText('Tài khoản, ca hoặc phiên quỹ đã thay đổi.')
                ->assertInputValue('@debt-amount-tendered', '500.000')->assertInputValue('@debt-code', 'WEB-B14-STALE')
                ->assertMissing('@financial-command-confirm');
            $this->assertSame(1, PaymentReceipt::count());
            $this->assertSame('900000', CustomerSiteAccount::query()->sole()->balance);
            $this->assertSame([], $this->collectionState($browser)['confirmedInput']);
            $browser->waitForLivewire(fn (Browser $page) => $page->click('@debt-review'))->waitFor('@debt-collection-preview')
                ->assertSeeIn('@debt-collection-preview', '900.000 đ')->assertSeeIn('@debt-collection-preview', '400.000 đ');
            $this->assertNotSame($before['requestKey'], $this->collectionState($browser)['requestKey']);
            $this->viewport($browser, 1440, 900, 'B14-collection-stale-new-review-1440x900');
            $browser->waitForLivewire(fn (Browser $page) => $page->click('@financial-command-confirm'))->waitForText('Đã ghi nhận thành công.');
            $this->assertSame(2, PaymentReceipt::count());
            $this->assertSame('400000', CustomerSiteAccount::query()->sole()->balance);
            $this->assertSame(0, Sale::count());
        });
        $this->assertReconciled();
    }

    public function test_native_zero_checkout_creates_credit_without_zero_receipt_and_zero_collection_cannot_post(): void
    {
        $this->browse(function (Browser $browser): void {
            $this->loginAt($browser);
            $this->reviewCheckout($browser, '0');
            $browser->assertSeeIn('@sale-settlement-preview', '400.000 đ')->click('@sale-confirm')->waitFor('@sale-show')
                ->assertSeeIn('@sale-checkout-payment', 'Chưa trả tiền lúc mua')->assertSeeIn('@sale-checkout-payment', 'không có phiếu thu');
            $this->assertSame(0, PaymentReceipt::count());
            $this->assertSame(1, DB::table('cash_events')->count());
            $this->assertSame('0', $this->cash->fresh()->posted_balance);
            $this->assertSame('1400000', CustomerSiteAccount::query()->sole()->balance);
            $this->assertRemaining('0.000', '28.000');
            $this->reviewCollection($browser, '0', 'WEB-B14-NO-COLLECTION', false);
            $browser->assertSee('Không có khoản cần thu')->assertMissing('@financial-command-confirm');
            $state = $this->collectionState($browser);
            $this->assertSame('', $state['requestKey']);
            $this->assertSame([], $state['confirmedInput']);
            $this->assertSame(0, PaymentReceipt::count());
            $this->viewport($browser, 768, 1024, 'B14-zero-collection-no-confirm-768x1024');
        });
        $this->assertReconciled();
    }

    public function test_native_retail_requires_full_payment_and_never_changes_wholesale_account(): void
    {
        $this->browse(function (Browser $browser): void {
            $this->loginAt($browser);
            $this->reviewCheckout($browser, '100000', false, false);
            $browser->assertSee('Khách lẻ cần thanh toán đủ tiền đơn hàng.')->assertMissing('@sale-confirm');
            $this->assertSame(0, Sale::count());
            $browser->type('@sale-amount-tendered', '400000')->assertInputValue('@sale-amount-tendered', '400.000')
                ->waitForLivewire(fn (Browser $page) => $page->click('@sale-preview'))->waitFor('@sale-confirm')
                ->assertSeeIn('@sale-settlement-preview', '400.000 đ')->click('@sale-confirm')->waitFor('@sale-show')
                ->assertSeeIn('@sale-checkout-payment', 'Đã trả đủ phần đơn lúc mua');
            $this->assertSame('1000000', CustomerSiteAccount::query()->sole()->balance);
            $this->assertSame('400000', $this->cash->fresh()->posted_balance);
            $this->assertNull(PaymentReceipt::query()->sole()->customer_id);
            $this->assertSame('400000', SaleSettlementSnapshot::query()->sole()->paid_at_checkout);
            $this->assertSame('0', SaleSettlementSnapshot::query()->sole()->debt_added_at_checkout);
            $this->viewport($browser, 1440, 900, 'B14-retail-paid-1440x900');
        });
        $this->assertReconciled();
    }

    private function loginAt(Browser $browser): void
    {
        $this->activateBrowser($browser);
        $browser->resize(1280, 900)->visit('/login');
        $this->ready($browser, 'login-button');
        $browser->type('username', $this->actor->username)->assertInputValue('username', $this->actor->username)
            ->type('password', 'password')->assertInputValue('password', 'password')->click('@login-button')->waitForLocation('/crm/dashboard');
        $this->ready($browser, 'site-switcher');
        // SiteSwitcher::mount selects the actor's single assigned site. This
        // fixture does not need to request a redundant change to that same site.
        $browser->assertSelected('@site-select', $this->site->id);
        $site = json_encode($this->site->id, JSON_THROW_ON_ERROR);
        $browser->waitUntil("window.Livewire.find(document.querySelector('[dusk=\"site-switcher\"]').getAttribute('wire:id')).siteId === ".$site);
    }

    private function reviewCheckout(Browser $browser, string $amount, bool $wholesale = true, bool $valid = true): void
    {
        $browser->visit('/crm/sales/create');
        $this->ready($browser, 'sales-create');
        if ($wholesale) {
            $browser->waitForLivewire(fn (Browser $page) => $page->select('@sale-customer', $this->customer->id))
                ->assertSelected('@sale-customer', $this->customer->id)->keys('@sale-customer', '{escape}', '{tab}')
                ->assertSelected('@sale-kind', 'WHOLESALE');
        }
        $browser->type('@sale-amount-tendered', $amount)->assertInputValue('@sale-amount-tendered', MoneyFormatter::format($amount))
            ->select('@sale-product-0', $this->product->id)->assertSelected('@sale-product-0', $this->product->id)
            ->keys('@sale-product-0', '{escape}', '{tab}')->type('@sale-qty-0', '10')->assertInputValue('@sale-qty-0', '10')
            ->type('@sale-price-0', '40000')->assertInputValue('@sale-price-0', '40.000')
            ->waitForLivewire(fn (Browser $page) => $page->click('@sale-preview'));
        if ($valid) {
            $browser->waitFor('@sale-confirm')->assertSee('WEB-FIFO-A')->assertSee('WEB-FIFO-B');
        }
    }

    private function reviewCollection(Browser $browser, string $amount, string $code, bool $canPost = true): void
    {
        $browser->visit('/crm/debt-collections/create?site_id='.$this->site->id);
        $this->ready($browser, 'debt-collection-form');
        $browser->waitForLivewire(fn (Browser $page) => $page->select('@debt-customer', $this->customer->id))
            ->assertSelected('@debt-customer', $this->customer->id)->keys('@debt-customer', '{escape}', '{tab}')
            ->type('@debt-amount-tendered', $amount)->assertInputValue('@debt-amount-tendered', MoneyFormatter::format($amount))
            ->type('@debt-code', $code)->assertInputValue('@debt-code', $code)
            ->waitForLivewire(fn (Browser $page) => $page->click('@debt-review'));
        if ($canPost) {
            $browser->waitFor('@financial-command-confirm')->assertSeeIn('@debt-collection-customer-review', $this->customer->name);
        }
    }

    /** @return array<string,mixed> */
    private function collectionState(Browser $browser): array
    {
        return $browser->script(<<<'JS'
            const root = document.querySelector('[dusk="debt-collection-form"]');
            const component = window.Livewire.find(root.getAttribute('wire:id'));
            return {requestKey: component.requestKey, confirmedInput: component.confirmedInput, form: component.form, preview: component.preview, pending: component.pending};
            JS)[0];
    }

    private function collectOutsideBrowser(string $amount): void
    {
        $input = ['site_id' => $this->site->id, 'expected_shift_id' => $this->shiftId, 'customer_id' => $this->customer->id, 'amount_tendered' => $amount];
        $preview = app(PreviewDebtCollection::class)->handle($this->actor, $input);
        app(CollectDebt::class)->handle($this->actor, 'web-b14-concurrent-collection', [...$input, 'preview_token' => $preview['preview_token']]);
    }

    private function prepareCashCheckout(): void
    {
        $result = app(BeginStockCount::class)->handle($this->actor, 'web-b14-count-begin', ['site_id' => $this->site->id, 'expected_shift_id' => $this->shiftId, 'version' => 1]);
        $count = StockCount::query()->whereKey($result['document_id'])->firstOrFail();
        $lines = $count->lines()->orderBy('line_no')->get()->map(fn ($line) => ['id' => $line->id, 'actual_qty' => $line->book_qty, 'new_waste_qty' => '0'])->all();
        app(SaveStockCount::class)->handle($this->actor, $count->id, 'web-b14-count-save', ['version' => $count->version, 'lines' => $lines]);
        $count->refresh();
        app(SubmitStockCount::class)->handle($this->actor, $count->id, 'web-b14-count-submit', ['version' => $count->version]);
        $count->refresh();
        app(ApproveStockCount::class)->handle($this->actor, $count->id, 'web-b14-count-approve', ['version' => $count->version]);
        $count->refresh();
        app(CloseShift::class)->handle($this->actor, $this->shiftId, 'web-b14-count-close', ['version' => 2, 'stock_count_id' => $count->id, 'stock_count_version' => $count->version]);
        $snapshot = ShiftCloseSnapshot::query()->where('shift_id', $this->shiftId)->sole();
        $this->batch = ReceivableCutoverBatch::query()->create(['site_id' => $this->site->id, 'code' => 'WEB-B14-CUTOVER', 'state' => 'LEGACY_FROZEN',
            'version' => 1, 'final_cutoff_at' => app(Clock::class)->now(), 'legacy_shift_id' => $this->shiftId,
            'legacy_business_period_id' => $snapshot->business_period_id, 'legacy_close_snapshot_id' => $snapshot->id,
            'legacy_basis_fingerprint' => $snapshot->snapshot_fingerprint, 'source_note' => 'Fixture sổ cũ đã đối chiếu; không phải thao tác kích hoạt công khai.',
            'created_by' => $this->actor->id, 'frozen_by' => $this->actor->id, 'frozen_at' => app(Clock::class)->now()]);
        SitePaymentSetting::query()->create(['site_id' => $this->site->id, 'enabled' => false, 'cutover_batch_id' => $this->batch->id, 'version' => 1]);
        app(PostOpeningReceivable::class)->handle($this->actor, 'web-b14-opening-debt', ['customer_id' => $this->customer->id, 'site_id' => $this->site->id, 'version' => 0,
            'cutover_batch_id' => $this->batch->id, 'batch_version' => 1, 'cutoff_at' => $this->batch->final_cutoff_at->format('Y-m-d\TH:i:s.u\Z'),
            'legacy_basis_fingerprint' => $this->batch->legacy_basis_fingerprint, 'opening_amount' => '1000000', 'code' => 'WEB-B14-OPENING', 'source_note' => 'Đã đối chiếu nợ sổ cũ tại mốc khóa.']);
        $old = BusinessPeriod::query()->findOrFail($this->batch->legacy_business_period_id);
        $next = $old->start_date->addDay();
        $period = app(CreateBusinessPeriod::class)->handle($this->actor, 'web-b14-next-period', ['start_date' => $next->format('Y-m-d'), 'end_date' => $next->addDay()->format('Y-m-d')]);
        app(ActivateBusinessPeriod::class)->handle($this->actor, 'web-b14-next-period-active', ['business_period_id' => $period['document_id'], 'version' => 1]);
        DB::transaction(function () use ($period): void {
            $epoch = (string) Str::uuid();
            $this->batch->fill(['state' => 'ACTIVE', 'version' => 2, 'activation_epoch_id' => $epoch, 'activated_by' => $this->actor->id,
                'activated_at' => app(Clock::class)->now(), 'effective_business_period_id' => $period['document_id']])->save();
            SitePaymentSetting::query()->where('site_id', $this->site->id)->firstOrFail()->fill(['enabled' => true,
                'activation_epoch_id' => $epoch, 'activated_by' => $this->actor->id, 'activated_at' => app(Clock::class)->now(), 'version' => 2])->save();
        });
        $opened = app(CashOpeningCommand::class)->handle($this->actor, 'web-b14-cash-open', $this->site->id,
            $this->batch->effective_business_period_id, ['opening_amount' => '0', 'cash_source_ids' => []]);
        $this->cash = CashSession::query()->whereKey($opened['cash_session_id'])->firstOrFail();
        $this->shiftId = $this->cash->shift_id;
    }

    /** @param list<string> $tables
     * @return array<string,string>
     */
    private function tableHashes(array $tables): array
    {
        $hashes = [];
        foreach ($tables as $table) {
            $rows = DB::table($table)->get()->map(static function ($record): string {
                $row = (array) $record;
                ksort($row, SORT_STRING);

                return json_encode($row, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            })->all();
            sort($rows, SORT_STRING);
            $hashes[$table] = hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR));
        }

        return $hashes;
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

    private function assertReconciled(): void
    {
        $this->assertSame(0, Artisan::call('crm:reconcile-inventory'));
        $this->assertSame(0, Artisan::call('crm:reconcile-cash'));
        $this->assertSame(0, Artisan::call('crm:reconcile-receivables'));
    }
}
