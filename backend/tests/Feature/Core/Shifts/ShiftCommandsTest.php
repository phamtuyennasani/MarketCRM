<?php

namespace Tests\Feature\Core\Shifts;

use App\Models\AuditLog;
use App\Models\BusinessPeriod;
use App\Models\Permission;
use App\Models\RequestResult;
use App\Models\Shift;
use App\Models\Site;
use App\Modules\Identity\Access;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CancelBusinessPeriod;
use App\Modules\Shifts\Actions\CloseBusinessPeriod;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use App\Modules\Shifts\Actions\OpenShift;
use App\Modules\Shifts\Actions\SkipPeriodSite;
use App\Support\Clock\Clock;
use App\Support\Errors\DomainError;
use DateTimeImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class ShiftCommandsTest extends ShiftsTestCase
{
    public function test_create_snapshots_every_site_with_readiness_and_replays_before_duplicate_date_checks(): void
    {
        $site = $this->readySite();
        $inactive = $this->readySite();
        $inactive->update(['is_active' => false]);
        $unready = Site::factory()->create(['opening_status' => 'NOT_READY']);
        $actor = $this->actor();
        $data = ['start_date' => '2026-12-02', 'end_date' => '2026-12-03'];
        $action = app(CreateBusinessPeriod::class);
        $result = $action->handle($actor, 'new-period', $data);
        $this->assertEquals($result, $action->handle($actor, 'new-period', $data));
        $period = BusinessPeriod::query()->findOrFail($result['document_id']);
        $this->assertSame('02/12/2026 → 03/12/2026', $period->label);
        $this->assertSame('Asia/Ho_Chi_Minh', $period->timezone);
        $this->assertEquals([$site->id => 'PARTICIPATING', $inactive->id => 'NOT_OPERATING', $unready->id => 'NOT_OPERATING'], $period->participants()->pluck('participation_status', 'site_id')->all());
        $this->assertSame(1, RequestResult::count());
        $this->assertSame(2, AuditLog::count());
    }

    public function test_activation_moves_previous_to_closing_without_changing_its_open_shift(): void
    {
        $site = $this->readySite();
        $actor = $this->actor(sites: [$site]);
        $old = $this->period($actor);
        $opened = app(OpenShift::class)->handle($actor, 'open-old', ['business_period_id' => $old->id, 'site_id' => $site->id]);
        $next = $this->period($actor, '2026-12-04');
        $this->assertSame('CLOSING', $old->fresh()->status);
        $this->assertSame('ACTIVE', $next->status);
        $shift = Shift::query()->findOrFail($opened['document_id']);
        $this->assertSame('OPEN', $shift->status);
        $this->assertSame($old->id, $shift->business_period_id);
        $this->assertSame('STOCK_ONLY', $shift->operating_mode);
        $this->assertSame(1, BusinessPeriod::query()->where('status', 'ACTIVE')->count());
    }

    public function test_period_label_cannot_hide_either_date_and_database_date_range_is_validated(): void
    {
        $actor = $this->actor();
        $action = app(CreateBusinessPeriod::class);
        foreach (['02/12/2026', 'Ca tối', '03/12/2026 → 04/12/2026'] as $label) {
            try {
                $action->handle($actor, 'misleading-label', ['start_date' => '2026-12-02', 'end_date' => '2026-12-03', 'label' => $label]);
                $this->fail('The server must preserve both actual dates in the period label.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('label', $exception->errors());
            }
        }
        try {
            $action->handle($actor, 'period-year-outside-date', ['start_date' => '0001-01-01', 'end_date' => '0001-01-02']);
            $this->fail('Dates outside MySQL DATE must be validation failures.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('start_date', $exception->errors());
        }
        $this->assertDatabaseCount('request_results', 0);
        $this->assertDatabaseCount('business_periods', 0);
        $valid = $action->handle($actor, 'full-label', ['start_date' => '2026-12-02', 'end_date' => '2026-12-03', 'label' => '02/12/2026 → 03/12/2026']);
        $this->assertSame('02/12/2026 → 03/12/2026', BusinessPeriod::query()->findOrFail($valid['document_id'])->label);
    }

    public function test_activation_cannot_go_backwards_even_when_no_period_is_active(): void
    {
        $actor = $this->actor();
        $period = $this->period($actor, '2026-12-05');
        app(CloseBusinessPeriod::class)->handle($actor, 'close', ['business_period_id' => $period->id, 'version' => 2]);
        $past = $this->period($actor, '2026-12-04', false);
        $this->expectException(DomainError::class);
        $this->expectExceptionMessage('sau kỳ đã vận hành');
        app(ActivateBusinessPeriod::class)->handle($actor, 'activate-past', ['business_period_id' => $past->id, 'version' => 1]);
    }

    public function test_cancelled_draft_allows_new_period_same_date_but_keeps_unique_code_and_audit(): void
    {
        $actor = $this->actor();
        $period = $this->period($actor, activate: false);
        $data = ['business_period_id' => $period->id, 'version' => 1];
        $cancelled = app(CancelBusinessPeriod::class)->handle($actor, 'cancel', $data);
        $this->assertEquals($cancelled, app(CancelBusinessPeriod::class)->handle($actor, 'cancel', $data));
        $new = app(CreateBusinessPeriod::class)->handle($actor, 'create-again', ['start_date' => '2026-12-02', 'end_date' => '2026-12-03']);
        $this->assertNotSame($period->code, BusinessPeriod::query()->findOrFail($new['document_id'])->code);
        $this->assertSame('CANCELLED', $period->fresh()->status);
        $this->assertSame(2, BusinessPeriod::count());
    }

    public function test_open_rejects_unready_site_then_promotes_snapshot_after_readiness_under_same_locks(): void
    {
        $site = Site::factory()->create(['opening_status' => 'NOT_READY']);
        $actor = $this->actor(sites: [$site]);
        $period = $this->period($actor);
        $data = ['business_period_id' => $period->id, 'site_id' => $site->id];
        try {
            app(OpenShift::class)->handle($actor, 'open-when-ready', $data);
            $this->fail('Unready site must reject opening.');
        } catch (DomainError $e) {
            $this->assertSame('SITE_NOT_READY', $e->errorCode);
        }
        $this->assertSame(0, Shift::count());
        $this->assertSame(0, RequestResult::query()->where('request_key', 'open-when-ready')->count());
        $site->update(['opening_status' => 'READY_TO_OPERATE', 'ready_at' => now()]);
        $result = app(OpenShift::class)->handle($actor, 'open-when-ready', $data);
        $this->assertSame('OPEN', $result['status']);
        $this->assertSame('PARTICIPATING', $period->participants()->where('site_id', $site->id)->value('participation_status'));
        // A committed result still replays after unrelated current-state changes.
        $site->update(['is_active' => false]);
        $this->assertEquals($result, app(OpenShift::class)->handle($actor, 'open-when-ready', $data));
        $this->assertSame(1, Shift::count());
    }

    public function test_site_created_after_snapshot_can_join_active_period_when_ready(): void
    {
        $actor = $this->actor();
        $period = $this->period($actor);
        $site = $this->readySite();
        $actor->sites()->attach($site);
        app(OpenShift::class)->handle($actor, 'new-site-open', ['business_period_id' => $period->id, 'site_id' => $site->id]);
        $this->assertSame('PARTICIPATING', $period->participants()->where('site_id', $site->id)->value('participation_status'));
        $this->assertSame(1, Shift::count());
    }

    public function test_open_requires_assignment_and_replay_denies_after_site_permission_is_removed(): void
    {
        $site = $this->readySite();
        $actor = $this->actor();
        $period = $this->period($actor);
        $data = ['business_period_id' => $period->id, 'site_id' => $site->id];
        try {
            app(OpenShift::class)->handle($actor, 'open', $data);
            $this->fail('Even manager needs site assignment.');
        } catch (AuthorizationException) {
            $this->assertSame(0, Shift::count());
        }
        $actor->sites()->attach($site);
        app(OpenShift::class)->handle($actor, 'open', $data);
        $actor->sites()->detach($site);
        $this->expectException(AuthorizationException::class);
        app(OpenShift::class)->handle($actor, 'open', $data);
    }

    public function test_responsible_person_must_be_active_and_assigned_to_the_site(): void
    {
        $site = $this->readySite();
        $actor = $this->actor(sites: [$site]);
        $other = $this->actor([]);
        $period = $this->period($actor);
        $data = ['business_period_id' => $period->id, 'site_id' => $site->id, 'responsible_user_id' => $other->id];
        try {
            app(OpenShift::class)->handle($actor, 'open', $data);
            $this->fail('Unassigned person must reject.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('responsible_user_id', $e->errors());
        }
        $other->sites()->attach($site);
        $result = app(OpenShift::class)->handle($actor, 'open', $data);
        $this->assertSame($other->id, Shift::query()->findOrFail($result['document_id'])->responsible_user_id);
        $this->assertFalse(app(Access::class)->allows($other, 'shifts.open', $site->id));
    }

    public function test_one_site_period_cannot_reopen_even_after_closed_and_previous_active_shift_blocks_next_period(): void
    {
        $site = $this->readySite();
        $actor = $this->actor(sites: [$site]);
        $period = $this->period($actor);
        $data = ['business_period_id' => $period->id, 'site_id' => $site->id];
        $result = app(OpenShift::class)->handle($actor, 'open', $data);
        $shift = Shift::query()->findOrFail($result['document_id']);
        $shift->update(['status' => 'CLOSED', 'closed_by' => $actor->id, 'closed_at' => $shift->opened_at]);
        try {
            app(OpenShift::class)->handle($actor, 'open-twice', $data);
            $this->fail('Closed shift cannot be reopened.');
        } catch (DomainError $e) {
            $this->assertSame('SITE_PERIOD_ALREADY_USED', $e->errorCode);
        }
        $shift->update(['status' => 'COUNTING', 'closed_by' => null, 'closed_at' => null]); // Committed fixture, not a production closing action.
        $next = $this->period($actor, '2026-12-03');
        try {
            app(OpenShift::class)->handle($actor, 'next-open', ['business_period_id' => $next->id, 'site_id' => $site->id]);
            $this->fail('Counting shift must block next opening.');
        } catch (DomainError $e) {
            $this->assertSame('SITE_HAS_ACTIVE_SHIFT', $e->errorCode);
        }
    }

    public function test_skip_records_reason_actor_microsecond_timestamp_and_prevents_opening(): void
    {
        $site = $this->readySite();
        $actor = $this->actor(sites: [$site]);
        $period = $this->period($actor);
        $instant = new DateTimeImmutable('2026-12-02T12:34:56.123456Z');
        $this->app->instance(Clock::class, new class($instant) implements Clock
        {
            public function __construct(private DateTimeImmutable $instant) {}

            public function now(): DateTimeImmutable
            {
                return $this->instant;
            }
        });
        $data = ['business_period_id' => $period->id, 'site_id' => $site->id, 'version' => 2, 'reason' => 'Nghỉ bảo trì'];
        $result = app(SkipPeriodSite::class)->handle($actor, 'skip', $data);
        $this->assertEquals($result, app(SkipPeriodSite::class)->handle($actor, 'skip', $data));
        $participant = $period->participants()->firstOrFail();
        $this->assertSame($actor->id, $participant->skipped_by);
        $this->assertSame('Nghỉ bảo trì', $participant->skip_reason);
        $this->assertSame('2026-12-02 12:34:56.123456', $participant->skipped_at->format('Y-m-d H:i:s.u'));
        $this->expectException(DomainError::class);
        $this->expectExceptionMessage('xác nhận nghỉ');
        app(OpenShift::class)->handle($actor, 'open-skipped', ['business_period_id' => $period->id, 'site_id' => $site->id]);
    }

    public function test_close_requires_all_participating_sites_closed_or_skipped_and_ignores_not_operating(): void
    {
        $closed = $this->readySite();
        $skipped = $this->readySite();
        Site::factory()->create(['opening_status' => 'NOT_READY']);
        $actor = $this->actor(['identity.manage', 'periods.manage', 'shifts.view', 'shifts.open'], [$closed, $skipped]);
        $period = $this->period($actor);
        try {
            app(CloseBusinessPeriod::class)->handle($actor, 'close', ['business_period_id' => $period->id, 'version' => 2]);
            $this->fail('Pending sites must block period close.');
        } catch (DomainError $e) {
            $this->assertSame('PERIOD_HAS_UNFINISHED_SITES', $e->errorCode);
            $this->assertCount(2, $e->details['site_ids']);
        }
        Shift::factory()->closed()->create(['site_id' => $closed->id, 'business_period_id' => $period->id]);
        app(SkipPeriodSite::class)->handle($actor, 'skip', ['business_period_id' => $period->id, 'site_id' => $skipped->id, 'version' => 2, 'reason' => 'Điểm nghỉ']);
        $data = ['business_period_id' => $period->id, 'version' => 3];
        $result = app(CloseBusinessPeriod::class)->handle($actor, 'close-complete', $data);
        $this->assertSame('CLOSED', $result['status']);
        $this->assertEquals($result, app(CloseBusinessPeriod::class)->handle($actor, 'close-complete', $data));
        $this->assertSame($actor->id, $period->fresh()->closed_by);
        $this->expectException(DomainError::class);
        app(ActivateBusinessPeriod::class)->handle($actor, 'reopen-closed', ['business_period_id' => $period->id, 'version' => 4]);
    }

    public function test_skip_cannot_replace_existing_shift_or_repeat_with_a_new_key(): void
    {
        $site = $this->readySite();
        $actor = $this->actor(sites: [$site]);
        $period = $this->period($actor);
        app(OpenShift::class)->handle($actor, 'open', ['business_period_id' => $period->id, 'site_id' => $site->id]);
        $this->expectException(DomainError::class);
        $this->expectExceptionMessage('đã có ca');
        app(SkipPeriodSite::class)->handle($actor, 'skip-open', ['business_period_id' => $period->id, 'site_id' => $site->id, 'version' => 2, 'reason' => 'Nghỉ']);
    }

    public function test_injected_failure_rolls_back_old_period_transition_new_period_audit_and_request(): void
    {
        $actor = $this->actor();
        $old = $this->period($actor);
        $next = $this->period($actor, '2026-12-03', false);
        $count = AuditLog::count();
        $listener = static function (BusinessPeriod $model) use ($next): void {
            if ($model->id === $next->id && $model->status === 'ACTIVE') {
                throw new RuntimeException('injected activation failure');
            }
        };
        Event::listen('eloquent.updated: '.BusinessPeriod::class, $listener);
        try {
            app(ActivateBusinessPeriod::class)->handle($actor, 'activate-fail', ['business_period_id' => $next->id, 'version' => 1]);
            $this->fail('Injected failure must escape.');
        } catch (RuntimeException $e) {
            $this->assertSame('injected activation failure', $e->getMessage());
        } finally {
            Event::forget('eloquent.updated: '.BusinessPeriod::class);
        }
        $this->assertSame('ACTIVE', $old->fresh()->status);
        $this->assertSame('DRAFT', $next->fresh()->status);
        $this->assertSame($count, AuditLog::count());
        $this->assertSame(0, RequestResult::query()->where('request_key', 'activate-fail')->count());
    }

    public function test_version_and_input_allowlist_reject_changes_without_ledger_or_request_effects(): void
    {
        $actor = $this->actor();
        $period = $this->period($actor, activate: false);
        foreach ([['business_period_id' => $period->id, 'version' => 1.1], ['business_period_id' => $period->id, 'version' => 1, 'status' => 'ACTIVE']] as $data) {
            try {
                app(ActivateBusinessPeriod::class)->handle($actor, 'bad', $data);
                $this->fail('Malformed data must fail validation.');
            } catch (ValidationException) {
                $this->assertSame('DRAFT', $period->fresh()->status);
            }
        }
        $this->expectException(DomainError::class);
        $this->expectExceptionMessage('đã thay đổi');
        app(ActivateBusinessPeriod::class)->handle($actor, 'stale', ['business_period_id' => $period->id, 'version' => 2]);
    }

    public function test_open_replay_uses_current_read_permission_after_write_permission_is_removed(): void
    {
        $site = $this->readySite();
        $actor = $this->actor(sites: [$site]);
        $period = $this->period($actor);
        $data = ['business_period_id' => $period->id, 'site_id' => $site->id];
        $first = app(OpenShift::class)->handle($actor, 'read-replay', $data);
        $role = $actor->roles()->firstOrFail();
        $role->permissions()->detach(Permission::where('code', 'shifts.open')->value('id'));
        $this->assertEquals($first, app(OpenShift::class)->handle($actor, 'read-replay', $data));
        try {
            app(OpenShift::class)->handle($actor, 'new-open-denied', $data);
            $this->fail('New command requires write permission.');
        } catch (AuthorizationException) {
            $this->assertSame(1, Shift::count());
        }
        $role->permissions()->detach(Permission::where('code', 'shifts.view')->value('id'));
        $this->expectException(AuthorizationException::class);
        app(OpenShift::class)->handle($actor, 'read-replay', $data);
    }

    public function test_period_replay_uses_current_view_scope_and_skip_cannot_reveal_another_site(): void
    {
        $own = $this->readySite();
        $other = $this->readySite();
        $actor = $this->actor(sites: [$own]);
        $create = ['start_date' => '2026-12-02', 'end_date' => '2026-12-03'];
        $created = app(CreateBusinessPeriod::class)->handle($actor, 'period-read', $create);
        $activation = ['business_period_id' => $created['document_id'], 'version' => 1];
        $active = app(ActivateBusinessPeriod::class)->handle($actor, 'activate-read', $activation);
        $skip = ['business_period_id' => $created['document_id'], 'site_id' => $other->id, 'version' => 2, 'reason' => 'Điểm khác nghỉ'];
        app(SkipPeriodSite::class)->handle($actor, 'skip-other', $skip);
        $actor->roles()->firstOrFail()->permissions()->detach(Permission::where('code', 'periods.manage')->value('id'));
        $this->assertEquals($created, app(CreateBusinessPeriod::class)->handle($actor, 'period-read', $create));
        $this->assertEquals($active, app(ActivateBusinessPeriod::class)->handle($actor, 'activate-read', $activation));
        try {
            app(CreateBusinessPeriod::class)->handle($actor, 'new-period-denied', $create);
            $this->fail('New calendar commands still require management permission.');
        } catch (AuthorizationException) {
            $this->assertSame(0, RequestResult::where('request_key', 'new-period-denied')->count());
        }
        $this->expectException(AuthorizationException::class);
        app(SkipPeriodSite::class)->handle($actor, 'skip-other', $skip);
    }
}
