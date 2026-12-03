<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\CashClose;

use App\Models\Shift;
use App\Modules\Inventory\StockCountCommands;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

final class PairedCloseAtomicityTest extends CashCloseCommandTestCase
{
    #[DataProvider('faults')]
    public function test_real_stock_cash_snapshot_and_outbox_writes_roll_back_together(string $fault): void
    {
        $this->prepareCheckout();
        $this->collect('500000');
        $count = $this->approveCashCount($this->beginCashCount(), '490000');
        $stock = $this->approveStockCount($count);
        $input = ['version' => Shift::query()->findOrFail($this->shift)->version, 'stock_count_id' => $stock->id,
            'stock_count_version' => $stock->version, 'cash_count_id' => $count->id, 'cash_count_version' => $count->version];
        $before = $this->rowDigests();
        $active = true;
        $hit = false;
        DB::listen(function (QueryExecuted $query) use ($fault, &$active, &$hit): void {
            $sql = strtolower($query->sql);
            $matches = match ($fault) {
                'STOCK_SNAPSHOT' => str_starts_with($sql, 'insert into `shift_close_snapshots`'),
                'CASH_COUNT_POSTED' => str_starts_with($sql, 'update `cash_counts`') && in_array('POSTED', $query->bindings, true),
                default => str_starts_with($sql, 'insert ignore into `notification_events`'),
            };
            if ($active && $matches) {
                $hit = true;
                throw new RuntimeException('B17_INJECTED_AFTER_REAL_WRITE');
            }
        });
        try {
            app(StockCountCommands::class)->close($this->actor, $this->shift, 'atomic-close', $input);
            $this->fail('The injected failure was not reached.');
        } catch (RuntimeException $error) {
            $this->assertSame('B17_INJECTED_AFTER_REAL_WRITE', $error->getMessage());
        } finally {
            $active = false;
        }
        $this->assertTrue($hit);
        $this->assertSame($before, $this->rowDigests());
        $this->assertSame('APPROVED', $count->fresh()->status);
        $this->assertSame('APPROVED', $stock->fresh()->status);
        $this->assertSame('COUNTING', $this->checkoutSession->fresh()->state);
        app(StockCountCommands::class)->close($this->actor, $this->shift, 'atomic-close', $input);
        $this->assertSame('POSTED', $count->fresh()->status);
        $this->assertSame('CLOSED', $this->checkoutSession->fresh()->state);
    }

    public static function faults(): iterable
    {
        yield 'after persisted stock snapshot' => ['STOCK_SNAPSHOT'];
        yield 'after persisted posted cash count' => ['CASH_COUNT_POSTED'];
        yield 'after persisted outbox' => ['OUTBOX'];
    }
}
