<?php

namespace Tests\Browser\Core;

use App\Models\Sale;
use App\Models\Shift;
use App\Models\StockCount;
use App\Modules\Inventory\Actions\BeginStockCount;
use App\Modules\Inventory\Actions\SaveStockCount;
use App\Modules\Inventory\Actions\SubmitStockCount;
use App\Modules\Sales\Actions\PostSale;
use App\Modules\Sales\Actions\PreviewSale;
use Facebook\WebDriver\Chrome\ChromeDevToolsDriver;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Support\SalesBrowserTestCase;

#[Group('crm-core')]
class OfficeWorkflowTest extends SalesBrowserTestCase
{
    public function test_office_reads_field_sale_without_sale_return_void_or_price_commands_on_desktop_and_mobile(): void
    {
        // Field fixtures use the shared server actions; API regression covers their transport.
        $input = ['site_id' => $this->site->id, 'expected_shift_id' => $this->shiftId,
            'sale_kind' => 'RETAIL', 'customer_id' => null,
            'groups' => [['product_id' => $this->product->id, 'total_qty' => '12', 'unit_price' => '15000']]];
        $input['preview_token'] = app(PreviewSale::class)->handle($this->actor, $input)['preview_token'];
        $result = app(PostSale::class)->handle($this->actor, 'office-field-sale-fixture', $input);
        $sale = Sale::query()->findOrFail($result['document_id']);
        $original = $sale->getAttributes();

        $this->browse(function (Browser $browser) use ($sale): void {
            $this->loginOffice($browser);
            foreach ([[1440, 900], [390, 844]] as [$width, $height]) {
                (new ChromeDevToolsDriver($browser->driver))->execute('Emulation.setDeviceMetricsOverride', [
                    'width' => $width, 'height' => $height, 'deviceScaleFactor' => 1, 'mobile' => false,
                ]);
                $browser->visit('/crm/sales')->waitFor('@sales-index')->assertMissing('@sale-create')
                    ->assertMissing('a[href="'.route('crm.sales.create').'"]')
                    ->assertMissing('a[href="'.route('crm.debt-collections.create').'"]');
                $browser->visit('/crm/sales/'.$sale->id)->waitFor('@sale-show')->assertSeeIn('@sale-total', '180.000 đ')
                    ->assertSee('8.000')->assertSee('4.000')->assertMissing('@sale-return')
                    ->assertMissing('@sale-void')->assertMissing('@sale-price-correction')
                    ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true);
                $this->capture($browser, 'sale-'.$width.'x'.$height);
            }
            foreach (['/crm/sales/create', '/crm/sales/'.$sale->id.'/return', '/crm/sales/'.$sale->id.'/void',
                '/crm/sales/'.$sale->id.'/price-correction', '/crm/debt-collections/create'] as $url) {
                $this->assertFieldRoute($browser, $url);
            }
            $this->capture($browser, 'field-command-blocked');
        });

        $this->assertSame($original, $sale->fresh()->getAttributes());
        $this->assertDatabaseCount('sales', 1);
        $this->assertDatabaseCount('sale_returns', 0);
        $this->assertDatabaseCount('sale_corrections', 0);
        $this->assertRemaining('0.000', '26.000');
    }

    public function test_office_approves_submitted_count_but_does_not_edit_actuals_submit_or_close_shift(): void
    {
        $result = app(BeginStockCount::class)->handle($this->actor, 'office-count-begin', [
            'site_id' => $this->site->id, 'expected_shift_id' => $this->shiftId,
            'version' => Shift::query()->findOrFail($this->shiftId)->version,
        ]);
        $count = StockCount::query()->findOrFail($result['document_id']);
        $lines = $count->lines()->orderBy('line_no')->get()->map(fn ($line) => [
            'id' => $line->id, 'actual_qty' => $line->book_qty, 'new_waste_qty' => '0',
        ])->all();
        app(SaveStockCount::class)->handle($this->actor, $count->id, 'office-count-save', ['version' => $count->version, 'lines' => $lines]);
        app(SubmitStockCount::class)->handle($this->actor, $count->id, 'office-count-submit', ['version' => $count->fresh()->version]);

        $this->browse(function (Browser $browser) use ($count): void {
            $this->loginOffice($browser);
            $browser->visit('/crm/stock-counts')->waitFor('@stock-counts-index')->assertMissing('@count-prepare-begin');
            $browser->visit('/crm/stock-counts/'.$count->id);
            $this->ready($browser, 'stock-count-show');
            $browser->assertSeeIn('@count-status', 'Chờ duyệt')->assertMissing('@count-save')
                ->assertMissing('@count-actual-0')->assertMissing('@count-prepare-submit')->assertMissing('@count-prepare-close')
                ->waitForLivewire(fn (Browser $page) => $page->click('@count-prepare-approve'))
                ->waitFor('@count-action-confirmation');
            $this->ready($browser, 'count-action-confirmation');
            $browser->waitForLivewire(fn (Browser $page) => $page->click('@count-confirm'))
                ->assertSeeIn('@count-status', 'Đã duyệt, chờ chốt')->assertMissing('@count-prepare-close');
            $this->capture($browser, 'count-office-approved');
            $browser->visit('/crm/shifts')->waitFor('@shifts-index')->assertMissing('@shift-open');
            foreach ([route('crm.condition-changes.create'), route('crm.waste.create')] as $url) {
                $this->assertFieldRoute($browser, $url);
            }
        });

        $this->assertSame('APPROVED', $count->fresh()->status);
        $this->assertSame('COUNTING', Shift::query()->findOrFail($this->shiftId)->status);
        $this->assertDatabaseCount('inventory_adjustments', 0);
        $this->assertDatabaseCount('shift_close_snapshots', 0);
        $this->assertRemaining('8.000', '30.000');
    }

    private function loginOffice(Browser $browser): void
    {
        $browser->resize(1440, 900)->visit('/login');
        $this->ready($browser, 'login-button');
        $browser->type('username', $this->actor->username)->type('password', 'password')->press('@login-button')
            ->waitForLocation('/crm/dashboard')->waitFor('@dashboard-shell')->assertMissing('@site-switcher');
    }

    private function assertFieldRoute(Browser $browser, string $url): void
    {
        $browser->visit($url)->waitFor('[data-error-page="403"]')
            ->assertSee('Thực hiện thao tác này trên ứng dụng Flutter.');
    }

    private function capture(Browser $browser, string $name): void
    {
        $directory = dirname(__DIR__, 4).'/docs/evidence/assets/crm-office-channel-20261204';
        if (! is_dir($directory)) {
            mkdir($directory, 0777, true);
        }
        $browser->driver->takeScreenshot($directory.'/'.$name.'.png');
    }
}
