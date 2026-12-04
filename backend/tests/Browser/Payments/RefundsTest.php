<?php

namespace Tests\Browser\Payments;

use App\Models\CustomerSiteAccount;
use App\Models\RefundObligation;
use App\Models\RefundPayout;
use App\Models\RefundPayoutIntent;
use App\Models\ReturnFinancialResolution;
use App\Models\Sale;
use App\Modules\Payments\Refunds\Actions\ApproveReturnResolution;
use App\Modules\Payments\Refunds\Actions\PreviewReturnResolution;
use App\Modules\Sales\Actions\PostSale;
use App\Modules\Sales\Actions\PreviewSale;
use App\Modules\Sales\Actions\PreviewSaleReturn;
use App\Modules\Sales\Actions\ReceiveSaleReturn;
use Facebook\WebDriver\Chrome\ChromeDevToolsDriver;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Support\SettlementCorrectionsBrowserTestCase;

/** Real commands and native input; B19 activation metadata is inherited test-only readiness. */
#[Group('crm-b16')]
class RefundsTest extends SettlementCorrectionsBrowserTestCase
{
    private ReturnFinancialResolution $resolution;

    protected function setUp(): void
    {
        parent::setUp();
        $input = ['site_id' => $this->site->id, 'expected_shift_id' => $this->shiftId, 'sale_kind' => 'WHOLESALE',
            'customer_id' => $this->wrongCustomer->id, 'amount_tendered' => '250000',
            'groups' => [['product_id' => $this->product->id, 'total_qty' => '10', 'unit_price' => '40000']]];
        $token = app(PreviewSale::class)->handle($this->actor, $input)['preview_token'];
        $sale = Sale::query()->whereKey(app(PostSale::class)->handle($this->actor, 'web-b16-sale', [...$input, 'preview_token' => $token])['document_id'])->firstOrFail();
        $line = $sale->items()->orderBy('line_no')->firstOrFail();
        $returned = ['site_id' => $this->site->id, 'expected_shift_id' => $this->shiftId, 'reason' => 'Khách đã giao trả hàng thực tế tại điểm.',
            'lines' => [['sale_item_id' => $line->id, 'qty' => '5', 'disposition' => 'SELLABLE']]];
        $returnToken = app(PreviewSaleReturn::class)->handle($this->actor, $sale->id, $returned)['preview_token'];
        $result = app(ReceiveSaleReturn::class)->handle($this->actor, $sale->id, 'web-b16-return', [...$returned, 'preview_token' => $returnToken]);
        $this->resolution = ReturnFinancialResolution::query()->whereKey($result['financial_resolution_id'])->firstOrFail();
    }

    public function test_native_return_approval_saved_intent_and_partial_handover_show_actual_cash_on_desktop_and_768_by_1024(): void
    {
        $this->browse(function (Browser $browser): void {
            $this->loginAt($browser);
            $browser->visit('/crm/return-financial-resolutions/'.$this->resolution->id.'/approve');
            $this->ready($browser, 'return-resolution-review-form');
            foreach (['return-remaining-paid' => '250000', 'return-remaining-unpaid' => '150000', 'return-confirmed-paid' => '125000',
                'return-confirmed-unpaid' => '75000', 'return-refund-amount' => '125000', 'return-debt-cancel' => '75000',
                'return-resolution-reason' => 'Đã đối chiếu phần hàng trả, xác nhận đúng phần giảm nợ và hoàn tiền.',
                'return-evidence-note' => 'Căn cứ phiếu mua, phiếu thu và xác nhận khách tại quầy.'] as $field => $value) {
                $this->nativeInput($browser, '@'.$field, $value);
            }
            $browser->waitForLivewire(fn (Browser $page) => $page->click('@return-resolution-preview'))
                ->waitFor('@return-resolution-preview-result')->assertSeeIn('@return-resolution-preview-result', '125.000 đ')
                ->assertSeeIn('@return-resolution-preview-result', $this->wrongCustomer->name)
                ->assertSeeIn('@return-preview-quantities', 'Chứng từ này đã nhận lại 5.000 kg')
                ->assertSeeIn('@return-preview-quantities', 'Còn có thể nhận trả 5.000 kg');
            $this->viewport($browser, 1440, 900, 'B16-return-approval-review-1440x900');
            $browser->waitForLivewire(fn (Browser $page) => $page->click('@financial-command-confirm'))->waitForText('Đã có kết quả:');
            $obligation = RefundObligation::query()->sole();
            $browser->visit('/crm/return-financial-resolutions/'.$this->resolution->id)->waitFor('@return-financial-resolution-show')
                ->assertSeeIn('@resolution-creator', $this->actor->name)->assertSeeIn('@resolution-approver', $this->actor->name)
                ->assertSeeIn('@return-resolution-quantity-sale_remaining_returnable_qty', '5.000 kg');
            $this->viewport($browser, 1440, 900, 'B16-return-approved-actors-quantity-1440x900');
            $this->reviewIntent($browser, $obligation);
            $browser->waitForLivewire(fn (Browser $page) => $page->click('@financial-command-confirm'))->waitFor('@refund-intent-saved');
            $intent = RefundPayoutIntent::query()->sole();
            $this->assertSame('0', $obligation->fresh()->paid_amount);
            $this->assertSame('100000', $obligation->fresh()->reserved_amount);
            $this->viewport($browser, 1440, 900, 'B16-intent-saved-before-handover-1440x900');
            $browser->visit('/crm/refund-payouts/'.$intent->id.'/confirm');
            $this->ready($browser, 'refund-confirmation-form');
            $this->nativeInput($browser, '@refund-actual-amount', '60000');
            $browser->waitForLivewire(fn (Browser $page) => $page->check('@refund-confirmed-delivered'))
                ->waitForLivewire(fn (Browser $page) => $page->check('@refund-remainder-not-delivered'));
            $this->nativeInput($browser, '@refund-remainder-reason', 'Đã giao60000, khách và thu ngân xác nhận40000 của lần này chưa giao.');
            $browser->waitForLivewire(fn (Browser $page) => $page->click('@refund-confirmation-review'))->waitFor('@refund-physical-preview')
                ->assertSeeIn('@refund-physical-preview', '60.000 đ')
                ->waitForLivewire(fn (Browser $page) => $page->click('@financial-command-confirm'))->waitForText('Đã có kết quả:');
            $browser->visit('/crm/refund-payouts/'.$intent->id)->waitFor('@refund-payout-show')
                ->assertSeeIn('@refund-actual-payout', '60.000 đ')->assertSee('100.000 đ')
                ->assertSeeIn('@refund-actual-cashier', $this->actor->name);
            $this->viewport($browser, 768, 1024, 'B16-partial-payout-actual-768x1024');
            $this->assertSame(['60000', '65000', '0'], [$obligation->fresh()->paid_amount, $obligation->fresh()->remaining_amount, $obligation->fresh()->reserved_amount]);
            $this->assertSame('490000', $this->cash->fresh()->posted_balance);
        });
        $this->assertReconciled();
    }

