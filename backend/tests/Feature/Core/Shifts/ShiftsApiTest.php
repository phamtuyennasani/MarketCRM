<?php

namespace Tests\Feature\Core\Shifts;

use App\Livewire\Shifts\Show;
use App\Models\BusinessPeriod;
use App\Models\Shift;
use App\Models\Site;
use App\Modules\Shifts\Actions\OpenShift;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;

class ShiftsApiTest extends ShiftsTestCase
{
    public function test_business_period_and_open_endpoints_support_header_body_replay_and_real_device_auth(): void
    {
        $site = $this->readySite();
        $actor = $this->actor(sites: [$site]);
        $this->authenticateApiDevice($actor);
        $body = ['start_date' => '2026-12-02', 'end_date' => '2026-12-03'];
        $created = $this->postJson('/api/v1/business-periods', $body, ['Idempotency-Key' => 'create-api'])->assertOk()->assertJsonPath('status', 'DRAFT')->assertJsonPath('operation', 'shifts.period.create')->json();
        $this->postJson('/api/v1/business-periods', [...$body, 'request_key' => 'create-api'])->assertOk()->assertJsonPath('document_id', $created['document_id']);
        $id = $created['document_id'];
        $this->postJson('/api/v1/business-periods/'.$id.'/activate', ['version' => 1, 'request_key' => 'activate-api'])->assertOk()->assertJsonPath('status', 'ACTIVE');
        $data = ['business_period_id' => $id, 'site_id' => $site->id];
        $opened = $this->postJson('/api/v1/shifts/open', $data, ['Idempotency-Key' => 'open-api'])->assertOk()->assertJsonPath('operating_mode', 'STOCK_ONLY')->json();
        $this->postJson('/api/v1/shifts/open', [...$data, 'request_key' => 'open-api'])->assertOk()->assertJsonPath('document_id', $opened['document_id']);
        $this->getJson('/api/v1/shifts/current?site_id='.$site->id)->assertOk()->assertJsonPath('data.id', $opened['document_id']);
        $this->getJson('/api/v1/shifts/'.$opened['document_id'])->assertOk()->assertJsonPath('data.period.label', '02/12/2026 → 03/12/2026');
        $this->assertSame(1, Shift::count());
        $this->assertSame(1, BusinessPeriod::count());
    }

    public function test_staff_list_detail_and_current_hide_other_sites_and_personal_data(): void
    {
        $own = $this->readySite();
        $other = $this->readySite();
        $manager = $this->actor(sites: [$own, $other]);
        $period = $this->period($manager);
        $ownShift = app(OpenShift::class)->handle($manager, 'open-own', ['business_period_id' => $period->id, 'site_id' => $own->id]);
        $otherShift = app(OpenShift::class)->handle($manager, 'open-other', ['business_period_id' => $period->id, 'site_id' => $other->id]);
        $staff = $this->actor(['shifts.view', 'shifts.open'], [$own]);
        $this->authenticateApiDevice($staff);
        $this->getJson('/api/v1/business-periods')->assertOk()->assertJsonPath('pagination.total', 1)->assertJsonCount(1, 'data.0.participants')->assertJsonPath('data.0.participants.0.site_id', $own->id)->assertJsonMissing(['site_id' => $other->id]);
        $this->getJson('/api/v1/business-periods/'.$period->id)->assertOk()->assertJsonCount(1, 'data.participants')->assertJsonMissing(['email' => $manager->email]);
        $this->getJson('/api/v1/shifts')->assertOk()->assertJsonPath('pagination.total', 1)->assertJsonPath('data.0.id', $ownShift['document_id']);
        $this->getJson('/api/v1/shifts/'.$otherShift['document_id'])->assertForbidden();
        $this->getJson('/api/v1/shifts/current?site_id='.$other->id)->assertForbidden();
        $this->getJson('/api/v1/shifts?site_id='.$other->id)->assertForbidden();
        $this->postJson('/api/v1/business-periods/'.$period->id.'/close', ['request_key' => 'staff-close', 'version' => 2])->assertForbidden();
    }

