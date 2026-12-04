<?php

namespace Tests\Browser\Payments;

use App\Models\CashCount;
use App\Models\CashFundMovement;
use App\Models\CashHandoverLine;
use App\Models\CashSource;
use App\Models\Shift;
use App\Models\StockCount;
use App\Models\User;
use App\Modules\Inventory\StockCountCommands;
use App\Modules\Payments\CashClose\Actions\CreateCashFundMovement;
use App\Modules\Payments\CashClose\Actions\CreateCashHandover;
use App\Modules\Payments\CashClose\Actions\PreviewCashFundMovement;
use App\Modules\Payments\CashClose\Actions\ReceiveCashHandover;
use App\Modules\Payments\CashClose\Actions\SaveCashCount;
use App\Modules\Payments\CashClose\Actions\SendCashHandover;
use App\Modules\Payments\CashClose\Actions\SubmitCashCount;
use App\Modules\Shifts\Actions\CloseShift;
use App\Support\Crm\OfficeChannel;
use Facebook\WebDriver\Chrome\ChromeDevToolsDriver;
use Facebook\WebDriver\Remote\DriverCommand;
use Facebook\WebDriver\WebDriverKeys;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Support\SettlementCorrectionsBrowserTestCase;

/** Real commands; the inherited B19 activation fixture is test-only admission, never a public activation claim. */
#[Group('crm-b17')]
class CashCloseTest extends SettlementCorrectionsBrowserTestCase
{
    public function test_office_returns_and_approves_recorded_count_then_reads_field_close_and_partial_handover(): void
    {
        $shift = Shift::query()->whereKey($this->shiftId)->firstOrFail();
        $begun = app(StockCountCommands::class)->begin($this->actor, 'web-b17-begin', [
            'site_id' => $this->site->id, 'expected_shift_id' => $shift->id, 'version' => $shift->version]);
        $count = CashCount::query()->whereKey($begun['cash_count_id'])->firstOrFail();
        $stock = StockCount::query()->whereKey($count->stock_count_id)->firstOrFail();
        $lines = $stock->lines()->orderBy('line_no')->get()->map(fn ($line) => ['id' => $line->id, 'actual_qty' => $line->book_qty, 'new_waste_qty' => '0'])->all();
        app(StockCountCommands::class)->change($this->actor, $stock->id, 'web-b17-stock-save', ['version' => $stock->version, 'lines' => $lines], 'save');
        app(StockCountCommands::class)->change($this->actor, $stock->id, 'web-b17-stock-submit', ['version' => $stock->fresh()->version], 'submit');
        app(StockCountCommands::class)->change($this->actor, $stock->id, 'web-b17-stock-approve', ['version' => $stock->fresh()->version], 'approve');
        app(SaveCashCount::class)->handle($this->actor, 'web-b17-field-count-save', [
            'cash_count_id' => $count->id, 'expected_version' => $count->version, 'counted_amount' => '290000',
            'reason' => 'Đã đếm thực tế 290000, thiếu 10000 so với quỹ sổ 300000.']);
        app(SubmitCashCount::class)->handle($this->actor, 'web-b17-field-count-submit', [
            'cash_count_id' => $count->id, 'expected_version' => $count->fresh()->version]);
        $events = $this->cash->events()->count();
        $this->browse(function (Browser $browser) use ($count, $stock, $shift, $events): void {
            $this->loginAt($browser, $this->actor);
            $browser->visit('/crm/cash-counts/'.$count->id)->waitFor('@cash-count-show')
                ->assertSeeIn('@cash-count-expected', '300.000 đ')->assertSeeIn('@cash-count-actual', '290.000 đ')
                ->assertSeeIn('@cash-count-difference', '-10.000 đ')->assertMissing('a[href$="/save"]');
            $browser->visit('/crm/cash-counts/'.$count->id.'/return');
            $this->ready($browser, 'cash-count-form');
            $this->nativeInput($browser, '[dusk="cash-count-form"] textarea', 'Đối chiếu lại bằng chứng số tiền đã đếm.');
            $this->reviewAndPost($browser, '@cash-count-review');
            $this->assertSame('DRAFT', $count->fresh()->status);
            app(SubmitCashCount::class)->handle($this->actor, 'web-b17-field-count-resubmit', [
                'cash_count_id' => $count->id, 'expected_version' => $count->fresh()->version]);
            $browser->visit('/crm/cash-counts/'.$count->id.'/approve');
            $this->ready($browser, 'cash-count-form');
            $this->reviewAndPost($browser, '@cash-count-review');
            $this->assertSame(['APPROVED', '-10000'], [$count->fresh()->status, $count->fresh()->difference_amount]);
            $this->assertSame('300000', $this->cash->fresh()->posted_balance);
            $this->assertSame($events, $this->cash->events()->count());
            $browser->visit('/crm/cash-counts/'.$count->id)->waitFor('@cash-count-show')
                ->assertSeeIn('@cash-count-approver', $this->actor->name);
            $this->viewport($browser, 1440, 900, 'B17-office-count-approved-difference-1440x900');
            foreach (['/crm/cash-counts/'.$count->id.'/save', '/crm/cash-counts/'.$count->id.'/submit',
                '/crm/cash-counts/'.$count->id.'/close'] as $url) {
                $this->assertFieldUrlForbidden($browser, $url);
            }
            $this->assertSame('APPROVED', $count->fresh()->status);
            $browser->visit('/crm/shifts/'.$shift->id.'/cash-count')->waitFor('@cash-count-show')->assertSeeIn('@cash-count-actual', '290.000 đ');
            app(CloseShift::class)->handle($this->actor, $shift->id, 'web-b17-field-close', [
                'version' => $shift->fresh()->version, 'stock_count_id' => $stock->id,
                'stock_count_version' => $stock->fresh()->version, 'cash_count_id' => $count->id,
                'cash_count_version' => $count->fresh()->version]);
            $this->assertSame('POSTED', $count->fresh()->status);
            $created = app(CreateCashHandover::class)->handle($this->actor, 'web-b17-handover-create', [
                'cash_count_id' => $count->id, 'expected_version' => $count->fresh()->version]);
            app(SendCashHandover::class)->handle($this->actor, 'web-b17-handover-send', ['handover_id' => $created['document_id'], 'expected_version' => 1,
                'lines' => [['destination_type' => 'NEXT_SHIFT', 'recipient_id' => $this->actor->id, 'amount' => '290000']]]);
            $line = CashHandoverLine::query()->where('handover_id', $created['document_id'])->sole();
            foreach (['/crm/cash-counts/'.$count->id.'/handover/create', '/crm/cash-handovers/'.$created['document_id'].'/save',
                '/crm/cash-handovers/'.$created['document_id'].'/send', '/crm/cash-handover-lines/'.$line->id.'/receive'] as $url) {
                $this->assertFieldUrlForbidden($browser, $url);
            }
            $this->assertSame('290000', $line->fresh()->outstanding_amount);
            app(ReceiveCashHandover::class)->handle($this->actor, 'web-b17-field-handover-receive', [
                'handover_line_id' => $line->id, 'expected_version' => $line->version, 'actual_amount' => '200000',
                'same_keeper_recount' => true, 'evidence_note' => 'Cùng người giữ đã đếm lại và xác nhận chuyển 200000 sang trách nhiệm ca sau.']);
            $this->assertSame(['200000', '90000'], [$line->fresh()->accepted_amount, $line->fresh()->outstanding_amount]);
            $this->assertSame('200000', CashSource::query()->where('source_kind', 'HANDOVER_RECEIPT')->sole()->confirmed_amount);
            $browser->visit('/crm/cash-handovers/'.$created['document_id'])->waitFor('@cash-handover-show')->assertSee('Chưa sử dụng')
                ->assertSeeIn('@cash-handover-line-accepted', '200.000 đ')->assertSeeIn('@cash-handover-line-outstanding', '90.000 đ')
                ->assertMissing('a[href$="/receive"]');
            $this->viewport($browser, 768, 1024, 'B17-office-partial-handover-history-768x1024');
        });
    }

