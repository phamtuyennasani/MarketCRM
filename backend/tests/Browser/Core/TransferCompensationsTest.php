<?php

namespace Tests\Browser\Core;

use App\Models\InventoryAdjustmentLine;
use App\Models\Lot;
use App\Models\Product;
use App\Models\Reason;
use App\Models\Role;
use App\Models\Shift;
use App\Models\ShiftCloseSnapshot;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\StockCount;
use App\Models\StockEvent;
use App\Models\Transfer;
use App\Models\TransferCompensation;
use App\Models\TransferCompensationConfirmation;
use App\Models\TransferCompensationPosting;
use App\Models\TransferDiscrepancy;
use App\Models\User;
use App\Modules\Inventory\Actions\ApproveStockCount;
use App\Modules\Inventory\Actions\BeginStockCount;
use App\Modules\Inventory\Actions\CancelStockCount;
use App\Modules\Inventory\Actions\PostOpeningBalance;
use App\Modules\Inventory\Actions\SaveOpeningBalance;
use App\Modules\Inventory\Actions\SaveStockCount;
use App\Modules\Inventory\Actions\SubmitStockCount;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CloseShift;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use App\Modules\Shifts\Actions\OpenShift;
use App\Modules\Transfers\Actions\CreateTransfer;
use App\Modules\Transfers\Actions\DispatchTransfer;
use App\Modules\Transfers\Actions\PreviewDispatch;
use App\Modules\Transfers\Actions\PreviewTransferReceipt;
use App\Modules\Transfers\Actions\ReceiveTransfer;
use App\Modules\Transfers\Services\TransferLineState;
use App\Support\Clock\BusinessCalendar;
use App\Support\Clock\Clock;
use Carbon\CarbonImmutable;
use Database\Seeders\PermissionSeeder;
use Illuminate\Support\Facades\Artisan;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\DuskTestCase;

#[Group('crm-core')]
#[Group('crm-b10')]
#[Group('crm-b10-compensation')]
class TransferCompensationsTest extends DuskTestCase
{
    private Site $source;

    private Site $destination;

    private User $administrator;

    private User $sourceOperator;

    private User $destinationOperator;

    private Lot $lot;

    private Transfer $transfer;

    private string $sourceShift;

    private string $originalSourceShift;

    private InventoryAdjustmentLine $correction;

    private ShiftCloseSnapshot $originalSnapshot;

