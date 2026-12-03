<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Reporting;

use App\Models\AuditLog;
use App\Models\CustomerSiteAccount;
use App\Models\RequestResult;
use App\Modules\Reporting\Financial\Queries\FinancialReportQuery;
use App\Support\Clock\Clock;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Payments\Opening\OpeningTestCase;
use Tests\Unit\Shared\FrozenClock;

final class DebtWindowReadinessTest extends OpeningTestCase
{
    public function test_a_later_legacy_opening_does_not_turn_an_earlier_unknown_reporting_window_into_known_zero(): void
    {
        $this->frozen();
        $legacyPeriod = $this->batch->legacy_business_period_id;
        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-05T10:00:00Z')));
        $this->opening('1000000', 'b18-later-opening');
        $query = app(FinancialReportQuery::class);
        $scope = ['site_ids' => [$this->site->id], 'customer_id' => $this->customer->id, 'as_of' => '2026-12-05T10:00:00Z'];
        $before = $this->financialDigests();

        $current = $query->read($this->actor, 'pay_receivables', $scope);
        $dates = $query->read($this->actor, 'pay_receivables', [...$scope,
            'from_at' => '2026-12-02T00:00:00Z', 'to_at' => '2026-12-03T00:00:00Z']);
        $period = $query->read($this->actor, 'pay_receivables', [...$scope, 'business_period_id' => $legacyPeriod]);

        $this->assertSame($before, $this->financialDigests());
        $this->assertSame([true, '1000000'], [$current['rows'][0]['available'], $current['rows'][0]['closing_amount']]);
        $this->assertSame([
            'dates' => [false, null, false, 1],
            'period' => [false, null, false, 1],
        ], [
            'dates' => [$dates['rows'][0]['available'], $dates['rows'][0]['closing_amount'], $dates['summary']['complete'], $dates['summary']['unknown_accounts']],
            'period' => [$period['rows'][0]['available'], $period['rows'][0]['closing_amount'], $period['summary']['complete'], $period['summary']['unknown_accounts']],
        ]);
    }

    /** @return array<string,array{string,string,bool,string}> */
    public static function completionEdges(): array
    {
        return [
            'initialization at exclusive end' => ['2026-12-03T00:00:00.000000Z', '2026-12-03T00:00:00.000000Z', false, 'DATES'],
            'initialization before end but primary completes after end' => ['2026-12-02T23:59:59.999999Z', '2026-12-03T00:00:00.000001Z', false, 'DATES'],
            'initialization and primary complete before end' => ['2026-12-02T23:59:59.999999Z', '2026-12-02T23:59:59.999999Z', true, 'DATES'],
            'business period ends at local midnight' => ['2026-12-02T17:00:00.000000Z', '2026-12-02T17:00:00.000000Z', false, 'ONE'],
            'business period includes last local microsecond' => ['2026-12-02T16:59:59.999999Z', '2026-12-02T16:59:59.999999Z', true, 'ONE'],
        ];
    }

    #[DataProvider('completionEdges')]
    public function test_exclusive_window_end_requires_both_initialization_and_primary_completion(string $initializedAt, string $completedAt, bool $known, string $window): void
    {
        $this->frozen();
        $clock = new class(new DateTimeImmutable($initializedAt)) implements Clock
        {
            public function __construct(public DateTimeImmutable $instant) {}

            public function now(): DateTimeImmutable
            {
                return $this->instant;
            }
        };
        app()->instance(Clock::class, $clock);
        AuditLog::created(function (AuditLog $log) use ($clock, $completedAt): void {
            if ($log->operation === 'receivables.opening.post' && $log->action === 'receivables.opening.posted') {
                $clock->instant = new DateTimeImmutable($completedAt);
            }
        });
        $this->opening('1000000', 'b18-opening-edge');
        $account = CustomerSiteAccount::query()->where('customer_id', $this->customer->id)->where('site_id', $this->site->id)->sole();
        $claim = RequestResult::query()->where('operation', 'receivables.opening.post')->where('request_key', 'b18-opening-edge')->sole();
        $this->assertSame($initializedAt, $account->initialized_at?->utc()->format('Y-m-d\TH:i:s.u\Z'));
        $this->assertSame($completedAt, $claim->posted_at?->utc()->format('Y-m-d\TH:i:s.u\Z'));
        $clock->instant = new DateTimeImmutable('2026-12-05T10:00:00Z');
        $before = $this->financialDigests();
        $periodFilter = $window === 'DATES' ? ['from_at' => '2026-12-02T00:00:00Z', 'to_at' => '2026-12-03T00:00:00Z']
            : ['business_period_id' => $this->batch->legacy_business_period_id];
        $result = app(FinancialReportQuery::class)->read($this->actor, 'pay_receivables', ['site_ids' => [$this->site->id],
            'customer_id' => $this->customer->id, ...$periodFilter]);
        $this->assertSame([$known, $known ? '1000000' : null, $known, $known ? 0 : 1], [$result['rows'][0]['available'],
            $result['rows'][0]['closing_amount'], $result['summary']['complete'], $result['summary']['unknown_accounts']]);
        $this->assertSame($before, $this->financialDigests());
    }

    /** @return array<string,string> */
    private function financialDigests(): array
    {
        $digests = [];
        foreach (['customer_site_accounts', 'opening_receivables', 'receivable_entries', 'request_results'] as $table) {
            $digests[$table] = hash('sha256', json_encode($this->app['db']->table($table)->orderBy('id')->get(), JSON_THROW_ON_ERROR));
        }

        return $digests;
    }
}
