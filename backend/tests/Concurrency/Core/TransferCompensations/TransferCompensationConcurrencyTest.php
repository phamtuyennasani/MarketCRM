<?php

namespace Tests\Concurrency\Core\TransferCompensations;

use App\Models\AuditLog;
use App\Models\RequestResult;
use App\Models\Shift;
use App\Models\StockCount;
use App\Models\StockEvent;
use App\Models\StockLocation;
use App\Models\Transfer;
use App\Models\TransferCompensation;
use App\Models\TransferCompensationPosting;
use App\Models\TransferDiscrepancy;
use App\Support\Clock\Clock;
use App\Support\Decimal\Quantity;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Core\TransferCompensations\TransferCompensationTestCase;

class TransferCompensationConcurrencyTest extends TransferCompensationTestCase
{
    public function test_two_independent_resolve_keys_cannot_post_the_same_case_twice(): void
    {
        $transfer = $this->compensationFixture();
        $case = $this->createCompensation($transfer);
        $this->confirmBoth($transfer, $case);
        $this->assertSame([], $this->previewCompensation($transfer, $case)['wait_reasons']);
        $input = $this->resolveInput($transfer, $case);
        $before = StockEvent::count();
        $snapshot = $this->originalSnapshot->getRawOriginal();
        $scenario = 'same_case';
        $outcomes = $this->race($scenario, $transfer, [
            'operations' => ['a' => 'RESOLVE', 'b' => 'RESOLVE'],
            'cases' => ['a' => $case['compensation_id'], 'b' => $case['compensation_id']],
            'inputs' => ['a' => $input, 'b' => $input],
        ]);

        $this->assertSame('POSTED', $outcomes['a']['result']['status']);
        $this->assertSame('TRANSFER_COMPENSATION_VERSION_CONFLICT', $outcomes['b']['error_code']);
        $this->assertSame(3, $outcomes['b']['site_read']['postings']);
        $this->assertPostedChain($outcomes['a']['result'], true);
        $this->assertSame(3, TransferCompensationPosting::count());
        $this->assertSame($before + 3, StockEvent::count());
        $this->assertSame('0.000', $this->siteQty($this->site));
        $this->assertSame('21.000', $this->siteQty($this->destination));
        $this->assertSame('0.000', $this->transferState($transfer)['totals']['transit_qty']);
        $this->assertSame('0.000', $this->transferState($transfer)['totals']['excess_qty']);
        $this->assertSame($snapshot, $this->originalSnapshot->fresh()->getRawOriginal());
        $this->assertCommandsAndLedger($scenario, $outcomes);
    }

    public function test_two_cases_cannot_both_consume_the_same_excess_and_original_correction_capacity(): void
    {
        $transfer = $this->compensationFixture();
        $first = $this->createCompensation($transfer);
        $second = $this->createCompensation($transfer, $this->compensationInput($transfer, code: 'COMPENSATION-TWO'), 'second-compensation-create');
        $this->confirmBoth($transfer, $first);
        $this->confirmCompensation($transfer, $second, true, 'second-confirm-source');
        $this->confirmCompensation($transfer, $second, false, 'second-confirm-destination');
        $this->assertSame([], $this->previewCompensation($transfer, $first)['wait_reasons']);
        $this->assertSame([], $this->previewCompensation($transfer, $second)['wait_reasons']);
        $scenario = 'same_excess';
        $before = StockEvent::count();
        $outcomes = $this->race($scenario, $transfer, [
            'operations' => ['a' => 'RESOLVE', 'b' => 'RESOLVE'],
            'cases' => ['a' => $first['compensation_id'], 'b' => $second['compensation_id']],
            'inputs' => ['a' => $this->resolveInput($transfer, $first), 'b' => $this->resolveInput($transfer, $second)],
        ]);

        $this->assertSame('POSTED', $outcomes['a']['result']['status']);
        $this->assertSame('WAITING', $outcomes['b']['result']['status']);
        $this->assertContains('EXCESS_QTY_EXCEEDED', array_column($outcomes['b']['result']['wait_reasons'], 'code'));
        $this->assertContains('ORIGIN_QTY_EXCEEDED', array_column($outcomes['b']['result']['wait_reasons'], 'code'));
        $this->assertSame([], $outcomes['b']['result']['posting_ids']);
        $this->assertSame([], $outcomes['b']['result']['stock_event_ids']);
        $this->assertSame(3, $outcomes['b']['site_read']['postings']);
        $this->assertSame(1, TransferCompensation::where('status', 'POSTED')->count());
        $this->assertSame('WAITING', TransferCompensation::findOrFail($second['compensation_id'])->status);
        $this->assertSame('1.000', Quantity::of((string) TransferCompensationPosting::where('stage', 'COUNT_CORRECTION')->sum('qty'))->toString());
        $this->assertSame($before + 3, StockEvent::count());
        $this->assertSame('21.000', $this->siteQty($this->destination));
        $this->assertSame('0.000', $this->siteQty($this->site));
        $this->assertSame('0.000', $this->transferState($transfer)['totals']['excess_qty']);
        $this->assertCommandsAndLedger($scenario, $outcomes);
    }

