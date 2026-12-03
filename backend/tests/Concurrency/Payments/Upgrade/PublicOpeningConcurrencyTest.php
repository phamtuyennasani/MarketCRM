<?php

declare(strict_types=1);

namespace Tests\Concurrency\Payments\Upgrade;

use App\Models\CashHandoverLine;
use App\Models\CashSession;
use App\Models\CashSourceUse;
use App\Models\RequestResult;
use App\Modules\Cash\Queries\CashReconciliation;
use App\Modules\Payments\CashClose\Actions\CreateCashHandover;
use App\Modules\Payments\CashClose\Actions\ReceiveCashHandover;
use App\Modules\Payments\CashClose\Actions\SendCashHandover;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use App\Support\Commands\CanonicalPayload;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Payments\CashClose\CashCloseCommandTestCase;

final class PublicOpeningConcurrencyTest extends CashCloseCommandTestCase
{
    public function test_two_public_opens_consume_one_actual_handover_source_and_open_only_one_cash_session(): void
    {
        $parameters = $this->parameters();
        $race = (new PublicOpeningProcessHarness)->run('open_open', $parameters);
        $this->assertSame('500000', $race['a']['result']['cash_session']['posted_balance']);
        $this->assertSame('SITE_HAS_ACTIVE_SHIFT', $race['b']['error_code']);
        $this->assertSame(2, CashSession::count());
        $this->assertSame(1, CashSourceUse::query()->where('cash_source_id', $parameters['source_id'])->count());
        $this->assertSame(0, RequestResult::query()->where('request_key', 'b19-race-open_open-b')->count());
        $this->assertRace($race);
    }

    public function test_same_public_opening_key_waits_for_commit_then_returns_the_original_session(): void
    {
        $parameters = $this->parameters();
        $race = (new PublicOpeningProcessHarness)->run('same_key', $parameters);
        $canonical = app(CanonicalPayload::class);
        $this->assertSame($canonical->hash($race['a']['result']), $canonical->hash($race['b']['result']));
        $this->assertSame(1, RequestResult::query()->where('operation', 'shifts.open')->where('request_key', 'b19-race-same-key')->count());
        $this->assertSame(1, CashSourceUse::query()->where('cash_source_id', $parameters['source_id'])->count());
        $this->assertRace($race);
    }

    public function test_funding_waiting_for_public_open_cannot_use_its_handover_source_again(): void
    {
        $parameters = $this->parameters();
        $race = (new PublicOpeningProcessHarness)->run('open_fund', $parameters);
        $this->assertSame('500000', $race['a']['result']['cash_session']['posted_balance']);
        $this->assertSame('CASH_SOURCE_USED', $race['b']['error_code']);
        $this->assertSame(1, CashSourceUse::query()->where('cash_source_id', $parameters['source_id'])->count());
        $this->assertRace($race);
    }

    #[DataProvider('revocations')]
    public function test_public_open_rechecks_current_admission_after_another_process_releases_the_site(string $scenario, string $expected): void
    {
        $parameters = $this->parameters();
        $before = CashSession::count();
        $race = (new PublicOpeningProcessHarness)->run($scenario, $parameters);
        $this->assertSame($expected, $race['b']['error_code']);
        $this->assertSame($before, CashSession::count());
        $this->assertSame(0, CashSourceUse::query()->where('cash_source_id', $parameters['source_id'])->count());
        $this->assertSame(0, RequestResult::query()->where('request_key', 'b19-race-'.$scenario.'-b')->count());
        $this->assertRace($race);
    }

    /** @return array<string,array{string,string}> */
    public static function revocations(): array
    {
        return ['open permission' => ['revoke_open', 'AUTHORIZATION_DENIED'], 'cash read permission' => ['revoke_cash', 'AUTHORIZATION_DENIED'],
            'site financial admission' => ['disable_site', 'PAYMENTS_SITE_NOT_ACTIVE']];
    }

    /** @return array<string,mixed> */
    private function parameters(): array
    {
        $this->prepareCheckout();
        $this->collect('500000');
        $count = $this->closeCashCount($this->beginCashCount());
        $handover = app(CreateCashHandover::class)->handle($this->actor, 'b19-race-handover-create', ['cash_count_id' => $count->id, 'expected_version' => $count->version]);
        app(SendCashHandover::class)->handle($this->actor, 'b19-race-handover-send', ['handover_id' => $handover['document_id'], 'expected_version' => 1,
            'lines' => [['destination_type' => 'NEXT_SHIFT', 'recipient_id' => $this->actor->id, 'amount' => '500000']]]);
        $line = CashHandoverLine::query()->where('handover_id', $handover['document_id'])->sole();
        $received = app(ReceiveCashHandover::class)->handle($this->actor, 'b19-race-handover-receive', ['handover_line_id' => $line->id,
            'expected_version' => 1, 'actual_amount' => '500000', 'same_keeper_recount' => true, 'evidence_note' => 'Đếm và nhận thực tế tiền bàn giao cho ca tiếp theo.']);
        $period = app(CreateBusinessPeriod::class)->handle($this->actor, 'b19-race-next-period', ['start_date' => '2026-12-05', 'end_date' => '2026-12-06']);
        app(ActivateBusinessPeriod::class)->handle($this->actor, 'b19-race-next-activate', ['business_period_id' => $period['document_id'], 'version' => 1]);

        return ['actor_id' => $this->actor->id, 'site_id' => $this->site->id, 'period_id' => $period['document_id'],
            'source_id' => $received['cash_source_id'], 'opening_amount' => '500000'];
    }

    /** @param array<string,array<string,mixed>> $race */
    private function assertRace(array $race): void
    {
        $this->assertNotSame($race['a']['process_id'], $race['b']['process_id']);
        $this->assertNotSame($race['a']['connection_id'], $race['b']['connection_id']);
        $this->assertTrue($race['a']['contention_observed']);
        $this->assertContains($race['a']['contention_kind'], ['REQUEST_CLAIM_WAIT_UNDER_SITE_LOCK', 'CALENDAR_OR_SITE_FOR_UPDATE']);
        foreach ($race as $outcome) {
            $this->assertSame(0, $outcome['transaction_level']);
            $this->assertSame(0, $outcome['report_transaction_level']);
            $this->assertSame(1, $outcome['foreign_key_checks']);
            $this->assertSame(hash_file('sha256', __DIR__.'/public-opening-worker.php'), $outcome['worker_sha256']);
        }
        $this->assertTrue(app(CashReconciliation::class)->reconcile()['ok']);
    }
}
