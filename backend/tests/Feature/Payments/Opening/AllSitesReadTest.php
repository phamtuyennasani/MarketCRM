<?php

namespace Tests\Feature\Payments\Opening;

use App\Livewire\CashSessions\Sources;
use App\Livewire\Cutovers\Form as CutoverForm;
use App\Livewire\DebtCollections\Form as CollectionForm;
use App\Livewire\OpeningReceivables\Form as OpeningForm;
use App\Livewire\OpeningReceivables\Index as Receivables;
use App\Livewire\Reports\Payments\ReportPage;
use App\Models\CashSource;
use App\Models\CustomerSiteAccount;
use App\Models\Site;
use App\Models\User;
use App\Modules\Cash\Actions\ConfirmCashSource;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Livewire;

class AllSitesReadTest extends OpeningTestCase
{
    public function test_cash_source_history_defaults_to_all_authorized_sites_and_filters_locally(): void
    {
        $other = Site::factory()->create();
        $outside = Site::factory()->create();
        $giver = User::factory()->create();
        $this->actor->sites()->attach([$other->id, $outside->id]);
        $giver->sites()->attach([$this->site->id, $other->id, $outside->id]);
        foreach (['SOURCE-LOCAL' => $this->site, 'SOURCE-SECOND' => $other, 'SOURCE-OUTSIDE' => $outside] as $code => $site) {
            app(ConfirmCashSource::class)->handle($this->actor, 'multi-site-read-'.$code, ['site_id' => $site->id,
                'code' => $code, 'confirmed_amount' => '500000', 'giver_id' => $giver->id, 'receiver_id' => $this->actor->id,
                'evidence_note' => 'Đã xác nhận thực nhận từ người giao tại sạp.']);
        }
        $this->actor->sites()->detach($outside);
        $this->actingAs($this->actor);

        Livewire::test(Sources::class)->assertSet('siteId', '')->assertDontSee('dusk="command-site-picker"', false)
            ->assertSee('SOURCE-LOCAL')->assertSee('SOURCE-SECOND')->assertDontSee('SOURCE-OUTSIDE')
            ->set('siteFilter', $other->id)->assertSee('SOURCE-SECOND')->assertDontSee('SOURCE-LOCAL')->assertDontSee('SOURCE-OUTSIDE')
            ->assertSet('siteId', $other->id);
        Livewire::test(Sources::class)->set('siteFilter', $outside->id)->assertForbidden();
        $this->assertDatabaseCount(CashSource::class, 3);
    }

    public function test_multi_site_financial_forms_require_a_local_site_and_reject_unassigned_sites(): void
    {
        $other = Site::factory()->create();
        $outside = Site::factory()->create();
        $this->actor->sites()->attach($other);
        $this->actingAs($this->actor);

        foreach ([[OpeningForm::class, ['customer' => $this->customer->id]],
            [CutoverForm::class, ['decision' => 'prepare']]] as [$component, $parameters]) {
            Livewire::test($component, $parameters)->assertSet('siteId', '')->assertSee('dusk="command-site-picker"', false)
                ->call('review')->assertStatus(422);
            Livewire::withQueryParams(['site_id' => $other->id])->test($component, $parameters)
                ->assertSet('siteId', $other->id)->assertDontSee('dusk="command-site-picker"', false);
            Livewire::withQueryParams(['site_id' => $outside->id])->test($component, $parameters)->assertForbidden();
            Livewire::withQueryParams([]);
        }
        $this->assertDatabaseCount(CashSource::class, 0);
        $this->assertDatabaseCount(CustomerSiteAccount::class, 0);
    }

    public function test_cash_source_filter_remains_read_only_and_debt_collection_is_blocked_at_every_site(): void
    {
        $other = Site::factory()->create();
        $this->actor->sites()->attach($other);
        $this->actingAs($this->actor);
        foreach (['review', 'post'] as $method) {
            Livewire::withQueryParams(['site_id' => $this->site->id])->test(Sources::class)->call($method)->assertForbidden();
        }
        Livewire::withQueryParams([])->test(Sources::class)->set('siteFilter', $other->id)->assertSet('siteId', $other->id)
            ->set('siteFilter', '')->assertSet('siteId', '');
        foreach ([$this->site->id, $other->id, Site::factory()->create()->id] as $siteId) {
            Livewire::withQueryParams(['site_id' => $siteId])->test(CollectionForm::class)->assertForbidden();
        }
        Livewire::withQueryParams([]);
        $this->assertDatabaseCount(CashSource::class, 0);
        $this->assertDatabaseCount(CustomerSiteAccount::class, 0);
    }

    public function test_receivable_list_and_financial_report_default_to_assigned_sites_without_creating_accounts(): void
    {
        $other = Site::factory()->create();
        $outside = Site::factory()->create();
        $this->actor->sites()->attach($other);
        $this->actingAs($this->actor);

        Livewire::test(Receivables::class)->set('search', $this->customer->code)
            ->assertViewHas('rows', fn (LengthAwarePaginator $rows): bool => $rows->total() === 2
                && array_diff([$this->site->id, $other->id], $rows->getCollection()->pluck('site_id')->all()) === [])
            ->set('siteId', $other->id)->assertViewHas('rows', fn (LengthAwarePaginator $rows): bool => $rows->total() === 1
                && $rows->items()[0]['site_id'] === $other->id && $rows->items()[0]['initialization_status'] === 'NOT_INITIALIZED')
            ->set('siteId', $outside->id)->assertForbidden();

        Livewire::test(ReportPage::class, ['kind' => 'cash'])
            ->assertViewHas('report', fn (array $report): bool => count($report['scope']['site_ids']) === 2
                && array_diff([$this->site->id, $other->id], $report['scope']['site_ids']) === [])
            ->call('selectReportSite', $other->id)->assertViewHas('report', fn (array $report): bool => $report['scope']['site_ids'] === [$other->id])
            ->call('selectReportSite', '')->assertViewHas('report', fn (array $report): bool => count($report['scope']['site_ids']) === 2)
            ->call('selectReportSite', $outside->id)->assertForbidden();
        $this->assertDatabaseCount(CustomerSiteAccount::class, 0);
    }
}