    public function test_header_validation_route_override_and_server_owned_fields_fail_422(): void
    {
        $actor = $this->actor();
        $this->authenticateApiDevice($actor);
        $data = ['start_date' => '2026-12-02', 'end_date' => '2026-12-03'];
        $this->postJson('/api/v1/business-periods', $data)->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_ERROR');
        $this->postJson('/api/v1/business-periods', [...$data, 'request_key' => 'body'], ['Idempotency-Key' => 'different'])->assertUnprocessable();
        $this->postJson('/api/v1/business-periods?request_key=query-only', $data)->assertUnprocessable();
        $this->postJson('/api/v1/business-periods', [...$data, 'request_key' => 'bad-date', 'end_date' => '2026-12-04'])->assertUnprocessable();
        $this->postJson('/api/v1/business-periods', [...$data, 'request_key' => 'client-state', 'status' => 'ACTIVE'])->assertUnprocessable();
        $period = $this->period($actor, activate: false);
        $this->postJson('/api/v1/business-periods/'.$period->id.'/activate', ['request_key' => 'override', 'version' => 1, 'business_period_id' => $period->id])->assertUnprocessable();
        $site = $this->readySite();
        $this->postJson('/api/v1/shifts/open', ['request_key' => 'cash-mode', 'business_period_id' => $period->id, 'site_id' => $site->id, 'operating_mode' => 'STOCK_AND_CASH'])->assertUnprocessable();
    }

    public function test_catalog_style_transient_sanctum_and_revoked_device_cannot_access_shifts(): void
    {
        $actor = $this->actor();
        Sanctum::actingAs($actor);
        $this->getJson('/api/v1/business-periods')->assertUnauthorized();
        $device = $this->authenticateApiDevice($actor);
        $this->getJson('/api/v1/business-periods')->assertOk();
        $device->update(['revoked_at' => now()]);
        $this->getJson('/api/v1/business-periods')->assertUnauthorized();
    }

    public function test_open_with_unknown_site_uuid_returns_validation_before_claim_audit_or_shift_writes(): void
    {
        $site = $this->readySite();
        $actor = $this->actor(sites: [$site]);
        $period = $this->period($actor);
        $this->authenticateApiDevice($actor);
        $unknownSite = (string) Str::uuid();
        $this->assertDatabaseMissing('sites', ['id' => $unknownSite]);
        $before = $this->writeCounts();
        $periodBefore = $period->fresh()->toArray();
        $participantsBefore = $period->participants()->orderBy('site_id')->get()->toArray();

        $this->postJson('/api/v1/shifts/open', ['business_period_id' => $period->id, 'site_id' => $unknownSite],
            ['Idempotency-Key' => 'open-unknown-site'])->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_ERROR')
            ->assertJsonValidationErrors('site_id', 'details.errors');

        $this->assertSame($before, $this->writeCounts());
        $this->assertSame($periodBefore, $period->fresh()->toArray());
        $this->assertSame($participantsBefore, $period->participants()->orderBy('site_id')->get()->toArray());
        $this->assertSame('READY_TO_OPERATE', $site->fresh()->opening_status);
    }

    public function test_skip_with_unknown_site_uuid_returns_validation_before_claim_audit_or_participation_writes(): void
    {
        $site = $this->readySite();
        $actor = $this->actor(sites: [$site]);
        $period = $this->period($actor);
        $this->authenticateApiDevice($actor);
        $unknownSite = (string) Str::uuid();
        $this->assertDatabaseMissing('sites', ['id' => $unknownSite]);
        $before = $this->writeCounts();
        $periodBefore = $period->fresh()->toArray();
        $participantsBefore = $period->participants()->orderBy('site_id')->get()->toArray();

        $this->postJson('/api/v1/business-periods/'.$period->id.'/sites/'.$unknownSite.'/skip',
            ['version' => $period->version, 'reason' => 'Điểm nghỉ trong kỳ'], ['Idempotency-Key' => 'skip-unknown-site'])
            ->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_ERROR')->assertJsonValidationErrors('site_id', 'details.errors');

        $this->assertSame($before, $this->writeCounts());
        $this->assertSame($periodBefore, $period->fresh()->toArray());
        $this->assertSame($participantsBefore, $period->participants()->orderBy('site_id')->get()->toArray());
        $this->assertSame('PARTICIPATING', $period->participants()->sole()->participation_status);
    }

