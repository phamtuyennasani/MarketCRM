<?php

namespace Tests\Feature\Core\Shifts;

use App\Models\BusinessPeriod;
use App\Models\BusinessPeriodSite;
use App\Models\Shift;
use App\Models\Site;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SchemaTest extends TestCase
{
    public function test_calendar_lock_is_one_seeded_singleton_row_and_cannot_accept_another_slot(): void
    {
        $this->assertSame([1], DB::table('calendar_locks')->pluck('id')->all());
        $this->assertDatabaseRejects(fn () => DB::table('calendar_locks')->insert(['id' => 2]), 3819);
    }

    public function test_period_active_slot_is_generated_and_unique_while_closing_can_coexist(): void
    {
        $first = BusinessPeriod::factory()->active()->create();
        $this->assertDatabaseRejects(fn () => BusinessPeriod::factory()->active()->create(), 1062);
        $first->update(['status' => 'CLOSING']);
        $next = BusinessPeriod::factory()->active()->create();
        $this->assertSame(1, (int) DB::table('business_periods')->where('id', $next->id)->value('active_slot'));
        $this->assertNull(DB::table('business_periods')->where('id', $first->id)->value('active_slot'));
        $this->assertDatabaseRejects(fn () => $first->update(['status' => 'active']), 3819);
    }

    public function test_live_period_label_is_unique_adjacent_dates_are_valid_and_cancelled_date_can_be_reused(): void
    {
        $first = BusinessPeriod::factory()->create(['start_date' => '2026-12-02', 'end_date' => '2026-12-03']);
        $this->assertDatabaseRejects(fn () => BusinessPeriod::factory()->create(['start_date' => '2026-12-02', 'end_date' => '2026-12-03']), 1062);
        $this->assertDatabaseRejects(fn () => BusinessPeriod::factory()->create(['start_date' => '2026-12-04', 'end_date' => '2026-12-06']), 3819);
        $adjacent = BusinessPeriod::factory()->create(['start_date' => '2026-12-03', 'end_date' => '2026-12-04']);
        $this->assertSame('2026-12-03', $adjacent->start_date->format('Y-m-d'));
        $first->update(['status' => 'CANCELLED']);
        $replacement = BusinessPeriod::factory()->create(['start_date' => '2026-12-02', 'end_date' => '2026-12-03']);
        $this->assertNotSame($first->id, $replacement->id);
    }

    public function test_one_open_or_counting_shift_per_site_and_one_shift_per_period_even_after_closed(): void
    {
        $site = Site::factory()->create();
        $shift = Shift::factory()->create(['site_id' => $site->id]);
        $this->assertDatabaseRejects(fn () => Shift::factory()->counting()->create(['site_id' => $site->id]), 1062);
        $shift->update(['status' => 'CLOSED', 'closed_by' => $shift->opened_by, 'closed_at' => $shift->opened_at]);
        $this->assertDatabaseRejects(fn () => Shift::factory()->closed()->create(['site_id' => $site->id, 'business_period_id' => $shift->business_period_id]), 1062);
        $otherPeriod = Shift::factory()->closed()->create(['site_id' => $site->id]);
        $this->assertNotSame($shift->business_period_id, $otherPeriod->business_period_id);
        $this->assertNull(DB::table('shifts')->where('id', $otherPeriod->id)->value('active_site_id'));
    }

    public function test_shift_requires_its_site_to_belong_to_the_same_period_snapshot(): void
    {
        $shift = Shift::factory()->create();
        $otherSite = Site::factory()->create();
        $this->assertDatabaseRejects(fn () => DB::table('shifts')->where('id', $shift->id)->update(['site_id' => $otherSite->id]), 1452);
        $this->assertDatabaseRejects(fn () => DB::table('business_period_sites')->where('business_period_id', $shift->business_period_id)->where('site_id', $shift->site_id)->delete(), 1451);
    }

    public function test_skip_requires_reason_actor_time_and_period_site_cannot_be_duplicated(): void
    {
        $participation = BusinessPeriodSite::factory()->create();
        $this->assertDatabaseRejects(fn () => $participation->update(['participation_status' => 'SKIPPED']), 3819);
        $this->assertDatabaseRejects(fn () => BusinessPeriodSite::factory()->create(['business_period_id' => $participation->business_period_id, 'site_id' => $participation->site_id]), 1062);
        $skipped = BusinessPeriodSite::factory()->skipped()->create();
        $this->assertSame('SKIPPED', $skipped->participation_status);
        $this->assertNotNull($skipped->skipped_by);
    }

    public function test_actual_mysql_generated_columns_uuid_collations_and_datetime_precision_match_contract(): void
    {
        foreach (['business_periods' => ['active_slot', 'live_start_date'], 'shifts' => ['active_site_id']] as $table => $columns) {
            foreach ($columns as $column) {
                $metadata = DB::selectOne('SELECT EXTRA, GENERATION_EXPRESSION FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$table, $column]);
                $this->assertStringContainsString('STORED GENERATED', $metadata->EXTRA);
                $this->assertNotEmpty($metadata->GENERATION_EXPRESSION);
            }
        }
        foreach (['business_periods', 'business_period_sites', 'shifts'] as $table) {
            foreach (DB::select('SELECT COLUMN_NAME, DATA_TYPE, CHARACTER_MAXIMUM_LENGTH, COLLATION_NAME, DATETIME_PRECISION FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$table]) as $column) {
                if ($column->COLUMN_NAME === 'id' || str_ends_with($column->COLUMN_NAME, '_id') || in_array($column->COLUMN_NAME, ['created_by', 'activated_by', 'closed_by', 'skipped_by', 'opened_by'], true)) {
                    $this->assertSame('char', $column->DATA_TYPE, $table.'.'.$column->COLUMN_NAME);
                    $this->assertSame(36, $column->CHARACTER_MAXIMUM_LENGTH);
                    $this->assertSame('ascii_bin', $column->COLLATION_NAME);
                }
                if (str_ends_with($column->COLUMN_NAME, '_at')) {
                    $this->assertSame('datetime', $column->DATA_TYPE, $table.'.'.$column->COLUMN_NAME);
                    $this->assertSame(6, $column->DATETIME_PRECISION);
                }
            }
        }
        $rules = DB::select("SELECT DELETE_RULE, UPDATE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME IN ('business_periods','business_period_sites','shifts')");
        $this->assertNotEmpty($rules);
        foreach ($rules as $rule) {
            $this->assertSame('RESTRICT', $rule->DELETE_RULE);
            $this->assertSame('RESTRICT', $rule->UPDATE_RULE);
        }
        $shift = Shift::factory()->create(['opened_at' => '2026-12-02 01:02:03.123456']);
        $this->assertSame('123456', $shift->fresh()->opened_at->format('u'));
        $this->assertDatabaseRejects(fn () => DB::table('business_periods')->where('id', $shift->business_period_id)->update(['id' => (string) Str::uuid()]), 1451);
    }

    private function assertDatabaseRejects(Closure $write, int $errno): void
    {
        try {
            $write();
            $this->fail('MySQL must reject an invalid schema write.');
        } catch (QueryException $exception) {
            $this->assertSame($errno, (int) ($exception->errorInfo[1] ?? 0), $exception->getMessage());
        }
    }
}
