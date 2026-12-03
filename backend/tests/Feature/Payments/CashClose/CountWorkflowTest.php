<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\CashClose;

use App\Models\CashCount;
use App\Models\CashEvent;
use App\Models\CashSession;
use App\Models\Shift;
use App\Models\StockCount;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Inventory\StockCountCommands;
use App\Modules\Payments\CashClose\Services\CashCountState;

final class CountWorkflowTest extends CashCloseCommandTestCase
{
    public function test_paired_count_and_close_preserve_financial_counters_and_expected_separate_from_actual(): void
    {
        $this->prepareCheckout();
        $cash = $this->checkoutSession->fresh();
        $events = CashEvent::query()->count();
        $count = $this->beginCashCount();
        $this->assertSame('COUNTING', $cash->fresh()->state);
        $this->assertSame('COUNTING', Shift::query()->findOrFail($this->shift)->status);
        $this->assertSame($cash->version, $cash->fresh()->version);
        $count = $this->closeCashCount($count);
        $this->assertSame('POSTED', $count->status);
        $this->assertSame('CLOSED', CashSession::query()->findOrFail($cash->id)->state);
        $this->assertSame($cash->posted_balance, $cash->fresh()->posted_balance);
        $this->assertSame($cash->version, $cash->fresh()->version);
        $this->assertSame($cash->last_sequence, $cash->fresh()->last_sequence);
        $this->assertSame($events, CashEvent::query()->count());
        $graph = app(ReadSnapshot::class)->run(fn () => app(CashCountState::class)->read($count));
        $this->assertSame($count->id, $graph['count']['id']);
        $this->assertLedgersReconcile();
    }

    public function test_real_variance_is_recorded_without_balancing_event_or_rewriting_expected(): void
    {
        $this->prepareCheckout();
        $this->collect('500000');
        $cash = $this->checkoutSession->fresh();
        $before = $this->rowDigests(['cash_events', 'receivable_entries']);
        $count = $this->closeCashCount($this->beginCashCount(), '490000');
        $this->assertSame('500000', $count->expected_amount);
        $this->assertSame('490000', $count->counted_amount);
        $this->assertSame('-10000', $count->difference_amount);
        $this->assertSame($cash->posted_balance, $cash->fresh()->posted_balance);
        $this->assertSame($before, $this->rowDigests(array_keys($before)));
        $this->assertLedgersReconcile();
    }

    public function test_cancel_returns_both_to_open_without_cash_counter_bump_and_new_begin_has_new_cutoff(): void
    {
        $this->prepareCheckout();
        $count = $this->beginCashCount();
        $cash = $this->checkoutSession->fresh();
        $stock = StockCount::query()->findOrFail($count->stock_count_id);
        app(StockCountCommands::class)->change($this->actor, $stock->id, 'cancel-paired', ['version' => $stock->version], 'cancel');
        $this->assertSame('CANCELLED', $count->fresh()->status);
        $this->assertSame('OPEN', $cash->fresh()->state);
        $this->assertSame($cash->version, $cash->fresh()->version);
        $this->collect('100000');
        $shift = Shift::query()->findOrFail($this->shift);
        $next = app(StockCountCommands::class)->begin($this->actor, 'begin-again', ['site_id' => $shift->site_id,
            'expected_shift_id' => $shift->id, 'version' => $shift->version]);
        $this->assertNotSame($count->id, $next['cash_count_id']);
        $this->assertSame('100000', CashCount::query()->findOrFail($next['cash_count_id'])->expected_amount);
        $graph = app(ReadSnapshot::class)->run(fn () => app(CashCountState::class)->read($count->fresh()));
        $this->assertSame('0', $graph['count']['expected_amount']);
    }
}