    public function test_api_replay_checks_current_acl_and_actor_before_revealing_results(): void
    {
        $site = $this->readySite();
        $actor = $this->actor(sites: [$site]);
        $period = $this->period($actor);
        $this->authenticateApiDevice($actor);
        $body = ['business_period_id' => $period->id, 'site_id' => $site->id, 'request_key' => 'same-key'];
        $this->postJson('/api/v1/shifts/open', $body)->assertOk();
        $other = $this->actor(sites: [$site]);
        $this->authenticateApiDevice($other);
        $this->postJson('/api/v1/shifts/open', $body)->assertForbidden();
        $this->authenticateApiDevice($actor);
        $actor->sites()->detach($site);
        $this->postJson('/api/v1/shifts/open', $body)->assertForbidden();
        $this->assertSame(1, Shift::count());
    }

    public function test_shift_current_returns_null_and_pagination_filters_are_validated(): void
    {
        $site = Site::factory()->create(['is_active' => false]);
        $actor = $this->actor(['shifts.view'], [$site]);
        $this->authenticateApiDevice($actor);
        $this->getJson('/api/v1/shifts/current?site_id='.$site->id)->assertOk()->assertExactJson(['data' => null]);
        $this->getJson('/api/v1/shifts/current')->assertUnprocessable();
        $this->getJson('/api/v1/shifts?per_page=101')->assertUnprocessable();
        $this->getJson('/api/v1/business-periods?status=UNKNOWN')->assertUnprocessable();
        $this->getJson('/api/v1/shifts?status=CLOSED')->assertOk()->assertJsonPath('filters.status', 'CLOSED');
    }

    public function test_global_calendar_management_does_not_grant_site_shift_documents_or_actor_details(): void
    {
        $own = $this->readySite();
        $other = $this->readySite();
        $manager = $this->actor(sites: [$own, $other]);
        $period = $this->period($manager);
        $first = app(OpenShift::class)->handle($manager, 'first', ['business_period_id' => $period->id, 'site_id' => $own->id]);
        $second = app(OpenShift::class)->handle($manager, 'second', ['business_period_id' => $period->id, 'site_id' => $other->id]);
        $calendar = $this->actor(['periods.manage']);
        $this->authenticateApiDevice($calendar);
        $response = $this->getJson('/api/v1/business-periods/'.$period->id)->assertOk()->assertJsonCount(2, 'data.participants');
        foreach ($response->json('data.participants') as $participant) {
            $this->assertFalse($participant['can_view_shift']);
            $this->assertEqualsCanonicalizing(['id', 'status'], array_keys($participant['shift']));
        }
        $this->getJson('/api/v1/shifts')->assertForbidden();
        $this->getJson('/api/v1/shifts/'.$second['document_id'])->assertForbidden();
        $this->getJson('/api/v1/shifts/current?site_id='.$other->id)->assertForbidden();
        $scopedCalendar = $this->actor(['periods.manage', 'shifts.view'], [$own]);
        $this->authenticateApiDevice($scopedCalendar);
        $this->getJson('/api/v1/shifts')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $first['document_id']);
        $this->getJson('/api/v1/shifts/current?site_id='.$own->id)->assertOk()->assertJsonPath('data.id', $first['document_id']);
        $this->getJson('/api/v1/shifts/'.$second['document_id'])->assertForbidden();
        $this->withoutHeader('Authorization');
        $this->app['auth']->forgetGuards();
        $this->actingAs($scopedCalendar, 'web');
        $this->get(route('crm.periods.show', $period->id))->assertOk()->assertDontSee(route('crm.shifts.show', $second['document_id']), false);
        $this->get(route('crm.shifts.show', $second['document_id']))->assertForbidden();
        Livewire::test(Show::class, ['shift' => $second['document_id']])->assertForbidden();
    }

    /** @return array<string, int> */
    private function writeCounts(): array
    {
        $counts = [];
        foreach (['request_results', 'audit_logs', 'business_periods', 'business_period_sites', 'shifts', 'stock_events', 'stock_movements', 'stock_balances'] as $table) {
            $counts[$table] = DB::table($table)->count();
        }

        return $counts;
    }
}
