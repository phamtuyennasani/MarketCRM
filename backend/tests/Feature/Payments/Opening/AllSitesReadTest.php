<?php

namespace Tests\Feature\Payments\Opening;

use App\Livewire\CashSessions\Sources;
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
    public function test_cash_source_list_defaults_to_all_authorized_sites_and_filters_without_switching_command_site(): void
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
        $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);

        Livewire::test(Sources::class)->assertSee('SOURCE-LOCAL')->assertSee('SOURCE-SECOND')->assertDontSee('SOURCE-OUTSIDE')
            ->set('siteFilter', $other->id)->assertSee('SOURCE-SECOND')->assertDontSee('SOURCE-LOCAL')->assertDontSee('SOURCE-OUTSIDE')
            ->call('review')->assertStatus(409);
        Livewire::test(Sources::class)->set('siteFilter', $outside->id)->assertForbidden();

        $this->assertSame($this->site->id, session('crm.site_id'));
        $this->assertDatabaseCount(CashSource::class, 3);
    }

    public function test_receivable_list_and_financial_report_default_to_assigned_sites_without_creating_accounts(): void
    {
        $other = Site::factory()->create();
        $outside = Site::factory()->create();
        $this->actor->sites()->attach($other);
        $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);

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

        $this->assertSame($this->site->id, session('crm.site_id'));
        $this->assertDatabaseCount(CustomerSiteAccount::class, 0);
    }
}