    public function test_native_recipient_partial_remittance_lost_response_same_key_lookup_and_verified_non_delivery_cancel(): void
    {
        $receiver = $this->salesActor('Quản lý thực nhận quỹ');
        $movement = $this->createMovement($receiver, '200000', 'web-b17-remittance');
        $this->browse(function (Browser $browser) use ($receiver, $movement): void {
            $this->loginAt($browser, $receiver);
            $this->assertFieldUrlForbidden($browser, '/crm/cash-sessions/'.$this->cash->id.'/fund-movements/create');
            $this->assertSame('300000', $this->cash->fresh()->posted_balance);
            $browser->visit('/crm/cash-fund-movements/'.$movement->id.'/confirm');
            $this->ready($browser, 'cash-remittance-decision');
            $browser->assertSeeIn('@cash-remittance-decision-giver', $this->actor->name)
                ->assertSeeIn('@cash-remittance-decision-recipient', $receiver->name);
            $this->nativeInput($browser, '@cash-remittance-actual', '150000');
            $browser->waitForLivewire(fn (Browser $page) => $page->check('@cash-remittance-remainder'));
            $this->nativeInput($browser, '@cash-remittance-decision-reason', 'Tôi đã thực nhận150000, đã xác minh50000 còn lại chưa giao.');
            $browser->waitForLivewire(fn (Browser $page) => $page->click('@cash-remittance-decision-review'))->waitFor('@cash-command-confirm');
            $before = $this->commandState($browser);
            $browser->script(<<<'JS'
                const originalFetch = window.fetch.bind(window);
                window.__cashCloseLostResponse = null;
                window.fetch = async (input, options) => {
                    let request;
                    try { request = JSON.parse(options?.body ?? '{}'); } catch {}
                    if (!request?.components?.some(c => c.calls?.some(call => call.method === 'post'))) return originalFetch(input, options);
                    window.fetch = originalFetch;
                    const response = await originalFetch(input, options);
                    const body = await response.clone().text();
                    window.__cashCloseLostResponse = {status: response.status, bodyReceived: body.length > 0};
                    throw new TypeError('Injected loss after actual remittance confirmation.');
                };
                JS);
            $browser->click('@cash-command-confirm')->waitUntil('window.__cashCloseLostResponse?.status === 200 && window.__cashCloseLostResponse.bodyReceived')
                ->waitFor('@financial-command-lookup')->waitUntil('document.querySelector(\'[dusk="financial-command-content"]\').inert');
            $this->assertSame($before, $this->commandState($browser));
            $this->assertSame('150000', $movement->fresh()->actual_amount);
            $this->assertSame('150000', $this->cash->fresh()->posted_balance);
            $this->viewport($browser, 1440, 900, 'B17-remittance-response-loss-1440x900');
            $browser->waitForLivewire(fn (Browser $page) => $page->click('@financial-command-lookup'))->waitFor('@cash-command-result');
            $this->assertSame($before['requestKey'], $this->commandState($browser)['requestKey']);
            $browser->visit('/crm/cash-fund-movements/'.$movement->id)->waitFor('@cash-remittance-show')->assertSee('150.000 đ');
            $this->viewport($browser, 768, 1024, 'B17-remittance-actual-768x1024');
            $cancel = $this->createMovement($receiver, '50000', 'web-b17-cancel');
            $browser->visit('/crm/cash-fund-movements/'.$cancel->id.'/cancel');
            $this->ready($browser, 'cash-remittance-decision');
            $browser->assertSeeIn('@cash-remittance-decision-giver', $this->actor->name)
                ->assertSeeIn('@cash-remittance-decision-recipient', $receiver->name);
            $browser->waitForLivewire(fn (Browser $page) => $page->check('@cash-remittance-undelivered'));
            $this->nativeInput($browser, '@cash-remittance-decision-reason', 'Đã đối chiếu người giao và nhận, xác nhận toàn bộ50000 chưa giao.');
            $this->reviewAndPost($browser, '@cash-remittance-decision-review');
            $this->assertSame('CANCELLED', $cancel->fresh()->status);
            $this->assertSame('150000', $this->cash->fresh()->posted_balance);
        });
    }

