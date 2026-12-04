<?php

namespace Tests\Browser\Core;

use App\Models\AuditLog;
use App\Models\LotCostVersion;
use App\Models\NotificationEvent;
use App\Models\NotificationInbox;
use App\Models\Permission;
use App\Models\ReportExport;
use App\Models\Site;
use App\Modules\Inventory\Actions\ChangeStockCondition;
use App\Modules\Inventory\Notifications\CostReminderSourceResolver;
use App\Modules\Inventory\Notifications\LotCostReminders;
use App\Modules\Notifications\Actions\DispatchNotificationEvent;
use App\Modules\Sales\Actions\PostSale;
use App\Modules\Sales\Actions\PreviewSale;
use App\Support\Clock\Clock;
use Facebook\WebDriver\Chrome\ChromeDevToolsDriver;
use Illuminate\Support\Facades\Queue;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Support\SalesBrowserTestCase;

#[Group('crm-core')]
#[Group('crm-b11')]
class CostsReportsInboxTest extends SalesBrowserTestCase
{
    protected function openingCostDueDate(): ?string
    {
        return app(Clock::class)->now()->setTimezone(new \DateTimeZone('Asia/Ho_Chi_Minh'))->modify('-1 day')->format('Y-m-d');
    }

    public function test_exhausted_pending_lot_receives_price_and_reports_and_csv_obey_current_rights_on_desktop_and_tablet(): void
    {
        $input = ['site_id' => $this->site->id, 'expected_shift_id' => $this->shiftId, 'sale_kind' => 'RETAIL', 'customer_id' => null,
            'groups' => [['product_id' => $this->product->id, 'total_qty' => '8', 'unit_price' => '15000']]];
        $input['preview_token'] = app(PreviewSale::class)->handle($this->actor, $input)['preview_token'];
        app(PostSale::class)->handle($this->actor, 'web-cost-exhausted-sale', $input);
        app(ChangeStockCondition::class)->handle($this->actor, 'web-cost-hold-three', ['site_id' => $this->site->id,
            'expected_shift_id' => $this->shiftId, 'from_condition' => 'SELLABLE', 'to_condition' => 'HOLD',
            'reason' => 'Tạm giữ ba kg để kiểm tra báo cáo', 'lines' => [['lot_id' => $this->lots[1]->id, 'qty' => '3']]]);
        $emptySite = Site::factory()->create(['id' => '00000000-0000-4000-8000-00000000000a', 'code' => 'WEB-EMPTY', 'name' => 'Điểm chưa có lô chờ giá']);
        $this->actor->sites()->attach($emptySite);
        Queue::fake();
        app(LotCostReminders::class)->run();
        $event = NotificationEvent::query()->where('type', CostReminderSourceResolver::TYPE)->sole();
        app(DispatchNotificationEvent::class)->dispatch($event->id);
        $inbox = NotificationInbox::query()->where('event_id', $event->id)->where('user_id', $this->actor->id)->sole();
        $this->browse(function (Browser $browser) use ($inbox, $emptySite): void {
            $this->activateBrowser($browser);
            $browser->resize(1280, 900)->visit('/login');
            $this->ready($browser, 'login-button');
            $browser->type('username', $this->actor->username)->type('password', 'password')->press('@login-button')->waitForLocation('/crm/dashboard');
            $this->selectWorkingSite($browser, $emptySite);
            $browser->visit('/crm/notifications')->waitFor('@notification-inbox')->assertSee('Lô chờ bổ sung giá nhập')
                ->click('a[href="'.route('crm.notifications.show', $inbox->id).'"]')->waitFor('@notification-detail')->assertSee('Lô chờ bổ sung giá nhập')
                ->clickLink('Mở chứng từ nguồn')->waitForLocation('/crm/lot-costs');
            $this->ready($browser, 'lot-costs');
            $browser->assertPresent('@cost-site-mismatch')->assertSeeIn('@cost-site-mismatch', $this->site->code)
                ->assertQueryStringHas('site_id', $this->site->id)->screenshot('B11-cost-reminder-target-desktop');
            $this->selectWorkingSite($browser, $this->site);
            $browser->visit('/crm/lot-costs?site_id='.$this->site->id);
            $this->ready($browser, 'lot-costs');
            $browser->waitUntilMissing('@cost-site-mismatch')->assertMissing('@cost-site-mismatch');
            $browser->waitForLivewire(fn (Browser $page) => $page->type('@cost-search', 'WEB-FIFO-A'))->waitForText('WEB-FIFO-A')
                ->assertSee('Tồn 0.000 kg')->screenshot('B11-cost-entry-desktop')
                ->type('@cost-price-0', '10000')->type('@cost-reason-0', 'Giá nhập nhà cung cấp xác nhận sau hai ngày')
                ->waitUntil("!document.querySelector('[dusk=cost-review]').disabled")
                ->waitForLivewire(fn (Browser $page) => $page->press('@cost-review'))
                ->waitFor('@cost-review-summary')->assertSee('10.000')->assertSee('toàn bộ lô');
            $this->assertSame(0, LotCostVersion::query()->count());
            $browser->waitForLivewire(fn (Browser $page) => $page->press('@cost-save'))->waitFor('@cost-outcomes')->assertSee('Đã lưu giá');
            $this->assertSame('10000.0000', LotCostVersion::query()->sole()->unit_cost);
            $browser->visit('/crm/lot-costs/'.$this->lots[0]->id.'?site_id='.$this->site->id)->waitFor('@lot-cost-history')
                ->assertSee('10.000')->assertSee('Giá nhập nhà cung cấp xác nhận sau hai ngày')->screenshot('B11-cost-history-desktop');
            $browser->visit('/crm/reports/stock');
            $this->ready($browser, 'report-page');
            $browser->select('@report-lot', $this->lots[1]->id)->assertSelected('@report-lot', $this->lots[1]->id)
                ->keys('@report-lot', '{escape}', '{tab}')->select('@report-condition', 'HOLD')
                ->assertSelected('@report-condition', 'HOLD')->keys('@report-condition', '{escape}', '{tab}')
                ->waitForLivewire(fn (Browser $page) => $page->press('@report-apply'));
            $this->assertMetric($browser, 'Tổng tồn (kg)', '3.000');
            $this->assertViewportWidth($browser);
            $browser->assertSeeIn('@report-result', '3.000')->screenshot('B11-stock-lot-hold-desktop');
            $browser->select('@report-condition', 'SELLABLE')->assertSelected('@report-condition', 'SELLABLE')
                ->keys('@report-condition', '{escape}', '{tab}')
                ->waitForLivewire(fn (Browser $page) => $page->press('@report-apply'));
            $this->assertMetric($browser, 'Tổng tồn (kg)', '27.000');
            $browser->resize(768, 1024)->assertSeeIn('@report-result', '27.000')->screenshot('B11-stock-lot-sellable-tablet')->resize(1280, 900);
            $browser->visit('/crm/reports/sales');
            $this->ready($browser, 'report-page');
            $browser->waitFor('@report-result')->assertSee('120.000')->assertSee('80.000')->assertSee('40.000')->assertSeeIn('@report-orders', '1')
                ->waitForLivewire(fn (Browser $page) => $page->press('@report-export-prepare'))->waitFor('@report-export');
            $this->assertSame(0, ReportExport::query()->count());
            $browser->waitForLivewire(fn (Browser $page) => $page->press('@report-export'))->waitFor('@report-download')->assertSee('Đã lưu bản CSV')
                ->screenshot('B11-sales-report-desktop')->resize(768, 1024)->assertPresent('@report-download')->screenshot('B11-sales-report-tablet');
            $this->assertViewportWidth($browser);
            $this->assertSame(1, ReportExport::query()->count());
            $this->assertSame('120000', ReportExport::query()->sole()->result_snapshot['summary']['net_sales_amount']);
            $this->assertReportViewports($browser);
            $browser->resize(1280, 900)->visit('/crm/audit')->waitFor('@audit-page');
            $this->ready($browser, 'audit-page');
            $auditId = AuditLog::query()->where('operation', 'inventory.lot-cost.post')->where('action', 'inventory.lot-cost.post')->sole()->getKey();
            $browser->type('@audit-operation', 'inventory.lot-cost.post')->waitForLivewire(fn (Browser $page) => $page->press('@audit-filter'))
                ->click('a[href="'.route('crm.audit.show', $auditId).'"]')->waitForLocation('/crm/audit/'.$auditId)->waitForText('Trước thao tác')
                ->assertSee('10000.0000')->screenshot('B11-cost-audit-desktop');
            $browser->resize(768, 1024)->visit('/crm/reports/sales')->waitFor('@report-result');
            $this->actor->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'costs.view')->sole()->id);
            $browser->refresh()->waitFor('@report-result')->assertSee('Cần quyền xem giá')->assertDontSee('Giá vốn bán ròng')
                ->assertDontSee('Lãi gộp bán hàng')->assertSee('120.000')->screenshot('B11-sales-report-revoked-tablet');
        });
    }

    private function assertReportViewports(Browser $browser): void
    {
        $viewports = [[1440, 900], [1280, 800], [768, 1024]];
        foreach ($viewports as [$width, $height]) {
            $this->assertViewport($browser, $width, $height);
            $browser->scrollIntoView('@report-page')->assertVisible('@report-period')->assertVisible('@report-lot')
                ->assertVisible('@report-apply')->assertPresent('@report-download')
                ->screenshot('B12-WEB08-sales-controls-'.$width.'x'.$height);
            $this->scrollVisible($browser, '[dusk="report-orders"]');
            $browser->assertSeeIn('@report-orders', '1')->assertSeeIn('@report-result', '120.000')
                ->assertSeeIn('@report-result', '80.000')->assertSeeIn('@report-result', '40.000');
        }

        $browser->visit('/crm/reports/dashboard');
        $this->ready($browser, 'dashboard-charts');
        foreach ($viewports as [$width, $height]) {
            $this->assertViewport($browser, $width, $height);
            $browser->assertSeeIn('@dashboard-orders', '1')->assertSeeIn('@dashboard-stock-chart', '30,000')
                ->assertSeeIn('@dashboard-stock-chart', '27,000')->assertSeeIn('@dashboard-stock-chart', '3,000')
                ->assertPresent('.crm-chart-column[aria-label$=": 120.000 đồng"]');
            $this->scrollVisible($browser, 'section[aria-labelledby="dashboard-revenue-heading"]');
            $browser->assertVisible('.crm-column-fill')->screenshot('B12-WEB08-dashboard-chart-'.$width.'x'.$height);
            $this->scrollVisible($browser, '[dusk="dashboard-stock-chart"]');
            $browser->assertVisible('@dashboard-stock-chart');
            if ($width === 768) {
                $browser->screenshot('B12-WEB08-dashboard-stock-chart-'.$width.'x'.$height);
            }
        }
    }

    private function assertViewport(Browser $browser, int $width, int $height): void
    {
        (new ChromeDevToolsDriver($browser->driver))->execute('Emulation.setDeviceMetricsOverride', [
            'width' => $width, 'height' => $height, 'deviceScaleFactor' => 1, 'mobile' => false,
        ]);
        $browser->waitUntil('window.innerWidth === '.$width.' && window.innerHeight === '.$height);
        $this->assertSame([$width, $height], $browser->script('return [window.innerWidth, window.innerHeight];')[0]);
        $this->assertViewportWidth($browser);
    }

    private function scrollVisible(Browser $browser, string $selector): void
    {
        $selected = json_encode($selector, JSON_THROW_ON_ERROR);
        $browser->script('document.querySelector('.$selected.').scrollIntoView({block: "center", behavior: "instant"});');
        $browser->waitUntil(<<<JS
            (() => {
                const target = document.querySelector({$selected});
                const rect = target.getBoundingClientRect();
                const header = document.querySelector('.crm-topbar');
                const headerBox = header?.getBoundingClientRect();
                const top = headerBox && headerBox.width > 0 && headerBox.height > 0
                    ? Math.max(0, headerBox.bottom) : 0;
                return rect.width > 0 && rect.height > 0 && rect.top >= top && rect.bottom <= innerHeight
                    && rect.left >= 0 && rect.right <= document.documentElement.clientWidth + 1;
            })()
            JS);
        $this->assertTrue($browser->script(<<<JS
            const rect = document.querySelector({$selected}).getBoundingClientRect();
            return rect.top >= 0 && rect.bottom <= innerHeight && rect.left >= 0
                && rect.right <= document.documentElement.clientWidth + 1;
            JS)[0], 'Report metric or chart must be inside the actual viewport before it is checked or captured.');
    }

    private function selectWorkingSite(Browser $browser, Site $site): void
    {
        $this->ready($browser, 'site-switcher');
        $browser->select('@site-select', $site->id)->assertSelected('@site-select', $site->id)->keys('@site-select', '{escape}', '{tab}');
        $expected = json_encode($site->id, JSON_THROW_ON_ERROR);
        $browser->waitUntil('window.Livewire.find(document.querySelector(\'[dusk="site-switcher"]\').getAttribute(\'wire:id\')).siteId === '.$expected);
        $browser->waitForLivewire(fn (Browser $page) => $page->click('@site-confirm')->waitForDialog()->acceptDialog());
        $browser->waitFor('@site-switcher')->assertSelected('@site-select', $site->id);
    }

    private function assertMetric(Browser $browser, string $label, string $value): void
    {
        $labelJson = json_encode($label, JSON_THROW_ON_ERROR);
        $valueJson = json_encode($value, JSON_THROW_ON_ERROR);
        $browser->waitUntil(<<<JS
            (() => {
                const label = Array.from(document.querySelectorAll('[dusk="report-result"] dt')).find(node => node.textContent.trim() === {$labelJson});
                return label && label.nextElementSibling.textContent.trim() === {$valueJson};
            })()
            JS);
        $this->assertTrue($browser->script(<<<JS
            return Array.from(document.querySelectorAll('[dusk="report-result"] dt'))
                .some(node => node.textContent.trim() === {$labelJson} && node.nextElementSibling.textContent.trim() === {$valueJson});
            JS)[0]);
    }

    private function assertViewportWidth(Browser $browser): void
    {
        $this->assertTrue($browser->script(<<<'JS'
            const root = document.querySelector('[dusk="report-page"]');
            const rect = root.getBoundingClientRect();
            return document.documentElement.scrollWidth <= document.documentElement.clientWidth + 1
                && rect.left >= 0 && rect.right <= document.documentElement.clientWidth + 1;
            JS)[0], 'Report layout must fit the desktop or tablet viewport without page overflow.');
    }
}
