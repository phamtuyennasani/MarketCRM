<?php

namespace Tests\Feature\Core\Reporting;

use App\Livewire\Reports\ReportPage;
use App\Models\Customer;
use App\Models\Permission;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

class ReportPagePerformanceTest extends ValuationTestCase
{
    public function test_stock_page_does_not_load_hidden_sales_options_but_dashboard_keeps_them(): void
    {
        $this->stock(['2']);
        $customer = Customer::factory()->create();
        $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);
        $capture = true;
        $optionQueries = [];
        DB::listen(function (QueryExecuted $query) use (&$capture, &$optionQueries): void {
            if ($capture && (str_starts_with($query->sql, 'select `id`, `name` from `customers`')
                || str_starts_with($query->sql, 'select `id`, `name` from `users`')
                || str_starts_with($query->sql, 'select * from `business_periods` where exists'))) {
                $optionQueries[] = $query->sql;
            }
        });

        Livewire::test(ReportPage::class, ['kind' => 'stock'])->assertHasNoErrors()
            ->assertViewHas('periods', fn (Collection $periods): bool => $periods->isEmpty())
            ->assertViewHas('customers', fn (Collection $customers): bool => $customers->isEmpty())
            ->assertViewHas('sellers', fn (Collection $sellers): bool => $sellers->isEmpty());
        $capture = false;
        $this->assertSame([], $optionQueries, 'Hidden sales filters must not issue option-list queries.');

        Livewire::test(ReportPage::class, ['kind' => 'dashboard'])->assertHasNoErrors()
            ->assertViewHas('periods', fn (Collection $periods): bool => $periods->count() === 1)
            ->assertViewHas('customers', fn (Collection $customers): bool => $customers->contains('id', $customer->id))
            ->assertViewHas('sellers', fn (Collection $sellers): bool => $sellers->contains('id', $this->actor->id));
    }

    public function test_inactive_assigned_site_history_remains_visible_and_next_render_rechecks_revoked_grants(): void
    {
        $this->stock(['2']);
        $this->site->update(['is_active' => false]);
        $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);
        $component = Livewire::test(ReportPage::class, ['kind' => 'dashboard'])->assertHasNoErrors()
            ->assertSet('siteIds', [$this->site->id])
            ->assertViewHas('sites', fn (Collection $sites): bool => $sites->contains('id', $this->site->id))
            ->assertViewHas('periods', fn (Collection $periods): bool => $periods->count() === 1)
            ->assertViewHas('report', fn (array $report): bool => $report['summary']['stock']['system_stock_qty'] === '2.000');

        $this->actor->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'reports.view')->sole()->id);
        $component->call('$refresh')->assertForbidden();
    }
}