    private function assertFieldUrlForbidden(Browser $browser, string $url): void
    {
        $browser->visit($url)->waitFor('[data-error-page="403"]')->assertSee(OfficeChannel::FIELD_APP_MESSAGE);
    }

    private function createMovement(User $receiver, string $amount, string $key): CashFundMovement
    {
        $input = ['schema' => 1, 'site_id' => $this->site->id, 'cash_session_id' => $this->cash->id,
            'expected_shift_id' => $this->shiftId, 'expected_cash_version' => $this->cash->fresh()->version,
            'recipient_id' => $receiver->id, 'amount' => $amount, 'reason' => 'Nộp tiền mặt thực tế đã đối chiếu cho quản lý.'];
        $token = app(PreviewCashFundMovement::class)->handle($this->actor, $input)['preview_token'];
        $result = app(CreateCashFundMovement::class)->handle($this->actor, $key, [...$input, 'preview_token' => $token]);

        return CashFundMovement::query()->whereKey($result['document_id'])->firstOrFail();
    }

    private function loginAt(Browser $browser, User $actor): void
    {
        $this->activateBrowser($browser);
        $browser->resize(1440, 900)->visit('/login');
        $this->ready($browser, 'login-button');
        $browser->type('username', $actor->username)->assertInputValue('username', $actor->username)
            ->type('password', 'password')->assertInputValue('password', 'password')->click('@login-button')->waitForLocation('/crm/dashboard');
        $this->ready($browser, 'dashboard-shell');
    }

