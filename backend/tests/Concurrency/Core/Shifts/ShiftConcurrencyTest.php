<?php

namespace Tests\Concurrency\Core\Shifts;

use App\Models\AuditLog;
use App\Models\BusinessPeriod;
use App\Models\RequestResult;
use App\Models\Shift;
use Tests\Feature\Core\Shifts\ShiftsTestCase;

class ShiftConcurrencyTest extends ShiftsTestCase
{
    public function test_two_real_connections_activating_same_draft_commit_one_transition(): void
    {
        $actor = $this->actor();
        $period = $this->period($actor, activate: false);
        $outcomes = (new ShiftProcessHarness)->run('activate', ['actor_id' => $actor->id, 'period_id' => $period->id]);
        $this->assertSame('ACTIVE', $outcomes['a']['result']['status']);
        $this->assertSame('VERSION_CONFLICT', $outcomes['b']['error_code']);
        $this->assertSame(1, BusinessPeriod::query()->where('status', 'ACTIVE')->count());
        $this->assertSame(2, $period->fresh()->version);
        $this->assertRaceAtomic($outcomes, 'activate');
    }

    public function test_two_real_connections_opening_site_period_commit_exactly_one_shift(): void
    {
        $site = $this->readySite();
        $actor = $this->actor(sites: [$site]);
        $period = $this->period($actor);
        $outcomes = (new ShiftProcessHarness)->run('open', ['actor_id' => $actor->id, 'period_id' => $period->id, 'site_id' => $site->id]);
        $this->assertSame('OPEN', $outcomes['a']['result']['status']);
        $this->assertSame('SITE_HAS_ACTIVE_SHIFT', $outcomes['b']['error_code']);
        $this->assertSame(1, Shift::query()->where('site_id', $site->id)->count());
        $this->assertRaceAtomic($outcomes, 'open');
    }

    public function test_open_and_skip_contend_on_same_calendar_and_cannot_leave_shift_on_skipped_site(): void
    {
        $site = $this->readySite();
        $actor = $this->actor(sites: [$site]);
        $period = $this->period($actor);
        $outcomes = (new ShiftProcessHarness)->run('open_skip', ['actor_id' => $actor->id, 'period_id' => $period->id, 'site_id' => $site->id]);
        $this->assertSame('OPEN', $outcomes['a']['result']['status']);
        $this->assertSame('SITE_ALREADY_HAS_SHIFT', $outcomes['b']['error_code']);
        $this->assertSame('PARTICIPATING', $period->participants()->firstOrFail()->participation_status);
        $this->assertSame(1, Shift::count());
        $this->assertRaceAtomic($outcomes, 'open_skip');
    }

    public function test_two_real_connections_creating_same_live_date_return_one_period_and_domain_conflict(): void
    {
        $actor = $this->actor();
        $outcomes = (new ShiftProcessHarness)->run('create', ['actor_id' => $actor->id]);
        $this->assertSame('DRAFT', $outcomes['a']['result']['status']);
        $this->assertSame('PERIOD_DATE_EXISTS', $outcomes['b']['error_code']);
        $this->assertSame(1, BusinessPeriod::count());
        $this->assertRaceAtomic($outcomes, 'create');
    }

    public function test_competing_activation_cannot_move_calendar_backwards_after_newer_period_commits(): void
    {
        $actor = $this->actor();
        $first = $this->period($actor, '2026-12-03', false);
        $earlier = $this->period($actor, '2026-12-02', false);
        $outcomes = (new ShiftProcessHarness)->run('activate_backwards', ['actor_id' => $actor->id, 'period_id' => $first->id, 'second_period_id' => $earlier->id]);
        $this->assertSame('ACTIVE', $outcomes['a']['result']['status']);
        $this->assertSame('PERIOD_NOT_NEXT', $outcomes['b']['error_code']);
        $this->assertSame('DRAFT', $earlier->fresh()->status);
        $this->assertSame($first->id, BusinessPeriod::query()->where('status', 'ACTIVE')->value('id'));
        $this->assertRaceAtomic($outcomes, 'activate_backwards');
    }

    /** @param array<string, mixed> $outcomes */
    private function assertRaceAtomic(array $outcomes, string $scenario): void
    {
        $this->assertTrue($outcomes['a']['contention_observed']);
        foreach ($outcomes as $outcome) {
            $this->assertSame(config('crm.schema_profile'), $outcome['schema_profile']);
            $this->assertSame(0, $outcome['transaction_level']);
        }
        $this->assertSame(1, RequestResult::query()->where('request_key', 'race-'.$scenario.'-a')->count());
        $this->assertSame(0, RequestResult::query()->where('request_key', 'race-'.$scenario.'-b')->count());
        $this->assertSame(2, AuditLog::query()->where('request_key', 'race-'.$scenario.'-a')->count());
        $this->assertSame(0, AuditLog::query()->where('request_key', 'race-'.$scenario.'-b')->count());
    }
}
