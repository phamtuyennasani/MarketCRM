<?php

namespace Tests\Feature\Core\StockCounts;

use App\Models\Reason;
use App\Models\Shift;
use App\Models\StockCount;
use App\Models\StockCountLine;
use App\Modules\Inventory\Actions\ApproveStockCount;
use App\Modules\Inventory\Actions\BeginStockCount;
use App\Modules\Inventory\Actions\SaveStockCount;
use App\Modules\Inventory\Actions\SubmitStockCount;
use App\Modules\Shifts\Actions\CloseShift;
use App\Support\Errors\DomainError;
use Closure;
use Tests\Feature\Core\Sales\SalesTestCase;

abstract class StockCountTestCase extends SalesTestCase
{
    protected function beginCount(string $key = 'count-begin'): StockCount
    {
        $result = app(BeginStockCount::class)->handle($this->actor, $key, ['site_id' => $this->site->id,
            'expected_shift_id' => $this->shift, 'version' => Shift::query()->findOrFail($this->shift)->version]);

        return StockCount::query()->findOrFail($result['document_id']);
    }

    /** @param array<string, array<string, mixed>> $changes */
    protected function saveCount(StockCount $count, array $changes = [], string $key = 'count-save'): StockCount
    {
        $adjustmentReason = Reason::factory()->create(['type' => 'ADJUSTMENT']);
        $wasteReason = Reason::factory()->create(['type' => 'WASTE']);
        $rows = [];
        foreach ($count->lines()->orderBy('line_no')->get() as $line) {
            $rows[] = ['id' => $line->id, 'actual_qty' => $line->book_qty, 'new_waste_qty' => '0',
                'adjustment_reason_id' => $adjustmentReason->id, 'waste_reason_id' => $wasteReason->id,
                ...($changes[$line->lot_id.'|'.$line->condition] ?? [])];
        }
        app(SaveStockCount::class)->handle($this->actor, $count->id, $key, ['version' => $count->version, 'lines' => $rows]);

        return $count->fresh();
    }

    protected function approveCount(StockCount $count): StockCount
    {
        app(SubmitStockCount::class)->handle($this->actor, $count->id, 'count-submit-'.$count->id.'-'.$count->version, ['version' => $count->version]);
        $count->refresh();
        app(ApproveStockCount::class)->handle($this->actor, $count->id, 'count-approve-'.$count->id.'-'.$count->version, ['version' => $count->version]);

        return $count->fresh();
    }

    /** @return array<string, mixed> */
    protected function closeCount(StockCount $count, string $key = 'count-close'): array
    {
        return app(CloseShift::class)->handle($this->actor, $this->shift, $key, $this->closeInput($count));
    }

    /** @return array<string, mixed> */
    protected function closeInput(StockCount $count): array
    {
        return ['stock_count_id' => $count->id, 'stock_count_version' => $count->version,
            'version' => Shift::query()->findOrFail($this->shift)->version];
    }

    protected function domain(string $code, Closure $action): void
    {
        try {
            $action();
            $this->fail('Expected '.$code);
        } catch (DomainError $error) {
            $this->assertSame($code, $error->errorCode);
        }
    }

    protected function countLine(StockCount $count, string $condition = 'SELLABLE', int $lot = 0): StockCountLine
    {
        return $count->lines()->where('lot_id', $this->lots[$lot]->id)->where('condition', $condition)->sole();
    }
}
