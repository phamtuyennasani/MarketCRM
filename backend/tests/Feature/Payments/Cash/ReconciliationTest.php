<?php

namespace Tests\Feature\Payments\Cash;

use App\Models\CashEvent;
use App\Models\CashSourceUse;
use App\Models\User;
use App\Modules\Cash\Actions\FundCashSession;
use App\Modules\Cash\Queries\CashReconciliation;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

class ReconciliationTest extends CashTestCase
{
    public function test_cash_cli_reads_one_snapshot_and_reports_no_changes_with_confirmed_unused_source(): void
    {
        $this->active();
        $this->openCash();
        $this->confirmedSource();
        $before = $this->cashCounts();
        $this->assertSame(0, Artisan::call('crm:reconcile-cash'));
        $this->assertStringContainsString('khớp nguồn và sổ', Artisan::output());
        $this->assertSame($before, $this->cashCounts());
        $this->assertSame(0, DB::connection('mysql_report')->transactionLevel());
        $this->assertFalse(DB::connection('mysql_report')->getPdo()->inTransaction());
    }

    public function test_committed_posting_use_is_an_error_even_when_current_projection_matches_existing_events(): void
    {
        $this->active();
        $session = $this->openCash();
        $source = $this->confirmedSource();
        CashSourceUse::query()->create(['cash_source_id' => $source->id, 'cash_session_id' => $session->id, 'site_id' => $session->site_id,
            'shift_id' => $session->shift_id, 'business_period_id' => $session->business_period_id, 'purpose' => 'FUNDING', 'amount' => $source->confirmed_amount,
            'status' => 'POSTING', 'actor_id' => $this->actor->id, 'posted_at' => now()]);
        $result = app(CashReconciliation::class)->reconcile();
        $this->assertFalse($result['ok']);
        $this->assertContains('CASH_USE_NOT_POSTED', array_column($result['mismatches'], 'code'));
        $this->assertSame('0', $session->fresh()->posted_balance);
        $this->assertSame(1, Artisan::call('crm:reconcile-cash'));
    }

    public function test_equal_and_opposite_use_corruption_is_detected_despite_identical_event_and_projection_totals(): void
    {
        $this->active();
        $session = $this->openCash();
        $one = $this->confirmedSource('100', 'fund-one');
        $two = $this->confirmedSource('200', 'fund-two');
        app(FundCashSession::class)->handle($this->actor, 'fund-one-command', $this->fundInput($session, $one));
        app(FundCashSession::class)->handle($this->actor, 'fund-two-command', $this->fundInput($session->fresh(), $two));
        DB::table('cash_source_uses')->where('cash_source_id', $one->id)->update(['amount' => '99']);
        DB::table('cash_source_uses')->where('cash_source_id', $two->id)->update(['amount' => '201']);
        $this->assertSame('300', $session->fresh()->posted_balance);
        $this->assertEquals(300, CashEvent::sum('signed_amount'));
        $result = app(CashReconciliation::class)->reconcile();
        $this->assertFalse($result['ok']);
        $this->assertSame(2, count(array_filter($result['mismatches'], fn (array $row): bool => $row['code'] === 'CASH_USE_SOURCE_AMOUNT')));
    }

    public static function corruptions(): array
    {
        return ['projection' => ['PROJECTION', 'CASH_SESSION_PROJECTION'], 'actor' => ['ACTOR', 'CASH_USE_EVENT_SCOPE'],
            'missing opening link' => ['OPENING_AMOUNT', 'CASH_OPENING_USES_TOTAL']];
    }

    #[DataProvider('corruptions')]
    public function test_cross_table_invariants_are_checked_independently_of_a_valid_fk(string $kind, string $expected): void
    {
        $this->active();
        $source = $this->confirmedSource('100');
        $session = $this->openCash('100', [$source->id]);
        if ($kind === 'PROJECTION') {
            DB::table('cash_sessions')->where('id', $session->id)->update(['posted_balance' => '101']);
        } elseif ($kind === 'ACTOR') {
            DB::table('cash_events')->where('id', $session->opening_event_id)->update(['actor_id' => User::factory()->create()->id]);
        } else {
            DB::table('cash_sessions')->where('id', $session->id)->update(['opening_amount' => '101']);
        }
        $result = app(CashReconciliation::class)->reconcile();
        $this->assertFalse($result['ok']);
        $this->assertContains($expected, array_column($result['mismatches'], 'code'));
    }
}
