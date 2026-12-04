<?php

namespace Tests\Browser\Payments;

use App\Models\BusinessPeriod;
use App\Models\CashSession;
use App\Models\CustomerSiteAccount;
use App\Models\SettlementCorrection;
use App\Modules\Payments\Corrections\Actions\ApproveSettlementCorrection;
use App\Modules\Payments\Corrections\Actions\PreviewCorrectionApproval;
use App\Modules\Sales\Actions\PostSale;
use App\Modules\Sales\Actions\PreviewSale;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use App\Support\Clock\Clock;
use App\Support\Crm\OfficeChannel;
use Facebook\WebDriver\Chrome\ChromeDevToolsDriver;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Support\SettlementCorrectionsBrowserTestCase;
use Tests\Support\CashOpeningCommand;

#[Group('crm-b15')]
class SettlementCorrectionsTest extends SettlementCorrectionsBrowserTestCase
{
    public function test_native_cn31_full_customer_approval_restores_wrong_debt_and_applies_all_three_hundred_thousand(): void
    {
        $this->browse(function (Browser $browser): void {
            $this->loginAt($browser);
            $this->reviewCustomer($browser, '300000');
            $browser->assertSeeIn('@correction-preview', 'Thực giữ không đổi');
            $this->assertEffectParties($browser);
            $this->viewport($browser, 1440, 900, 'B15-CN31-full-customer-review-1440x900');
            $browser->waitForLivewire(fn (Browser $page) => $page->click('@financial-command-confirm'))->waitForText('Đã ghi nhận thành công.');
            $source = SettlementCorrection::query()->sole();
            $this->approveInBrowser($browser, $source);
            $browser->visit('/crm/settlement-corrections/'.$source->id)->waitFor('@correction-show')
                ->assertSee('Thực giữ không đổi')->assertDontSee('Quỹ nguồn đã đóng');
            $this->assertEffectParties($browser);
            $this->assertSame('1000000', CustomerSiteAccount::query()->where('customer_id', $this->wrongCustomer->id)->sole()->balance);
            $this->assertSame('700000', CustomerSiteAccount::query()->where('customer_id', $this->correctCustomer->id)->sole()->balance);
            $this->assertSame(0, DB::table('refund_obligations')->count());
            $this->viewport($browser, 1440, 900, 'B15-CN31-full-customer-approved-1440x900');
        });
        $this->assertSame('300000', $this->cash->fresh()->posted_balance);
        $this->assertReconciled();
    }

    public function test_native_partial_customer_approval_shows_multiple_attributions_on_desktop_and_tablet(): void
    {
        $original = $this->receipt->getAttributes();
        $this->browse(function (Browser $browser): void {
            $this->loginAt($browser);
            $this->reviewCustomer($browser, '100000');
            $browser->assertSeeIn('@correction-preview', '300.000 đ');
            $this->assertEffectParties($browser);
            $this->viewport($browser, 1440, 900, 'B15-partial-customer-review-1440x900');
            $browser->waitForLivewire(fn (Browser $page) => $page->click('@financial-command-confirm'))->waitForText('Đã ghi nhận thành công.');
            $source = SettlementCorrection::query()->sole();
            $this->approveInBrowser($browser, $source);
            $browser->visit('/crm/settlement-corrections/'.$source->id)->waitFor('@correction-show')
                ->assertSeeIn('@settlement-multiple', 'nhiều người nhận')->assertSee('100.000 đ')->assertSee('200.000 đ');
            $this->assertEffectParties($browser);
            $this->viewport($browser, 768, 1024, 'B15-partial-customer-approved-768x1024');
            $wrong = CustomerSiteAccount::query()->where('customer_id', $this->wrongCustomer->id)->sole();
            $correct = CustomerSiteAccount::query()->where('customer_id', $this->correctCustomer->id)->sole();
            $this->assertSame('800000', $wrong->balance);
            $this->assertSame('900000', $correct->balance);
            $browser->visit('/crm/customer-accounts/'.$correct->id)->waitFor('@customer-account-show')
                ->assertSeeIn('@account-receipt-attributions', 'Thu nợ phân bổ cho khách: 100.000 đ');
            $this->viewport($browser, 768, 1024, 'B15-customer-attribution-768x1024');
        });
        $this->assertSame($original, $this->receipt->fresh()->getAttributes());
        $this->assertSame('300000', $this->cash->fresh()->posted_balance);
        $this->assertReconciled();
    }

