<?php

namespace Tests\Concurrency\Payments\Cash;

use App\Models\CashEvent;
use App\Models\CashSession;
use App\Models\CashSourceUse;
use App\Models\RequestResult;
use App\Modules\Cash\Queries\CashReconciliation;
use Tests\Feature\Payments\Cash\CashTestCase;

class CashConcurrencyTest extends CashTestCase
{
    public function test_two_opens_use_one_confirmed_source_once_and_create_one_complete_session(): void
    {
        $this->active();
        $source = $this->confirmedSource('100');
        $race = (new CashProcessHarness)->run('opening_opening', $this->parameters($source->id));
        $this->assertSame('100', $race['a']['result']['posted_balance']);
        $this->assertSame('SITE_HAS_ACTIVE_SHIFT', $race['b']['error_code']);
        $this->assertSame(1, CashSession::count());
        $this->assertSame(1, CashEvent::count());
        $this->assertSame(1, CashSourceUse::count());
        $this->assertRace($race, 'opening_opening');
    }

    public function test_fund_waiting_for_opening_commit_cannot_reuse_the_opening_source(): void
    {
        $this->active();
        $source = $this->confirmedSource('100');
        $race = (new CashProcessHarness)->run('opening_fund', $this->parameters($source->id));
        $this->assertSame('100', $race['a']['result']['posted_balance']);
        $this->assertSame('CASH_SOURCE_USED', $race['b']['error_code']);
        $this->assertSame(1, CashEvent::count());
        $this->assertSame(1, CashSourceUse::count());
        $this->assertRace($race, 'opening_fund');
    }

    public function test_funding_wins_before_a_new_open_and_the_active_old_shift_prevents_another_cash_session(): void
    {
        $this->active();
        $session = $this->openCash();
        $source = $this->confirmedSource('100');
        $race = (new CashProcessHarness)->run('fund_opening', [...$this->parameters($source->id), 'fund_input' => $this->fundInput($session, $source)]);
        $this->assertSame('100', $race['a']['result']['posted_balance']);
        $this->assertSame('SITE_HAS_ACTIVE_SHIFT', $race['b']['error_code']);
        $this->assertSame(1, CashSession::count());
        $this->assertSame(2, CashEvent::count());
        $this->assertSame(1, CashSourceUse::query()->where('cash_source_id', $source->id)->count());
        $this->assertRace($race, 'fund_opening');
    }

    public function test_competing_funding_keys_do_not_duplicate_a_source_event_or_projection(): void
    {
        $this->active();
        $session = $this->openCash();
        $source = $this->confirmedSource('100');
        $race = (new CashProcessHarness)->run('fund_fund', [...$this->parameters($source->id), 'fund_input' => $this->fundInput($session, $source)]);
        $this->assertSame('100', $race['a']['result']['posted_balance']);
        $this->assertSame('CASH_SESSION_VERSION_CONFLICT', $race['b']['error_code']);
        $this->assertSame('100', $session->fresh()->posted_balance);
        $this->assertSame(1, CashEvent::query()->where('event_type', 'FUNDING')->count());
        $this->assertRace($race, 'fund_fund');
    }

    public function test_reconcile_keeps_sources_uses_events_and_projection_in_one_read_only_snapshot_during_funding(): void
    {
        $this->active();
        $session = $this->openCash();
        $source = $this->confirmedSource('100');
        $race = (new CashProcessHarness)->run('snapshot_fund', [...$this->parameters($source->id), 'fund_input' => $this->fundInput($session, $source)]);
        $this->assertTrue($race['a']['snapshot_observed']);
        $this->assertTrue($race['a']['result']['ok']);
        $this->assertSame(1, $race['a']['result']['counts']['events']);
        $this->assertSame(1, $race['a']['result']['counts']['uses']);
        $this->assertSame('100', $race['b']['result']['posted_balance']);
        $this->assertSame(2, CashEvent::count());
        foreach ($race as $outcome) {
            $this->assertSame(0, $outcome['transaction_level']);
            $this->assertSame(0, $outcome['report_transaction_level']);
            $this->assertSame(hash_file('sha256', __DIR__.'/worker.php'), $outcome['worker_sha256']);
        }
        $this->assertTrue(app(CashReconciliation::class)->reconcile()['ok']);
    }

    private function parameters(string $sourceId): array
    {
        return ['actor_id' => $this->actor->id, 'site_id' => $this->site->id, 'period_id' => $this->batch->effective_business_period_id,
            'source_id' => $sourceId, 'opening_amount' => '100'];
    }

    private function assertRace(array $race, string $scenario): void
    {
        $this->assertTrue($race['a']['contention_observed']);
        $this->assertContains($race['a']['contention_kind'], ['SITE_FOR_UPDATE', 'CALENDAR_FOR_UPDATE', 'SITE_FK_DURING_REQUEST_CLAIM']);
        $this->assertNotSame($race['a']['connection_id'], $race['b']['connection_id']);
        foreach ($race as $outcome) {
            $this->assertSame('full', $outcome['schema_profile']);
            $this->assertSame(0, $outcome['transaction_level']);
            $this->assertSame(hash_file('sha256', __DIR__.'/worker.php'), $outcome['worker_sha256']);
        }
        $this->assertSame(1, RequestResult::query()->where('request_key', 'cash-race-'.$scenario.'-a')->count());
        $this->assertSame(0, RequestResult::query()->where('request_key', 'cash-race-'.$scenario.'-b')->count());
        $this->assertSame(0, CashSourceUse::query()->where('status', 'POSTING')->count());
        $this->assertSame(0, CashSession::query()->where('state', 'POSTING')->count());
        $this->assertTrue(app(CashReconciliation::class)->reconcile()['ok']);
    }
}
