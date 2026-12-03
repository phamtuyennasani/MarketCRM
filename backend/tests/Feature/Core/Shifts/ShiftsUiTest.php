<?php

namespace Tests\Feature\Core\Shifts;

use App\Livewire\Shifts\Index;
use App\Livewire\Shifts\Periods\Index as PeriodsIndex;
use App\Livewire\Shifts\Periods\Show as PeriodShow;
use App\Models\BusinessPeriod;
use App\Models\Shift;
use App\Models\ShiftCloseSnapshot;
use App\Models\Site;
use App\Models\StockCount;
use Livewire\Livewire;

class ShiftsUiTest extends ShiftsTestCase
{
    public function test_closed_shift_links_to_existing_report_only_with_report_read_permission(): void
    {
        $site = $this->readySite();
        $manager = $this->actor(['periods.manage', 'shifts.view', 'stock.view'], [$site]);
        $period = $this->period($manager);
        $closed = Shift::factory()->closed()->create(['site_id' => $site->id, 'business_period_id' => $period->id]);
        $this->actingAs($manager)->get(route('crm.shifts.show', $closed->id))
            ->assertOk()->assertDontSee('shift-close-report-link');

        $count = StockCount::factory()->posted()->create(['shift_id' => $closed->id, 'site_id' => $site->id, 'business_period_id' => $period->id]);
        ShiftCloseSnapshot::factory()->create(['stock_count_id' => $count->id]);
        $this->get(route('crm.shifts.show', $closed->id))
            ->assertOk()->assertSee('shift-close-report-link')->assertSee(route('crm.shifts.close-report', $closed->id));

        $viewer = $this->actor(['shifts.view'], [$site]);
        $this->actingAs($viewer)->get(route('crm.shifts.show', $closed->id))
            ->assertOk()->assertDontSee('shift-close-report-link');
        $this->get(route('crm.shifts.close-report', $closed->id))->assertForbidden();

        $outside = $this->actor(['shifts.view', 'stock.view']);
        $this->actingAs($outside)->get(route('crm.shifts.show', $closed->id))->assertForbidden();
    }

    public function test_manager_can_create_activate_and_skip_through_crm_components(): void
    {
        $site = $this->readySite();
        $actor = $this->actor(sites: [$site]);
        $this->actingAs($actor);
        Livewire::test(PeriodsIndex::class)->call('create')->set('form.start_date', '2026-12-02')->set('form.end_date', '2026-12-03')->call('save')->assertHasNoErrors()->assertSee('Đã tạo kỳ nháp');
        $period = BusinessPeriod::query()->firstOrFail();
        Livewire::test(PeriodShow::class, ['period' => $period->id])->call('prepare', 'activate')->call('confirm')->assertHasNoErrors()->assertSee('Đang vận hành');
        Livewire::test(PeriodShow::class, ['period' => $period->id])->call('prepare', 'skip', $site->id)->set('form.reason', 'Điểm nghỉ')->call('confirm')->assertHasNoErrors()->assertSee('Điểm nghỉ');
        $this->assertSame('SKIPPED', $period->participants()->firstOrFail()->participation_status);
    }

    public function test_open_form_keeps_payload_and_request_key_on_not_ready_then_opens_after_readiness(): void
    {
        $site = Site::factory()->create(['opening_status' => 'NOT_READY']);
        $actor = $this->actor(sites: [$site]);
        $period = $this->period($actor);
        $this->actingAs($actor)->withSession(['crm.site_id' => $site->id]);
        $component = Livewire::test(Index::class)->call('openForm')->assertSet('form.business_period_id', $period->id);
        $key = $component->get('requestKey');
        $component->call('save')->assertSet('formOpen', true)->assertSet('requestKey', $key)->assertSee('chưa hoàn tất');
        $this->assertSame(0, Shift::count());
        $site->update(['opening_status' => 'READY_TO_OPERATE', 'ready_at' => now()]);
        $component->call('save')->assertHasNoErrors()->assertSet('formOpen', false)->assertSee('Đã mở ca');
        $this->assertSame(1, Shift::count());
    }

    public function test_staff_crm_sees_only_assigned_site_and_cannot_call_admin_actions(): void
    {
        $site = $this->readySite();
        $secret = $this->readySite();
        $site->update(['name' => 'Điểm được phân công']);
        $secret->update(['name' => 'Điểm ngoài quyền']);
        $manager = $this->actor(sites: [$site, $secret]);
        $period = $this->period($manager);
        $staff = $this->actor(['shifts.view', 'shifts.open'], [$site]);
        $this->actingAs($staff);
        $this->get(route('crm.periods.show', $period->id))->assertOk()->assertSee($site->name)->assertDontSee($secret->name);
        Livewire::test(PeriodShow::class, ['period' => $period->id])->call('prepare', 'close')->assertForbidden();
        $this->get(route('crm.shifts.index'))->assertOk()->assertSee('Ca làm việc');
    }
}