    public function test_native_cn32_approval_creates_an_unpaid_obligation_without_a_payout_button(): void
    {
        $this->browse(function (Browser $browser): void {
            $this->loginAt($browser);
            $this->reviewCustomer($browser, '300000');
            $browser->assertSeeIn('@correction-preview', '200.000 đ');
            $browser->waitForLivewire(fn (Browser $page) => $page->click('@financial-command-confirm'))->waitForText('Đã ghi nhận thành công.');
            $source = SettlementCorrection::query()->sole();
            $this->approveInBrowser($browser, $source);
            $browser->visit('/crm/settlement-corrections/'.$source->id)->waitFor('@correction-show')
                ->assertSee('Nghĩa vụ hoàn: 200.000 đ')->assertSee('Đã chi: 0 đ')->assertSee('Còn phải chi: 200.000 đ')
                ->assertDontSee('Chi hoàn ngay');
            $this->viewport($browser, 1440, 900, 'B15-CN32-obligation-unpaid-1440x900');
            $this->assertSame('1000000', CustomerSiteAccount::query()->where('customer_id', $this->wrongCustomer->id)->sole()->balance);
            $this->assertSame('0', CustomerSiteAccount::query()->where('customer_id', $this->correctCustomer->id)->sole()->balance);
            $obligation = DB::table('refund_obligations')->sole();
            $this->assertSame('0', $obligation->paid_amount);
            $browser->visit('/crm/refund-obligations/'.$obligation->id)->waitFor('@refund-obligation-show')
                ->assertSeeIn('@refund-paid-amount', '0 đ')->assertSeeIn('@refund-remaining-amount', '200.000 đ')
                ->assertMissing('a[href$="/crm/refund-obligations/'.$obligation->id.'/payout-intents/create"]');
            $browser->visit('/crm/refund-obligations/'.$obligation->id.'/payout-intents/create')
                ->waitForText(OfficeChannel::FIELD_APP_MESSAGE)->assertSee(OfficeChannel::FIELD_APP_MESSAGE);
            $this->assertSame(0, DB::table('refund_payout_intents')->count());
        });
        $this->assertSame('300000', $this->cash->fresh()->posted_balance);
        $this->assertReconciled();
    }

    public function test_native_lost_create_response_keeps_exact_request_and_stale_preview_preserves_factual_inputs(): void
    {
        $this->browse(function (Browser $browser): void {
            $this->loginAt($browser);
            $this->reviewAmount($browser, '200000');
            $before = $this->commandState($browser);
            $browser->script(<<<'JS'
                const originalFetch = window.fetch.bind(window);
                window.__crmLostCorrectionResponse = null;
                window.fetch = async (input, options) => {
                    let request;
                    try { request = JSON.parse(options?.body ?? '{}'); } catch {}
                    if (!request?.components?.some(component => component.calls?.some(call => call.method === 'post'))) return originalFetch(input, options);
                    window.fetch = originalFetch;
                    const response = await originalFetch(input, options);
                    const body = await response.clone().text();
                    window.__crmLostCorrectionResponse = {status: response.status, bodyReceived: body.length > 0};
                    throw new TypeError('Injected response loss after actual correction commit.');
                };
                JS);
            $browser->click('@financial-command-confirm')
                ->waitUntil('window.__crmLostCorrectionResponse?.status === 200 && window.__crmLostCorrectionResponse.bodyReceived')
                ->waitFor('@financial-command-lookup')->waitUntil("document.querySelector('[dusk=\"financial-command-content\"]').inert");
            $this->assertSame($before, $this->commandState($browser));
            $this->assertSame(1, SettlementCorrection::count());
            $this->viewport($browser, 768, 1024, 'B15-create-response-loss-768x1024');
            $browser->waitForLivewire(fn (Browser $page) => $page->click('@financial-command-lookup'))->waitForText('Đã ghi nhận thành công.');
            $this->assertSame($before['requestKey'], $this->commandState($browser)['requestKey']);
            $source = SettlementCorrection::query()->sole();
            $this->reviewAmount($browser, '250000');
            $this->approveOutsideBrowser($source);
            $browser->waitForLivewire(fn (Browser $page) => $page->click('@financial-command-confirm'))
                ->assertInputValue('@correction-tendered', '250.000')->assertMissing('@financial-command-confirm');
            $this->assertSame([], $this->commandState($browser)['confirmedInput']);
            $this->viewport($browser, 1440, 900, 'B15-stale-kept-input-1440x900');
            $this->assertSame(1, SettlementCorrection::count());
        });
        $this->assertSame('200000', $this->cash->fresh()->posted_balance);
        $this->assertReconciled();
    }