    public function test_cases_on_different_transfers_share_the_original_negative_adjustment_cap(): void
    {
        $transfer = $this->compensationFixture(secondTransfer: true);
        $other = $this->otherTransfer;
        $first = $this->createCompensation($transfer);
        $second = $this->createCompensation($other, $this->compensationInput($other, code: 'CROSS-TRANSFER-COMPENSATION'), 'cross-case-create');
        $this->confirmBoth($transfer, $first);
        $this->confirmCompensation($other, $second, true, 'cross-confirm-source');
        $this->confirmCompensation($other, $second, false, 'cross-confirm-destination');
        $this->assertSame([], $this->previewCompensation($transfer, $first)['wait_reasons']);
        $this->assertSame([], $this->previewCompensation($other, $second)['wait_reasons']);
        $scenario = 'shared_origin';
        $before = StockEvent::count();
        $outcomes = $this->race($scenario, $transfer, [
            'operations' => ['a' => 'RESOLVE', 'b' => 'RESOLVE'],
            'transfers' => ['a' => $transfer->id, 'b' => $other->id],
            'cases' => ['a' => $first['compensation_id'], 'b' => $second['compensation_id']],
            'inputs' => ['a' => $this->resolveInput($transfer, $first), 'b' => $this->resolveInput($other, $second)],
        ]);

        $this->assertSame('POSTED', $outcomes['a']['result']['status']);
        $this->assertSame('WAITING', $outcomes['b']['result']['status']);
        $this->assertContains('ORIGIN_QTY_EXCEEDED', array_column($outcomes['b']['result']['wait_reasons'], 'code'));
        $this->assertNotContains('EXCESS_QTY_EXCEEDED', array_column($outcomes['b']['result']['wait_reasons'], 'code'));
        $this->assertSame([], $outcomes['b']['result']['stock_event_ids']);
        $this->assertSame(3, $outcomes['b']['site_read']['postings']);
        $this->assertSame(1, TransferCompensation::where('status', 'POSTED')->count());
        $this->assertSame(3, TransferCompensationPosting::count());
        $this->assertSame($before + 3, StockEvent::count());
        $this->assertSame('0.000', $this->siteQty($this->site));
        $this->assertSame('21.000', $this->siteQty($this->destination));
        $this->assertSame('0.000', $this->transferState($transfer)['totals']['excess_qty']);
        $this->assertSame('1.000', $this->transferState($other)['totals']['excess_qty']);
        $this->assertSame('0.000', $this->transferState($other)['totals']['transit_qty']);
        $this->assertSame(1, TransferDiscrepancy::where('type', 'EXCESS')->where('status', 'OPEN')->count());
        $freshPreview = $this->previewCompensation($other, $second);
        $this->assertContains('ORIGIN_QTY_EXCEEDED', array_column($freshPreview['wait_reasons'], 'code'));
        $this->assertCommandsAndLedger($scenario, $outcomes);
    }

    public static function countingOrders(): array
    {
        return ['source resolve first' => [true, true], 'source count first' => [true, false],
            'destination resolve first' => [false, true], 'destination count first' => [false, false]];
    }