    public function test_native_lost_intent_response_keeps_original_request_and_read_only_lookup_then_cancellation_records_no_cash(): void
    {
        $this->approveOutsideBrowser();
        $obligation = RefundObligation::query()->sole();
        $cashBefore = $this->cash->fresh()->getAttributes();
        $this->browse(function (Browser $browser) use ($obligation): void {
            $this->loginAt($browser);
            $this->reviewIntent($browser, $obligation);
            $before = $this->commandState($browser);
            $browser->script(<<<'JS'
                const originalFetch = window.fetch.bind(window);
                window.__crmLostRefundResponse = null;
                window.fetch = async (input, options) => {
                    let request;
                    try { request = JSON.parse(options?.body ?? '{}'); } catch {}
                    if (!request?.components?.some(component => component.calls?.some(call => call.method === 'post'))) return originalFetch(input, options);
                    window.fetch = originalFetch;
                    const response = await originalFetch(input, options);
                    const body = await response.clone().text();
                    window.__crmLostRefundResponse = {status: response.status, bodyReceived: body.length > 0};
                    throw new TypeError('Injected response loss after actual saved payout intent.');
                };
                JS);
            $browser->click('@financial-command-confirm')
                ->waitUntil('window.__crmLostRefundResponse?.status === 200 && window.__crmLostRefundResponse.bodyReceived')
                ->waitFor('@financial-command-lookup')->waitUntil('document.querySelector(\'[dusk="financial-command-content"]\').inert');
            $this->assertSame($before, $this->commandState($browser));
            $this->assertSame(1, RefundPayoutIntent::query()->count());
            $this->viewport($browser, 768, 1024, 'B16-intent-response-loss-768x1024');
            $browser->waitForLivewire(fn (Browser $page) => $page->click('@financial-command-lookup'))->waitFor('@refund-intent-saved');
            $this->assertSame($before['requestKey'], $this->commandState($browser)['requestKey']);
            $intent = RefundPayoutIntent::query()->sole();
            $browser->visit('/crm/refund-payouts/'.$intent->id.'/cancel');
            $this->ready($browser, 'refund-confirmation-form');
            $browser->waitForLivewire(fn (Browser $page) => $page->check('@refund-confirmed-not-delivered'));
            $this->nativeInput($browser, '@refund-cancellation-reason', 'Đã xác minh tại quầy chưa giao tiền của lần chi đã lưu.');
            $browser->waitForLivewire(fn (Browser $page) => $page->click('@refund-confirmation-review'))->waitFor('@refund-physical-preview')
                ->waitForLivewire(fn (Browser $page) => $page->click('@financial-command-confirm'))->waitForText('Đã có kết quả:');
            $browser->visit('/crm/refund-payouts/'.$intent->id)->waitFor('@refund-payout-show')->assertSee('Đã xác minh chưa giao và hủy');
            $this->viewport($browser, 1440, 900, 'B16-intent-cancelled-no-cash-1440x900');
        });
        $this->assertSame($cashBefore, $this->cash->fresh()->getAttributes());
        $this->assertSame(['0', '125000', '0'], [$obligation->fresh()->paid_amount, $obligation->fresh()->remaining_amount, $obligation->fresh()->reserved_amount]);
        $this->assertSame(0, RefundPayout::query()->count());
        $this->assertSame(1, RefundPayoutIntent::query()->count());
        $this->assertReconciled();
    }