    public function test_native_closed_source_reconciliation_rejection_and_checkout_customer_lock_are_explicit(): void
    {
        $origin = $this->cash;
        $this->closeOriginAndOpenNextCashFixture();
        $this->browse(function (Browser $browser) use ($origin): void {
            $this->loginAt($browser);
            $this->reviewAmount($browser, '200000');
            $browser->assertSeeIn('@correction-preview', 'Quỹ nguồn đã đóng');
            $browser->waitForLivewire(fn (Browser $page) => $page->click('@financial-command-confirm'))->waitForText('Đã ghi nhận thành công.');
            $source = SettlementCorrection::query()->sole();
            $this->approveInBrowser($browser, $source);
            $browser->visit('/crm/settlement-corrections/'.$source->id)->waitFor('@correction-show')
                ->assertSee('giữ nguyên số chốt')->assertDontSee('Chi hoàn ngay');
            $this->viewport($browser, 1440, 900, 'B15-closed-source-1440x900');
            $this->assertSame('300000', $origin->fresh()->posted_balance);
            $this->assertSame('0', $this->cash->fresh()->posted_balance);
            $this->reviewAmount($browser, '150000');
            $browser->waitForLivewire(fn (Browser $page) => $page->click('@financial-command-confirm'))->waitForText('Đã ghi nhận thành công.');
            $rejected = SettlementCorrection::query()->where('status', 'PENDING_APPROVAL')->sole();
            $browser->visit('/crm/settlement-corrections/'.$rejected->id.'/reject');
            $this->ready($browser, 'correction-decision');
            $this->replaceWithNativeKeys($browser, '@correction-rejection-reason', 'Chưa đủ chứng cứ, giữ bản đã duyệt.');
            $browser->waitForLivewire(fn (Browser $page) => $page->click('@correction-decision-review'))->waitFor('@financial-command-confirm')
                ->waitForLivewire(fn (Browser $page) => $page->click('@financial-command-confirm'))->waitForText('Đã có kết quả Đã từ chối');
            $this->viewport($browser, 768, 1024, 'B15-rejected-request-768x1024');
            $input = ['site_id' => $this->site->id, 'expected_shift_id' => $this->shiftId, 'sale_kind' => 'WHOLESALE',
                'customer_id' => $this->wrongCustomer->id, 'amount_tendered' => '400000', 'groups' => [['product_id' => $this->product->id, 'total_qty' => '10', 'unit_price' => '40000']]];
            $token = app(PreviewSale::class)->handle($this->actor, $input)['preview_token'];
            $sale = app(PostSale::class)->handle($this->actor, 'web-b15-cn33-checkout', [...$input, 'preview_token' => $token]);
            $browser->visit('/crm/payment-receipts/'.$sale['receipt_id'].'/corrections/create');
            $this->ready($browser, 'correction-form');
            $options = $browser->script('return Array.from(document.querySelector(\'[dusk="correction-kind"]\').options).map(option => option.value)')[0];
            $this->assertSame(['AMOUNT'], $options);
            $this->viewport($browser, 768, 1024, 'B15-CN33-checkout-customer-locked-768x1024');
        });
        $this->assertReconciled();
    }