    protected function setUp(): void
    {
        static::closeAll();
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        $this->source = Site::factory()->create(['code' => 'WEB-COMP-SOURCE', 'name' => 'Nguồn đối soát 21/20']);
        $this->destination = Site::factory()->create(['code' => 'WEB-COMP-DEST', 'name' => 'Đích giữ hàng nhận thừa']);
        $this->administrator = $this->operator($this->source, 'Quản lý chuẩn bị fixture đối soát');
        $this->administrator->sites()->attach($this->destination);
        $product = Product::factory()->create(['code' => 'WEB-COMP-VEG', 'name' => 'Su su đối soát']);
        $clock = app(Clock::class);
        foreach ([[$this->source, '21'], [$this->destination, '0']] as [$site, $qty]) {
            $opening = app(SaveOpeningBalance::class)->handle($this->administrator, 'web-comp-opening-'.$site->id, [
                'site_id' => $site->id, 'code' => 'WEB-COMP-'.$site->code, 'count_confirmed' => true, 'counted_total_qty' => $qty,
                'opening_at' => $clock->now()->modify('-1 minute')->format('Y-m-d\TH:i:s.u\Z'),
                'lines' => $qty === '0' ? [] : [['lot_code' => 'WEB-COMP-LOT', 'product_id' => $product->id, 'condition' => 'SELLABLE',
                    'qty' => $qty, 'origin_received_at' => $clock->now()->modify('-1 day')->format('Y-m-d\TH:i:s.u\Z')]],
            ]);
            app(PostOpeningBalance::class)->handle($this->administrator, 'web-comp-post-opening-'.$site->id, ['opening_balance_id' => $opening['document_id'], 'version' => 1]);
        }
        $this->lot = Lot::query()->sole();
        $today = CarbonImmutable::parse(app(BusinessCalendar::class)->today());
        $period = $this->activatePeriod($today, 'original');
        $this->sourceShift = app(OpenShift::class)->handle($this->administrator, 'web-comp-source-open', [
            'site_id' => $this->source->id, 'business_period_id' => $period,
        ])['document_id'];
        $destinationShift = app(OpenShift::class)->handle($this->administrator, 'web-comp-destination-open', [
            'site_id' => $this->destination->id, 'business_period_id' => $period,
        ])['document_id'];
        $created = app(CreateTransfer::class)->handle($this->administrator, 'web-comp-transfer-create', [
            'source_site_id' => $this->source->id, 'destination_site_id' => $this->destination->id,
            'lines' => [['lot_id' => $this->lot->id, 'qty' => '20']],
        ]);
        $this->transfer = Transfer::query()->findOrFail($created['document_id']);
        $dispatch = ['version' => $this->transfer->version, 'expected_shift_id' => $this->sourceShift];
        $dispatch['preview_token'] = app(PreviewDispatch::class)->handle($this->administrator, $this->transfer->id, $dispatch)['preview_token'];
        app(DispatchTransfer::class)->handle($this->administrator, $this->transfer->id, 'web-comp-dispatch', $dispatch);
        $this->transfer->refresh();
        $receive = ['version' => $this->transfer->version, 'expected_shift_id' => $destinationShift, 'receipt_ref' => 'web-physical-21',
            'inspection_completed' => true, 'notes' => 'Đích kiểm xong, ghi20 và giữ riêng1kg cần đối soát.',
            'lines' => [['transfer_line_id' => $this->transfer->lines()->sole()->id, 'declared_qty' => '21',
                'allocations' => [['condition' => 'SELLABLE', 'qty' => '20']], 'observed_location' => 'Khu hàng nhận thừa chưa ghi sổ',
                'reason' => 'Nguồn thực gửi21 nhưng phiếu xuất chỉ ghi20.']]];
        $receive['preview_token'] = app(PreviewTransferReceipt::class)->handle($this->administrator, $this->transfer->id, $receive)['preview_token'];
        app(ReceiveTransfer::class)->handle($this->administrator, $this->transfer->id, 'web-comp-receive20', $receive);
        $this->transfer->refresh();
        $this->closeOriginalCount();
        $nextPeriod = $this->activatePeriod($today->addDay(), 'next');
        $this->sourceShift = app(OpenShift::class)->handle($this->administrator, 'web-comp-source-next-open', [
            'site_id' => $this->source->id, 'business_period_id' => $nextPeriod,
        ])['document_id'];
        $this->sourceOperator = $this->operator($this->source, 'Nguồn xác minh điều chỉnh thiếu');
        $this->destinationOperator = $this->operator($this->destination, 'Đích xác minh hàng nhận thừa');
    }

    public function test_web07_two_native_actors_post_the_count_chain_and_follow_child_documents_and_the_unchanged_close_report(): void
    {
        $snapshot = $this->originalSnapshot->fresh()->getRawOriginal();
        $lot = $this->lot->fresh()->getRawOriginal();
        $this->browse(function (Browser $destinationBrowser, Browser $sourceBrowser): void {
            $case = $this->createInBrowser($destinationBrowser);
            $this->loginAt($sourceBrowser, $this->sourceOperator, $this->source);
            $this->confirmInBrowser($sourceBrowser, $case, 'Nguồn xác minh điều chỉnh thiếu1kg đã ghi do hàng gửi thêm thiếu chứng từ.');
            $this->confirmInBrowser($destinationBrowser, $case, 'Đích xác minh1kg cùng lô đang giữ riêng, chưa được ghi tăng tồn.');
            $events = StockEvent::count();
            $this->applyInBrowser($destinationBrowser, $case);
            $destinationBrowser->assertSeeIn('@compensation-status', 'Đã ghi toàn bộ chứng từ')
                ->assertSeeIn('@compensation-unresolved', '0.000 kg')->screenshot('B10-compensation-posted-desktop');
            $this->assertSame($events + 3, StockEvent::count());
            $this->assertSame('0.000', $this->qty($this->source));
            $this->assertSame('21.000', $this->qty($this->destination));
            $posting = TransferCompensationPosting::query()->where('stage', 'SUPPLEMENT_RECEIPT')->sole();
            $destinationBrowser->click('@compensation-posting-SUPPLEMENT_RECEIPT')->waitFor('@compensation-posting-show')
                ->assertSee($posting->code)->assertSee($this->lot->lot_code)->resize(768, 1024);
            $this->ready($destinationBrowser, 'compensation-posting-show');
            $this->assertNoHorizontalOverflow($destinationBrowser);
            $destinationBrowser->screenshot('B10-compensation-receipt-tablet');
            $this->activateBrowser($sourceBrowser);
            $sourceBrowser->visit($this->path($case));
            $this->ready($sourceBrowser, 'compensation-show');
            $sourceBrowser->clickLink('Mở biên bản chốt ca gốc')->waitFor('@shift-close-report')
                ->assertSeeIn('@close-actual_total_qty', '0.000 kg')->assertSeeIn('@close-adjustment_total_qty', '-1.000 kg')
                ->screenshot('B10-compensation-original-close-desktop');
        });
        $this->assertSame($snapshot, $this->originalSnapshot->fresh()->getRawOriginal());
        $this->assertSame($lot, $this->lot->fresh()->getRawOriginal());
        $this->assertSame('COMPLETED', app(TransferLineState::class)->read($this->transfer->fresh())['derived_status']);
        $this->assertSame(0, Artisan::call('crm:reconcile-inventory'));
    }

