<?php

declare(strict_types=1);

namespace Tests\Feature\Core\Office;

use App\Models\BusinessPeriod;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Site;
use App\Models\StockLocation;
use App\Models\User;
use App\Modules\Inventory\Actions\BeginStockCount;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CancelBusinessPeriod;
use App\Modules\Shifts\Actions\CloseBusinessPeriod;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use App\Modules\Shifts\Actions\OpenShift;
use App\Modules\Shifts\Actions\SkipPeriodSite;
use App\Support\Clock\Clock;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Core\StockCounts\StockCountTestCase;

/** Native field actions create fixture states only; the Office page exposes calendar reads/create. */
final class BusinessPeriodsPageTest extends StockCountTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->withoutVite();
    }

    public function test_global_calendar_has_five_states_and_coherent_minimal_participant_progress_without_business_writes(): void
    {
        $fixture = $this->calendarFixture();
        $calendar = $this->reader(['periods.manage']);
        $this->actingAs($calendar, 'web');
        $before = $this->businessState();
        $data = $this->data(['period_id' => $fixture['closing']->id]);
        $this->assertTrue($data['capabilities']['manage']);
        $this->assertFalse($data['scope']['partial']);
        $this->assertSame('Tiến độ toàn kỳ', $data['scope']['progress_label']);
        $this->assertSame(['page' => 1, 'last_page' => 2, 'total' => 6, 'per_page' => 5], $data['periods']['pagination']);
        $periods = collect([...$data['periods']['rows'], ...$this->data(['page' => 2])['periods']['rows']]);
        $this->assertEqualsCanonicalizing(['DRAFT', 'ACTIVE', 'CLOSING', 'CLOSED', 'CANCELLED'], $periods->pluck('status')->unique()->values()->all());
        $closing = $periods->where('id', $fixture['closing']->id)->sole();
        $this->assertSame(['participating_count' => 4, 'closed_count' => 1, 'waiting_count' => 3,
            'waiting_site_labels' => [$fixture['sites'][2]->name, $fixture['sites'][3]->name], 'waiting_more_count' => 1], $closing['progress']);
        $this->assertSame(['page' => 1, 'last_page' => 2, 'total' => 6, 'per_page' => 4], $data['participants']['pagination']);
        $participants = collect([...$data['participants']['rows'], ...$this->data(['period_id' => $fixture['closing']->id, 'participant_page' => 2])['participants']['rows']]);
        $this->assertEqualsCanonicalizing(['CLOSED', 'OPEN', 'NOT_OPEN', 'COUNTING', 'SKIPPED', 'NOT_OPERATING'], $participants->pluck('status')->all());
        $this->assertTrue($participants->every(fn ($row) => $row['can_view_shift'] === false));
        $selectedOffPage = $this->data(['page' => 2]);
        $this->assertSame($fixture['active']->id, $selectedOffPage['selected_period_id']);
        $this->assertSame($fixture['active']->id, $selectedOffPage['participants']['period_id']);
        $this->assertFalse(collect($selectedOffPage['periods']['rows'])->contains('id', $fixture['active']->id));
        $frozen = $this->data(['period_id' => $fixture['closed']->id]);
        $this->assertSame('NOT_OPERATING', collect($frozen['participants']['rows'])->where('site_id', $this->site->id)->sole()['participation_status']);
        $this->assertSame(0, $periods->where('id', $fixture['closed']->id)->sole()['progress']['participating_count']);
        $serialized = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        foreach (['responsible_user', 'opened_by', 'created_by', 'cash_session', 'stock_count_id', 'cutoff_sales_amount', 'unit_cost', 'source_manifest'] as $private) {
            $this->assertStringNotContainsString('"'.$private, $serialized);
        }
        $this->assertStringNotContainsString('Nhân viên không được tiết lộ', $serialized);
        $this->get('/crm/business-periods')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Crm/BusinessPeriods', false)->where('canManagePeriods', true)->has('user.name')->etc());
        $this->assertSame($before, $this->businessState());
    }

    public function test_scoped_reader_denominator_and_selection_reveal_only_assigned_participants_and_validate_queries(): void
    {
        $fixture = $this->calendarFixture();
        $reader = $this->reader(['shifts.view'], [$this->site, $fixture['sites'][3], $fixture['sites'][5], $fixture['sites'][6]]);
        $this->actingAs($reader, 'web');
        $data = $this->data(['period_id' => $fixture['closing']->id]);
        $this->assertFalse($data['capabilities']['manage']);
        $this->assertTrue($data['scope']['partial']);
        $this->assertSame('Phạm vi quyền: Tất cả sạp được phân quyền', $data['scope']['label']);
        $this->assertSame('Tiến độ theo sạp được phân quyền', $data['scope']['progress_label']);
        $progress = collect($data['periods']['rows'])->where('id', $fixture['closing']->id)->sole()['progress'];
        $this->assertSame(['participating_count' => 2, 'closed_count' => 1, 'waiting_count' => 1,
            'waiting_site_labels' => [$fixture['sites'][3]->name], 'waiting_more_count' => 0], $progress);
        $this->assertSame(4, $data['participants']['pagination']['total']);
        $this->assertTrue(collect($data['participants']['rows'])->every(fn ($row) => $row['can_view_shift']));
        $this->assertFalse(collect($data['periods']['rows'])->contains(fn ($row) => $row['can_manage']));
        $serialized = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        foreach ([$fixture['sites'][2]->name, $fixture['sites'][4]->name] as $hiddenName) {
            $this->assertStringNotContainsString($hiddenName, $serialized);
        }
        foreach (['page=0', 'page=1.5', 'participant_page=-1', 'period_id=not-a-uuid', 'sort=label'] as $query) {
            $this->getJson('/crm/business-periods/data?'.$query)->assertUnprocessable();
        }
        $this->getJson('/crm/business-periods/data?period_id='.Str::uuid())->assertNotFound();
        $unrelated = Site::factory()->create();
        $this->actingAs($this->reader(['shifts.view'], [$unrelated]), 'web');
        $empty = $this->data();
        $this->assertSame([], $empty['periods']['rows']);
        $this->assertSame(0, $empty['periods']['pagination']['total']);
        $this->assertNull($empty['selected_period_id']);
        $this->assertSame([], $empty['participants']['rows']);
        $this->getJson('/crm/business-periods/data?period_id='.$fixture['closing']->id)->assertNotFound();
        $this->actingAs($this->reader(['stock.view'], [$this->site]), 'web');
        $this->getJson('/crm/business-periods/data')->assertForbidden();
        $this->getJson('/crm/business-periods')->assertForbidden();
    }

    public function test_calendar_selection_and_period_statuses_use_one_snapshot_during_native_activation(): void
    {
        $first = $this->createPeriod('2026-12-01', 'snapshot-first', true);
        $next = $this->createPeriod('2026-12-02', 'snapshot-next');
        $changed = false;
        DB::listen(function (QueryExecuted $event) use ($next, &$changed): void {
            if (! $changed && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `business_periods`')) {
                $changed = true;
                app(ActivateBusinessPeriod::class)->handle($this->actor, 'snapshot-activate', ['business_period_id' => $next->id, 'version' => 1]);
            }
        });
        $this->actingAs($this->reader(['periods.manage']), 'web');
        $old = $this->data();
        $this->assertTrue($changed);
        $this->assertSame($first->id, $old['selected_period_id']);
        $this->assertSame($first->id, $old['participants']['period_id']);
        $this->assertSame('ACTIVE', collect($old['periods']['rows'])->where('id', $first->id)->sole()['status']);
        $this->assertSame('DRAFT', collect($old['periods']['rows'])->where('id', $next->id)->sole()['status']);
        $new = $this->data();
        $this->assertSame($next->id, $new['selected_period_id']);
        $this->assertSame('CLOSING', collect($new['periods']['rows'])->where('id', $first->id)->sole()['status']);
        $this->assertSame('ACTIVE', collect($new['periods']['rows'])->where('id', $next->id)->sole()['status']);
    }

    public function test_current_calendar_grants_and_account_state_are_rechecked_after_snapshot(): void
    {
        $period = $this->createPeriod('2026-12-02', 'revoke');
        $calendar = $this->reader(['periods.manage']);
        $role = $calendar->roles()->sole();
        $revoked = false;
        DB::listen(function (QueryExecuted $event) use ($role, &$revoked): void {
            if (! $revoked && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `business_periods`')) {
                $revoked = true;
                $role->permissions()->detach();
            }
        });
        $this->actingAs($calendar, 'web');
        $response = $this->getJson('/crm/business-periods/data')->assertForbidden();
        $this->assertTrue($revoked);
        $this->assertStringNotContainsString($period->id, $response->getContent());
        $calendar = $this->reader(['periods.manage']);
        $disabled = false;
        DB::listen(function (QueryExecuted $event) use ($calendar, &$disabled): void {
            if (! $disabled && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `business_periods`')) {
                $disabled = true;
                DB::table('users')->where('id', $calendar->id)->update(['is_active' => false]);
            }
        });
        $this->actingAs($calendar, 'web')->getJson('/crm/business-periods/data')->assertForbidden();
        $this->assertTrue($disabled);
    }

    /** @return array<string,mixed> */
    private function calendarFixture(): array
    {
        $this->actor->update(['name' => 'Nhân viên không được tiết lộ']);
        $this->site->update(['code' => 'ST4-1', 'name' => 'Sạp ST4 1']);
        $sites = [1 => $this->site];
        for ($number = 2; $number <= 6; $number++) {
            $sites[$number] = Site::factory()->create(['code' => 'ST4-'.$number, 'name' => 'Sạp ST4 '.$number,
                'is_active' => $number !== 6, 'opening_status' => $number === 6 ? 'NOT_READY' : 'READY_TO_OPERATE']);
            if ($number !== 6) {
                $sites[$number]->update(['ready_at' => app(Clock::class)->now()]);
            }
            $this->actor->sites()->attach($sites[$number]);
        }
        $closed = $this->createPeriod('2026-12-01', 'closed', true);
        foreach (range(2, 5) as $number) {
            $this->skip($closed, $sites[$number], 'closed-'.$number);
        }
        app(CloseBusinessPeriod::class)->handle($this->actor, 'close-closed', ['business_period_id' => $closed->id, 'version' => $closed->fresh()->version]);
        $this->stock([]);
        $closing = BusinessPeriod::query()->where('start_date', '2026-12-02')->sole();
        $this->closeCount($this->approveCount($this->saveCount($this->beginCount())));
        $this->open($closing, $sites[2], 'open');
        StockLocation::factory()->create(['site_id' => $sites[4]->id]);
        $counting = $this->open($closing, $sites[4], 'counting');
        app(BeginStockCount::class)->handle($this->actor, 'begin-other', ['site_id' => $sites[4]->id, 'expected_shift_id' => $counting['document_id'], 'version' => 1]);
        $this->skip($closing, $sites[5], 'current-skip');
        $active = $this->createPeriod('2026-12-03', 'active', true);
        $this->createPeriod('2026-12-04', 'draft');
        $cancelled = $this->createPeriod('2026-12-05', 'cancelled');
        app(CancelBusinessPeriod::class)->handle($this->actor, 'cancel-period', ['business_period_id' => $cancelled->id, 'version' => 1]);
        $this->createPeriod('2026-12-06', 'future-draft');

        return compact('closed', 'closing', 'active', 'sites');
    }

    private function createPeriod(string $date, string $key, bool $activate = false): BusinessPeriod
    {
        $saved = app(CreateBusinessPeriod::class)->handle($this->actor, 'period-create-'.$key, ['start_date' => $date,
            'end_date' => (new \DateTimeImmutable($date))->modify('+1 day')->format('Y-m-d')]);
        if ($activate) {
            app(ActivateBusinessPeriod::class)->handle($this->actor, 'period-activate-'.$key, ['business_period_id' => $saved['document_id'], 'version' => 1]);
        }

        return BusinessPeriod::query()->findOrFail($saved['document_id']);
    }

    private function skip(BusinessPeriod $period, Site $site, string $key): void
    {
        app(SkipPeriodSite::class)->handle($this->actor, 'period-skip-'.$key, ['business_period_id' => $period->id,
            'site_id' => $site->id, 'version' => $period->fresh()->version, 'reason' => 'Sạp xác nhận nghỉ trong kỳ']);
    }

    /** @return array<string,mixed> */
    private function open(BusinessPeriod $period, Site $site, string $key): array
    {
        return app(OpenShift::class)->handle($this->actor, 'period-open-'.$key, ['business_period_id' => $period->id, 'site_id' => $site->id]);
    }

    /** @param list<string> $permissions
     * @param  list<Site>  $sites
     */
    private function reader(array $permissions, array $sites = []): User
    {
        $user = User::factory()->create();
        $role = Role::factory()->create();
        $role->permissions()->sync(Permission::query()->whereIn('code', $permissions)->pluck('id'));
        $user->roles()->attach($role);
        $user->sites()->attach(array_map(fn (Site $site) => $site->id, $sites));

        return $user;
    }

    /** @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    private function data(array $filters = []): array
    {
        return $this->getJson('/crm/business-periods/data?'.http_build_query($filters))->assertOk()->json();
    }

    /** @return array<string,string> */
    private function businessState(): array
    {
        $state = [];
        foreach (['business_periods', 'business_period_sites', 'shifts', 'stock_counts', 'request_results', 'audit_logs', 'stock_events', 'stock_movements', 'stock_balances'] as $table) {
            $rows = DB::table($table)->get()->map(fn ($record) => json_encode((array) $record, JSON_THROW_ON_ERROR))->sort()->values()->all();
            $state[$table] = hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR));
        }

        return $state;
    }
}