    private function loginAt(Browser $browser): void
    {
        $this->activateBrowser($browser);
        $browser->resize(1440, 900)->visit('/login');
        $this->ready($browser, 'login-button');
        $browser->type('username', $this->actor->username)->assertInputValue('username', $this->actor->username)
            ->type('password', 'password')->assertInputValue('password', 'password')->click('@login-button')->waitForLocation('/crm/dashboard');
        $this->ready($browser, 'dashboard-shell');
    }

    private function assertEffectParties(Browser $browser): void
    {
        $browser->assertSeeIn('@correction-account-effect-0', 'Khách '.$this->wrongCustomer->code.' · '.$this->wrongCustomer->name)
            ->assertSeeIn('@correction-account-effect-1', 'Khách '.$this->correctCustomer->code.' · '.$this->correctCustomer->name);
    }

    private function reviewCustomer(Browser $browser, string $amount): void
    {
        $browser->visit('/crm/payment-receipts/'.$this->receipt->id.'/corrections/create');
        $this->ready($browser, 'correction-form');
        $browser->waitForLivewire(fn (Browser $page) => $page->select('@correction-kind', 'CUSTOMER'))->assertSelected('@correction-kind', 'CUSTOMER');
        $browser->waitForLivewire(fn (Browser $page) => $page->select('@correction-customer', $this->correctCustomer->id))
            ->assertSelected('@correction-customer', $this->correctCustomer->id)->keys('@correction-customer', '{escape}', '{tab}');
        $this->replaceWithNativeKeys($browser, '@correction-amount', $amount);
        $this->replaceWithNativeKeys($browser, '@correction-reason', 'Đối chiếu chứng từ thu, phân bổ lại đúng khách.');
        $browser->waitForLivewire(fn (Browser $page) => $page->click('@correction-review'))->waitFor('@correction-preview')->waitFor('@financial-command-confirm');
    }

    private function reviewAmount(Browser $browser, string $amount): void
    {
        $browser->visit('/crm/payment-receipts/'.$this->receipt->id.'/corrections/create');
        $this->ready($browser, 'correction-form');
        $this->replaceWithNativeKeys($browser, '@correction-tendered', $amount);
        $this->replaceWithNativeKeys($browser, '@correction-reason', 'Đối chiếu xác nhận lại số thực nhận của lần cũ.');
        $browser->waitForLivewire(fn (Browser $page) => $page->click('@correction-review'))->waitFor('@correction-preview')->waitFor('@financial-command-confirm');
    }

    /** Select and replace using native keyboard events once; never mutate an input via JS or retry failed typing. */
    private function replaceWithNativeKeys(Browser $browser, string $selector, string $value): void
    {
        $this->activateBrowser($browser);
        $dusk = substr($selector, 1);
        $css = json_encode('[dusk="'.$dusk.'"]', JSON_THROW_ON_ERROR);
        // Use one explicit native pointer action: CfT ElementClick can report
        // success after option selection while focus remains on the SELECT.
        $browser->driver->action()->click($browser->element($selector))->perform();
        $browser->waitUntil('document.activeElement === document.querySelector('.$css.')');
        $platform = strtolower((string) $browser->driver->getCapabilities()->getCapability('platformName'));
        $browser->keys($selector, [str_contains($platform, 'mac') ? '{command}' : '{control}', 'a'], '{backspace}', $value);
        $display = $browser->attribute($selector, 'data-crm-money-input') !== null
            ? number_format((int) $value, 0, ',', '.') : $value;
        $browser->assertInputValue($selector, $display);
        if (getenv('DUSK_INPUT_DIAGNOSTICS')) {
            $target = json_encode($dusk, JSON_THROW_ON_ERROR);
            $this->assertTrue($browser->script('return window.__crmInputDiagnostics().events.some(event => event.kind === "event" && event.type === "input" && event.trusted && event.target?.dusk === '.$target.');')[0]);
        }
    }