    #[DataProvider('countingOrders')]
    public function test_resolution_and_begin_count_share_the_same_site_boundary(bool $source, bool $resolveFirst): void
    {
        $transfer = $this->compensationFixture();
        $case = $this->createCompensation($transfer);
        $this->confirmBoth($transfer, $case);
        $this->assertSame([], $this->previewCompensation($transfer, $case)['wait_reasons']);
        $shift = Shift::findOrFail($source ? $this->shift : $this->destinationShift);
        $countInput = ['site_id' => $shift->site_id, 'expected_shift_id' => $shift->id, 'version' => $shift->version];
        $resolveInput = $this->resolveInput($transfer, $case);
        $scenario = ($source ? 'source_' : 'destination_').($resolveFirst ? 'resolve_then_count' : 'count_then_resolve');
        $before = StockEvent::count();
        $outcomes = $this->race($scenario, $transfer, [
            'operations' => ['a' => $resolveFirst ? 'RESOLVE' : 'COUNT', 'b' => $resolveFirst ? 'COUNT' : 'RESOLVE'],
            'actors' => ['a' => $resolveFirst ? $this->destinationOperator->id : $this->actor->id,
                'b' => $resolveFirst ? $this->actor->id : $this->destinationOperator->id],
            'cases' => ['a' => $case['compensation_id'], 'b' => $case['compensation_id']],
            'inputs' => ['a' => $resolveFirst ? $resolveInput : $countInput, 'b' => $resolveFirst ? $countInput : $resolveInput],
            'watched_shift_id' => $shift->id,
        ]);

        $resolve = $outcomes[$resolveFirst ? 'a' : 'b']['result'];
        $count = StockCount::findOrFail($outcomes[$resolveFirst ? 'b' : 'a']['result']['document_id']);
        $this->assertSame($resolveFirst ? 'POSTED' : 'WAITING', $resolve['status']);
        $this->assertSame('COUNTING', $shift->fresh()->status);
        $this->assertSame($resolveFirst ? 'OPEN' : 'COUNTING', $outcomes['b']['site_read']['shift_status']);
        $this->assertSame($source ? '0.000' : ($resolveFirst ? '21.000' : '20.000'), $count->cutoff_total_qty);
        $this->assertSame($before + ($resolveFirst ? 3 : 0), StockEvent::count());
        $this->assertSame($resolveFirst ? 3 : 0, TransferCompensationPosting::count());
        $this->assertSame('0.000', $this->siteQty($this->site));
        $this->assertSame($resolveFirst ? '21.000' : '20.000', $this->siteQty($this->destination));
        $this->assertSame('0.000', $this->transferState($transfer)['totals']['transit_qty']);
        $this->assertSame($resolveFirst ? '0.000' : '1.000', $this->transferState($transfer)['totals']['excess_qty']);
        if (! $resolveFirst) {
            $this->assertContains(($source ? 'SOURCE' : 'DESTINATION').'_SHIFT_COUNTING', array_column($resolve['wait_reasons'], 'code'));
            $this->assertSame([], $resolve['stock_event_ids']);
            $this->assertSame([], $resolve['posting_ids']);
        }
        $this->assertCommandsAndLedger($scenario, $outcomes);
    }

    /** @param array<string, mixed> $parameters
     * @return array<string, mixed>
     */
    private function race(string $scenario, Transfer $transfer, array $parameters): array
    {
        $outcomes = (new TransferCompensationProcessHarness)->run($scenario, [
            'actor_id' => $this->destinationOperator->id, 'transfer_id' => $transfer->id, 'watched_shift_id' => $this->shift,
            'actors' => ['a' => $this->destinationOperator->id, 'b' => $this->destinationOperator->id],
            'transfers' => ['a' => $transfer->id, 'b' => $transfer->id],
            'source_location_id' => StockLocation::where('type', 'SITE')->where('site_id', $this->site->id)->sole()->id,
            'destination_location_id' => StockLocation::where('type', 'SITE')->where('site_id', $this->destination->id)->sole()->id,
            ...$parameters,
        ]);
        $this->assertNotSame($outcomes['a']['process_id'], $outcomes['b']['process_id']);
        $this->assertNotSame($outcomes['a']['connection_id'], $outcomes['b']['connection_id']);
        $this->assertSame($outcomes['b']['connection_id'], $outcomes['a']['contention']['connection_id']);
        $this->assertContains($outcomes['a']['contention']['wait_kind'], ['site-foreign-key', 'site-select']);
        $this->assertStringContainsString('for update', $outcomes['a']['initial']['sql']);
        $this->assertStringContainsString('for update', $outcomes['b']['site_read']['sql']);
        foreach ($outcomes as $outcome) {
            $this->assertSame(config('crm.schema_profile'), $outcome['schema_profile']);
            $this->assertSame(app(Clock::class)->now()->format('Y-m-d\\TH:i:s.uP'), $outcome['clock_now']);
            $this->assertSame('READ-COMMITTED', $outcome['isolation']);
            $this->assertSame(0, $outcome['transaction_level']);
        }

        return $outcomes;
    }

    /** @param array<string, mixed> $outcomes */
    private function assertCommandsAndLedger(string $scenario, array $outcomes): void
    {
        foreach ($outcomes as $role => $outcome) {
            $key = 'race-compensation-'.$scenario.'-'.$role;
            $committed = isset($outcome['result']);
            $this->assertSame($committed ? 1 : 0, RequestResult::where('request_key', $key)->count());
            $this->assertSame($committed ? 2 : 0, AuditLog::where('request_key', $key)->count());
        }
        $this->assertSame(0, Artisan::call('crm:reconcile-inventory'));
        $this->assertStringContainsString('Kho khớp sổ', Artisan::output());
    }
}