    private function nativeInput(Browser $browser, string $selector, string $value): void
    {
        $this->nativeClick($browser, $selector);
        $css = json_encode(str_starts_with($selector, '@') ? '[dusk="'.substr($selector, 1).'"]' : $selector, JSON_THROW_ON_ERROR);
        $browser->waitUntil('document.activeElement === document.querySelector('.$css.')');
        $platform = strtolower((string) $browser->driver->getCapabilities()->getCapability('platformName'));
        // Element SendKeys can return without any keyboard event in pinned CfT
        // despite the correct focused, enabled node. Use the W3C keyboard input
        // source throughout; every key is released, with no DOM value mutation.
        $modifier = str_contains($platform, 'mac') ? WebDriverKeys::META : WebDriverKeys::CONTROL;
        $keys = [
            ['type' => 'keyDown', 'value' => $modifier],
            ['type' => 'keyDown', 'value' => 'a'],
            ['type' => 'keyUp', 'value' => 'a'],
            ['type' => 'keyUp', 'value' => $modifier],
            ['type' => 'keyDown', 'value' => WebDriverKeys::BACKSPACE],
            ['type' => 'keyUp', 'value' => WebDriverKeys::BACKSPACE],
        ];
        foreach (mb_str_split($value) as $character) {
            $keys[] = ['type' => 'keyDown', 'value' => $character];
            $keys[] = ['type' => 'keyUp', 'value' => $character];
        }
        $browser->driver->execute(DriverCommand::ACTIONS, ['actions' => [
            ['type' => 'key', 'id' => 'b17-native-keyboard', 'actions' => $keys],
        ]]);
        $browser->assertInputValue($selector, $value);
        if (getenv('DUSK_INPUT_DIAGNOSTICS')) {
            $this->assertTrue($browser->script('const diagnostic = window.__crmInputDiagnostics(); return diagnostic.events.some(e => e.kind === "event" && e.type === "input" && e.trusted && e.target?.node === diagnostic.active?.node);')[0]);
        }
    }

    private function reviewAndPost(Browser $browser, string $button): void
    {
        $browser->waitForLivewire(fn (Browser $page) => $page->click($button))->waitFor('@cash-command-confirm')
            ->waitForLivewire(fn (Browser $page) => $page->click('@cash-command-confirm'))->waitFor('@cash-command-result');
    }

    /** @return array<string,mixed> */
    private function commandState(Browser $browser): array
    {
        return $browser->script(<<<'JS'
            const root = document.querySelector('[dusk="cash-remittance-decision"]');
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
}