    private function approveInBrowser(Browser $browser, SettlementCorrection $source): void
    {
        $browser->visit('/crm/settlement-corrections/'.$source->id.'/approve');
        $this->ready($browser, 'correction-decision');
        $browser->waitForLivewire(fn (Browser $page) => $page->click('@correction-decision-review'))->waitFor('@correction-preview')->waitFor('@financial-command-confirm')
            ->waitForLivewire(fn (Browser $page) => $page->click('@financial-command-confirm'))->waitForText('Đã có kết quả Đã ghi nhận');
    }

    private function approveOutsideBrowser(SettlementCorrection $source): void
    {
        $input = ['schema' => 1, 'correction_id' => $source->id, 'expected_version' => 1,
            'expected_source_version' => $source->source_version, 'expected_shift_id' => $this->shiftId];
        $token = app(PreviewCorrectionApproval::class)->handle($this->actor, $input)['preview_token'];
        app(ApproveSettlementCorrection::class)->handle($this->actor, 'web-b15-outside-approve', [...$input, 'preview_token' => $token]);
    }

    /** Readiness metadata only; real cash count/close is the later B17 workflow. */
    private function closeOriginAndOpenNextCashFixture(): void
    {
        $at = app(Clock::class)->now()->format('Y-m-d H:i:s.u');
        DB::table('shifts')->where('id', $this->shiftId)->update(['status' => 'CLOSED', 'closed_by' => $this->actor->id, 'closed_at' => $at]);
        DB::table('cash_sessions')->where('id', $this->cash->id)->update(['state' => 'CLOSED', 'closed_by' => $this->actor->id, 'closed_at' => $at]);
        $old = BusinessPeriod::query()->findOrFail($this->cash->business_period_id);
        $next = $old->end_date->addDay();
        $period = app(CreateBusinessPeriod::class)->handle($this->actor, 'web-b15-next-period-create', ['start_date' => $next->format('Y-m-d'), 'end_date' => $next->addDay()->format('Y-m-d')]);
        app(ActivateBusinessPeriod::class)->handle($this->actor, 'web-b15-next-period-activate', ['business_period_id' => $period['document_id'], 'version' => 1]);
        $opened = app(CashOpeningCommand::class)->handle($this->actor, 'web-b15-next-cash-open', $this->site->id, $period['document_id'], ['opening_amount' => '0', 'cash_source_ids' => []]);
        $this->cash = CashSession::query()->findOrFail($opened['cash_session_id']);
        $this->shiftId = $this->cash->shift_id;
    }

    /** @return array<string,mixed> */
    private function commandState(Browser $browser): array
    {
        return $browser->script(<<<'JS'
            const root = document.querySelector('[dusk="correction-form"]');
            const component = window.Livewire.find(root.getAttribute('wire:id'));
            return {requestKey: component.requestKey, confirmedInput: component.confirmedInput, form: component.form, preview: component.preview, pending: component.pending};
            JS)[0];
    }

    private function viewport(Browser $browser, int $width, int $height, string $image): void
    {
        (new ChromeDevToolsDriver($browser->driver))->execute('Emulation.setDeviceMetricsOverride', ['width' => $width, 'height' => $height, 'deviceScaleFactor' => 1, 'mobile' => false]);
        $browser->waitUntil('window.innerWidth === '.$width.' && window.innerHeight === '.$height);
        $browser->driver->executeAsyncScript('const done = arguments[arguments.length - 1]; requestAnimationFrame(() => requestAnimationFrame(done));');
        $this->assertTrue($browser->script('return document.documentElement.scrollWidth <= window.innerWidth + 2;')[0]);
        $browser->screenshot($image);
    }

    private function assertReconciled(): void
    {
        foreach (['crm:reconcile-inventory', 'crm:reconcile-cash', 'crm:reconcile-receivables', 'crm:reconcile-settlement-corrections'] as $command) {
            $this->assertSame(0, Artisan::call($command), Artisan::output());
        }
    }
}