    public function test_web07_counting_waits_without_a_half_chain_and_continues_after_count_cancel_without_reconfirming_unchanged_facts(): void
    {
        $this->browse(function (Browser $destinationBrowser, Browser $sourceBrowser): void {
            $case = $this->createInBrowser($destinationBrowser);
            $this->loginAt($sourceBrowser, $this->sourceOperator, $this->source);
            $this->confirmInBrowser($sourceBrowser, $case, 'Nguồn xác minh đủ căn cứ bù điều chỉnh đã chốt.');
            $this->confirmInBrowser($destinationBrowser, $case, 'Đích xác minh đủ hàng nhận thừa cùng lô.');
            $count = app(BeginStockCount::class)->handle($this->administrator, 'web-comp-current-count', [
                'site_id' => $this->source->id, 'expected_shift_id' => $this->sourceShift,
                'version' => Shift::query()->findOrFail($this->sourceShift)->version,
            ]);
            $events = StockEvent::count();
            $this->applyInBrowser($destinationBrowser, $case);
            $destinationBrowser->assertSeeIn('@compensation-status', 'Đang chờ xử lý')->assertPresent('@compensation-waiting')
                ->assertSee($this->source->name)->screenshot('B10-compensation-wait-counting-desktop');
            $this->assertSame($events, StockEvent::count());
            $this->assertSame(0, TransferCompensationPosting::count());
            $document = StockCount::query()->findOrFail($count['document_id']);
            app(CancelStockCount::class)->handle($this->administrator, $document->id, 'web-comp-cancel-current-count', ['version' => $document->version]);
            $destinationBrowser->waitForLivewire(fn (Browser $page) => $page->click('@compensation-refresh'))
                ->assertSeeIn('@compensation-status', 'Đủ điều kiện, chờ xác nhận ghi sổ');
            $this->assertSame($events, StockEvent::count());
            $this->assertSame(2, TransferCompensationConfirmation::count());
            $this->applyInBrowser($destinationBrowser, $case);
            $destinationBrowser->assertSeeIn('@compensation-status', 'Đã ghi toàn bộ chứng từ')->resize(768, 1024);
            $this->ready($destinationBrowser, 'compensation-show');
            $destinationBrowser->screenshot('B10-compensation-resumed-tablet');
        });
        $this->assertSame('21.000', $this->qty($this->destination));
        $this->assertSame(0, Artisan::call('crm:reconcile-inventory'));
    }

    public function test_web07_revoked_source_confirmation_waits_until_a_current_source_actor_confirms_again(): void
    {
        $this->browse(function (Browser $destinationBrowser, Browser $sourceBrowser): void {
            $case = $this->createInBrowser($destinationBrowser);
            $this->loginAt($sourceBrowser, $this->sourceOperator, $this->source);
            $this->confirmInBrowser($sourceBrowser, $case, 'Nguồn xác minh căn cứ trước khi thay người phụ trách.');
            $oldConfirmation = TransferCompensationConfirmation::query()->where('endpoint', 'SOURCE')->sole();
            $this->confirmInBrowser($destinationBrowser, $case, 'Đích giữ nguyên xác nhận hàng nhận thừa.');
            $this->activateBrowser($sourceBrowser);
            $sourceBrowser->click('@account-menu')->waitFor('@logout-button')->press('@logout-button')->waitForLocation('/login');
            $this->sourceOperator->sites()->detach($this->source);
            $events = StockEvent::count();
            $this->applyInBrowser($destinationBrowser, $case);
            $destinationBrowser->assertSeeIn('@compensation-status', 'Đang chờ xử lý')->assertPresent('@compensation-waiting');
            $this->assertSame(0, TransferCompensationPosting::count());
            $this->assertSame($events, StockEvent::count());
            $replacement = $this->operator($this->source, 'Nguồn xác minh thay thế');
            $this->loginAt($sourceBrowser, $replacement, $this->source);
            $this->confirmInBrowser($sourceBrowser, $case, 'Người phụ trách mới kiểm tra lại đúng căn cứ tại nguồn.');
            $this->assertSame(3, TransferCompensationConfirmation::count());
            $this->applyInBrowser($destinationBrowser, $case);
            $destinationBrowser->assertSeeIn('@compensation-status', 'Đã ghi toàn bộ chứng từ')
                ->screenshot('B10-compensation-reconfirmed-desktop');
            $this->assertSame(0, TransferCompensationPosting::query()->where('source_confirmation_id', $oldConfirmation->id)->count());
            $this->assertSame(2, TransferCompensationPosting::query()->where('posted_by', $replacement->id)->count());
        });
        $this->assertSame('21.000', $this->qty($this->destination));
        $this->assertSame(0, Artisan::call('crm:reconcile-inventory'));
    }