    private function loginAt(Browser $browser): void
    {
        $this->activateBrowser($browser);
        $browser->resize(1440, 900)->visit('/login');
        $this->ready($browser, 'login-button');
        $browser->type('username', $this->actor->username)->assertInputValue('username', $this->actor->username)
            ->type('password', 'password')->assertInputValue('password', 'password')->click('@login-button')->waitForLocation('/crm/dashboard');
        $this->ready($browser, 'site-switcher');
        $browser->assertSelected('@site-select', $this->site->id);
    }

    private function reviewIntent(Browser $browser, RefundObligation $obligation): void
    {
        $browser->visit('/crm/refund-obligations/'.$obligation->id.'/payout-intents/create');
        $this->ready($browser, 'refund-intent-form');
        $this->nativeInput($browser, '@refund-intent-amount', '100000');
        $this->nativeInput($browser, '@refund-delivery-reference', 'Khách và thu ngân đối chiếu đúng người nhận tại quầy01.');
        $browser->waitForLivewire(fn (Browser $page) => $page->click('@refund-intent-review'))->waitFor('@refund-intent-preview')
            ->assertSeeIn('@refund-intent-preview', '100.000 đ')->waitFor('@financial-command-confirm');
    }

    private function nativeInput(Browser $browser, string $selector, string $value): void
    {
        $this->activateBrowser($browser);
        $browser->driver->action()->click($browser->element($selector))->perform();
        $css = json_encode('[dusk="'.substr($selector, 1).'"]', JSON_THROW_ON_ERROR);
        $browser->waitUntil('document.activeElement === document.querySelector('.$css.')');
        $platform = strtolower((string) $browser->driver->getCapabilities()->getCapability('platformName'));
        $browser->keys($selector, [str_contains($platform, 'mac') ? '{command}' : '{control}', 'a'], '{backspace}', $value)
            ->assertInputValue($selector, $value);
        if (getenv('DUSK_INPUT_DIAGNOSTICS')) {
            $target = json_encode(substr($selector, 1), JSON_THROW_ON_ERROR);
            $this->assertTrue($browser->script('return window.__crmInputDiagnostics().events.some(event => event.kind === "event" && event.type === "input" && event.trusted && event.target?.dusk === '.$target.');')[0]);
        }
    }

    private function approveOutsideBrowser(): void
    {
        $account = CustomerSiteAccount::query()->where('site_id', $this->site->id)->where('customer_id', $this->wrongCustomer->id)->sole();
        $input = ['schema' => 1, 'resolution_id' => $this->resolution->id, 'expected_version' => 1,
            'expected_effective_source_version' => 1, 'expected_account_version' => $account->version, 'expected_shift_id' => $this->shiftId,
            'confirmed_remaining_paid_amount' => '250000', 'confirmed_remaining_unpaid_amount' => '150000',
            'confirmed_paid_amount' => '125000', 'confirmed_unpaid_amount' => '75000', 'refund_amount' => '125000', 'debt_cancel_amount' => '75000',
            'reason' => 'Đối chiếu đúng phần hàng trả, số đã thanh toán và số còn ghi nợ.', 'evidence_note' => 'Phiếu mua và phiếu thu đã xác minh cùng khách và điểm.'];
        $token = app(PreviewReturnResolution::class)->handle($this->actor, $input)['preview_token'];
        app(ApproveReturnResolution::class)->handle($this->actor, 'web-b16-approval', [...$input, 'preview_token' => $token]);
    }

    /** @return array<string,mixed> */
    private function commandState(Browser $browser): array
    {
        return $browser->script(<<<'JS'
            const root = document.querySelector('[dusk="refund-intent-form"]');
            const component = window.Livewire.find(root.getAttribute('wire:id'));
            return {requestKey: component.requestKey, confirmedInput: component.confirmedInput, form: component.form, preview: component.preview};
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
        foreach (['crm:reconcile-inventory', 'crm:reconcile-cash', 'crm:reconcile-receivables', 'crm:reconcile-settlement-corrections', 'crm:reconcile-refunds'] as $command) {
            $this->assertSame(0, Artisan::call($command), Artisan::output());
        }
        $this->assertSame(0, DB::table('refund_payouts')->where('status', 'POSTING')->count());
    }
}
