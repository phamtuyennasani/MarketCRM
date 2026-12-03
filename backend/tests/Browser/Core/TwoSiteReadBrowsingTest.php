<?php

namespace Tests\Browser\Core;

use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Modules\Inventory\Actions\PostOpeningBalance;
use App\Modules\Inventory\Actions\SaveOpeningBalance;
use App\Support\Clock\Clock;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Support\SalesBrowserTestCase;

#[Group('crm-core')]
class TwoSiteReadBrowsingTest extends SalesBrowserTestCase
{
    public function test_dashboard_and_stock_report_browse_all_assigned_sites_and_filter_without_changing_transaction_site(): void
    {
        $siteB = Site::factory()->create(['code' => 'WEB-READ-B', 'name' => 'Sạp B xem báo cáo']);
        $outside = Site::factory()->create(['code' => 'WEB-READ-OUT', 'name' => 'Sạp ngoài phân công']);
        $this->actor->sites()->attach($siteB);
        $outsideActor = User::factory()->create();
        $outsideActor->roles()->attach(Role::query()->where('code', 'manager')->sole());
        $outsideActor->sites()->attach($outside);
        $this->openingAt($siteB, $this->actor, 'read-b', '7');
        $this->openingAt($outside, $outsideActor, 'read-outside', '11');

        $this->browse(function (Browser $browser) use ($siteB, $outside): void {
            $browser->resize(1440, 1000)->visit('/login');
            $this->ready($browser, 'login-button');
            $browser->type('username', $this->actor->username)->type('password', 'password')->press('@login-button')
                ->waitForLocation('/crm/dashboard')->waitFor('@report-page', 15);

            // Set the genuine transaction context first. Read defaults must not
            // inherit it, and page filters must never silently change it.
            $browser->visit('/crm/products');
            $this->ready($browser, 'site-switcher');
            $browser->select('@site-select', $this->site->id)->assertSelected('@site-select', $this->site->id);
            $this->exitNativeSelect($browser);
            $id = json_encode($this->site->id, JSON_THROW_ON_ERROR);
            $browser->waitUntil('window.Livewire.find(document.querySelector(\'[dusk="site-switcher"]\').getAttribute("wire:id")).siteId === '.$id)
                ->waitUntil('typeof document.querySelector(\'[dusk="site-confirm"]\').__livewire_confirm === "function"')
                ->waitForNavigate(function (Browser $page): void {
                    $this->nativeClick($page, '@site-confirm');
                    $page->waitForDialog()->acceptDialog();
                })->waitFor('@catalog-index')->assertSee($this->product->name);

            $browser->visit('/crm/dashboard')->waitFor('@report-page', 15)->waitFor('@dashboard-stock-chart')
                ->assertSelected('@site-select', $this->site->id)
                ->assertSeeIn('@dashboard-stock-chart', '45,000')
                ->assertDontSee($outside->name);
            $browser->waitFor('@report-site-scope')->assertVisible('@report-site-scope')
                ->assertSelected('@report-site-scope', '')->assertPresent($this->siteOption($this->site))
                ->assertPresent($this->siteOption($siteB))->assertMissing($this->siteOption($outside))
                ->waitForLivewire(function (Browser $page) use ($siteB): void {
                    $page->select('@report-site-scope', $siteB->id);
                    $this->exitNativeSelect($page);
                })
                ->waitUntil("document.querySelector('[dusk=dashboard-stock-chart] .crm-donut-label strong').textContent.trim() === '7,000'")
                ->assertSeeIn('@dashboard-stock-chart', '7,000')->assertSelected('@site-select', $this->site->id)
                ->screenshot('two-site-dashboard-filter-b');

            $browser->visit('/crm/reports/stock');
            $this->ready($browser, 'report-page');
            $browser->assertSelected('@report-site-scope', '')->assertPresent($this->siteOption($this->site))
                ->assertPresent($this->siteOption($siteB))->assertMissing($this->siteOption($outside))->assertDontSee($outside->name)
                ->assertSelected('@site-select', $this->site->id);
            $this->assertStockMetric($browser, '45.000');
            $browser->waitForLivewire(function (Browser $page) use ($siteB): void {
                $page->select('@report-site-scope', $siteB->id);
                $this->exitNativeSelect($page);
            });
            $this->assertStockMetric($browser, '7.000');
            $browser->assertSelected('@site-select', $this->site->id)->screenshot('two-site-stock-report-filter-b');
            $browser->waitForLivewire(function (Browser $page): void {
                $page->select('@report-site-scope', '');
                $this->exitNativeSelect($page);
            });
            $this->assertStockMetric($browser, '45.000');
            $browser->assertSelected('@site-select', $this->site->id);

            // Fresh navigation resets only the read filter, keeping the chosen
            // transaction site and the same two authorized sites.
            $browser->visit('/crm/dashboard')->waitFor('@report-page', 15)->waitFor('@dashboard-stock-chart')
                ->assertSeeIn('@dashboard-stock-chart', '45,000')->assertSelected('@site-select', $this->site->id);
        });
    }

    private function openingAt(Site $site, User $actor, string $key, string $qty): void
    {
        $clock = app(Clock::class);
        $draft = app(SaveOpeningBalance::class)->handle($actor, $key.'-draft', [
            'site_id' => $site->id, 'code' => strtoupper($key),
            'opening_at' => $clock->now()->modify('-1 minute')->format('Y-m-d\TH:i:s.u\Z'),
            'counted_total_qty' => $qty, 'count_confirmed' => true,
            'lines' => [[
                'lot_code' => strtoupper($key), 'product_id' => $this->product->id,
                'condition' => 'SELLABLE', 'qty' => $qty,
                'origin_received_at' => $clock->now()->modify('-1 day')->format('Y-m-d\TH:i:s.u\Z'),
            ]],
        ]);
        app(PostOpeningBalance::class)->handle($actor, $key.'-post', ['opening_balance_id' => $draft['document_id'], 'version' => 1]);
    }

    private function siteOption(Site $site): string
    {
        return '[dusk="report-site-scope"] option[value="'.$site->id.'"]';
    }

    private function assertStockMetric(Browser $browser, string $expected): void
    {
        $value = json_encode($expected, JSON_THROW_ON_ERROR);
        $browser->waitUntil(<<<JS
            Array.from(document.querySelectorAll('[dusk="report-result"] dt')).some(label =>
                label.textContent.trim() === 'Tổng tồn (kg)' && label.nextElementSibling.textContent.trim() === {$value})
            JS);
        $this->assertTrue($browser->script(<<<JS
            return Array.from(document.querySelectorAll('[dusk="report-result"] dt')).some(label =>
                label.textContent.trim() === 'Tổng tồn (kg)' && label.nextElementSibling.textContent.trim() === {$value});
            JS)[0]);
    }
}