    private function closeOriginalCount(): void
    {
        $this->originalSourceShift = $this->sourceShift;
        $count = app(BeginStockCount::class)->handle($this->administrator, 'web-comp-original-count', [
            'site_id' => $this->source->id, 'expected_shift_id' => $this->sourceShift,
            'version' => Shift::query()->findOrFail($this->sourceShift)->version,
        ]);
        $document = StockCount::query()->findOrFail($count['document_id']);
        $reason = Reason::factory()->create(['type' => 'ADJUSTMENT']);
        $wasteReason = Reason::factory()->create(['type' => 'WASTE']);
        $rows = $document->lines()->orderBy('line_no')->get()->map(fn ($line): array => ['id' => $line->id, 'actual_qty' => '0',
            'new_waste_qty' => '0', 'adjustment_reason_id' => $reason->id, 'waste_reason_id' => $wasteReason->id])->all();
        app(SaveStockCount::class)->handle($this->administrator, $document->id, 'web-comp-save-original-count', ['version' => $document->version, 'lines' => $rows]);
        app(SubmitStockCount::class)->handle($this->administrator, $document->id, 'web-comp-submit-original-count', ['version' => $document->fresh()->version]);
        app(ApproveStockCount::class)->handle($this->administrator, $document->id, 'web-comp-approve-original-count', ['version' => $document->fresh()->version]);
        app(CloseShift::class)->handle($this->administrator, $this->sourceShift, 'web-comp-close-original', [
            'stock_count_id' => $document->id, 'stock_count_version' => $document->fresh()->version,
            'version' => Shift::query()->findOrFail($this->sourceShift)->version,
        ]);
        $this->correction = InventoryAdjustmentLine::query()->where('site_id', $this->source->id)->where('lot_id', $this->lot->id)->sole();
        $this->originalSnapshot = ShiftCloseSnapshot::query()->where('shift_id', $this->sourceShift)->sole();
    }

    private function activatePeriod(CarbonImmutable $date, string $key): string
    {
        $period = app(CreateBusinessPeriod::class)->handle($this->administrator, 'web-comp-period-'.$key, [
            'start_date' => $date->format('Y-m-d'), 'end_date' => $date->addDay()->format('Y-m-d'),
        ]);
        app(ActivateBusinessPeriod::class)->handle($this->administrator, 'web-comp-activate-'.$key, ['business_period_id' => $period['document_id'], 'version' => 1]);

        return $period['document_id'];
    }

    private function operator(Site $site, string $name): User
    {
        $operator = User::factory()->create(['name' => $name]);
        $operator->roles()->attach(Role::query()->where('code', 'manager')->sole());
        $operator->sites()->attach($site);

        return $operator;
    }

    private function createInBrowser(Browser $browser): TransferCompensation
    {
        $this->loginAt($browser, $this->destinationOperator, $this->destination);
        $browser->visit('/crm/transfers/'.$this->transfer->id.'/compensations/create');
        $this->ready($browser, 'compensation-form');
        $browser->waitForLivewire(fn (Browser $page) => $page->select('@compensation-discrepancy', TransferDiscrepancy::query()->sole()->id)
            ->keys('@compensation-discrepancy', '{escape}', '{tab}'));
        $this->ready($browser, 'compensation-form');
        $browser->select('@compensation-correction', $this->correction->id)->assertSelected('@compensation-correction', $this->correction->id)
            ->keys('@compensation-correction', '{escape}', '{tab}')->click('@compensation-qty-input')
            ->waitUntil('document.activeElement === document.querySelector(\'[dusk="compensation-qty-input"]\')')
            ->type('@compensation-qty-input', '1')->assertInputValue('@compensation-qty-input', '1')
            ->type('@compensation-reason', 'Hai đầu đối soát21/20kg, liên kết điều chỉnh kiểm kê gốc.')
            ->assertInputValue('@compensation-reason', 'Hai đầu đối soát21/20kg, liên kết điều chỉnh kiểm kê gốc.');
        $events = StockEvent::count();
        $this->postReviewed($browser);
        $this->assertSame($events, StockEvent::count());
        $this->assertSame('0.000', $this->qty($this->source));
        $this->assertSame('20.000', $this->qty($this->destination));

        return TransferCompensation::query()->sole();
    }

    private function confirmInBrowser(Browser $browser, TransferCompensation $case, string $proof): void
    {
        $this->activateBrowser($browser);
        $browser->visit($this->path($case));
        $this->ready($browser, 'compensation-show');
        $browser->click('@compensation-confirm-basis')->waitFor('@compensation-form');
        $this->ready($browser, 'compensation-form');
        $browser->type('@compensation-proof', $proof)->assertInputValue('@compensation-proof', $proof);
        $this->postReviewed($browser);
    }

    private function applyInBrowser(Browser $browser, TransferCompensation $case): void
    {
        $this->activateBrowser($browser);
        $browser->visit($this->path($case));
        $this->ready($browser, 'compensation-show');
        $browser->click('@compensation-apply')->waitFor('@compensation-form');
        $this->postReviewed($browser);
    }

    private function postReviewed(Browser $browser): void
    {
        $this->ready($browser, 'compensation-form');
        $browser->waitForLivewire(fn (Browser $page) => $page->click('@compensation-review'))->waitFor('@compensation-post');
        $this->ready($browser, 'compensation-form');
        $browser->click('@compensation-post')->waitFor('@compensation-show');
        $this->ready($browser, 'compensation-show');
    }

    private function loginAt(Browser $browser, User $actor, Site $site): void
    {
        $this->activateBrowser($browser);
        $browser->resize(1280, 900)->visit('/login');
        $this->ready($browser, 'login-button');
        $browser->type('username', $actor->username)->assertInputValue('username', $actor->username)->type('password', 'password')
            ->assertInputValue('password', 'password')->click('@login-button')->waitForLocation('/crm/dashboard');
        $this->ready($browser, 'site-switcher');
        $browser->select('@site-select', $site->id);
        $this->exitNativeSelect($browser);
        $id = json_encode($site->id, JSON_THROW_ON_ERROR);
        $browser->waitUntil('window.Livewire.find(document.querySelector(\'[dusk="site-switcher"]\').getAttribute(\'wire:id\')).siteId === '.$id);
        $browser->waitForNavigate(function (Browser $page): void {
            $this->nativeClick($page, '@site-confirm');
            $page->waitForDialog()->acceptDialog();
        });
        $this->ready($browser, 'site-switcher');
        $browser->assertSelected('@site-select', $site->id);
    }

    private function ready(Browser $browser, string $dusk): void
    {
        $browser->waitFor('@'.$dusk)->waitForLivewireToLoad()
            ->waitUntil("performance.getEntriesByType('paint').some(entry => entry.name === 'first-contentful-paint')");
        $selector = json_encode('[dusk="'.$dusk.'"]', JSON_THROW_ON_ERROR);
        $browser->waitUntil(<<<JS
            (() => {
                const element = document.querySelector({$selector});
                if (!element || !window.Livewire) return false;
                const root = element.closest('[wire\\\\:id]');
                if (root && !window.Livewire.find(root.getAttribute('wire:id'))) return false;
                return Array.from(element.querySelectorAll('input,select,textarea'))
                    .filter(input => input.type !== 'file' && !input.disabled && !input.closest('[inert]')
                        && input.getAttributeNames().some(name => name.startsWith('wire:model')))
                    .every(input => !!input._x_model);
            })()
            JS);
        $this->activateBrowser($browser);
        $browser->driver->executeAsyncScript('const done = arguments[arguments.length - 1]; requestAnimationFrame(() => requestAnimationFrame(done));');
    }

    private function assertNoHorizontalOverflow(Browser $browser): void
    {
        $this->assertTrue((bool) $browser->script('return document.documentElement.scrollWidth <= innerWidth;')[0]);
    }

    private function path(TransferCompensation $case): string
    {
        return '/crm/transfers/'.$this->transfer->id.'/compensations/'.$case->id;
    }

    private function qty(Site $site): string
    {
        return StockBalance::query()->where('lot_id', $this->lot->id)->where('condition', 'SELLABLE')
            ->whereHas('location', fn ($query) => $query->where('type', 'SITE')->where('site_id', $site->id))->value('qty') ?? '0.000';
    }
}
