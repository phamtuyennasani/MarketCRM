<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\CashClose;

use App\Models\CashCount;
use App\Models\Shift;
use App\Models\StockCount;
use App\Modules\Inventory\StockCountCommands;
use App\Modules\Payments\CashClose\Actions\ApproveCashCount;
use App\Modules\Payments\CashClose\Actions\SaveCashCount;
use App\Modules\Payments\CashClose\Actions\SubmitCashCount;
use Tests\Feature\Payments\Refunds\RefundsCommandTestCase;

abstract class CashCloseCommandTestCase extends RefundsCommandTestCase
{
    protected function beginCashCount(): CashCount
    {
        $shift = Shift::query()->findOrFail($this->shift);
        $result = app(StockCountCommands::class)->begin($this->actor, 'cash-close-begin', ['site_id' => $shift->site_id,
            'expected_shift_id' => $shift->id, 'version' => $shift->version]);

        return CashCount::query()->findOrFail($result['cash_count_id']);
    }

    protected function approveCashCount(CashCount $count, ?string $counted = null): CashCount
    {
        app(SaveCashCount::class)->handle($this->actor, 'cash-close-save', ['cash_count_id' => $count->id, 'expected_version' => $count->version,
            'counted_amount' => $counted ?? $count->expected_amount, 'reason' => 'Kiểm đếm và đối chiếu tiền mặt thực tế.']);
        app(SubmitCashCount::class)->handle($this->actor, 'cash-close-submit', ['cash_count_id' => $count->id, 'expected_version' => $count->fresh()->version]);
        app(ApproveCashCount::class)->handle($this->actor, 'cash-close-approve', ['cash_count_id' => $count->id, 'expected_version' => $count->fresh()->version]);

        return $count->fresh();
    }

    protected function closeCashCount(CashCount $count, ?string $counted = null): CashCount
    {
        $count = $this->approveCashCount($count, $counted);
        $stock = $this->approveStockCount($count);
        app(StockCountCommands::class)->close($this->actor, $count->shift_id, 'cash-stock-close', ['version' => Shift::query()->findOrFail($count->shift_id)->version,
            'stock_count_id' => $stock->id, 'stock_count_version' => $stock->fresh()->version,
            'cash_count_id' => $count->id, 'cash_count_version' => $count->version]);

        return $count->fresh();
    }

    protected function approveStockCount(CashCount $count): StockCount
    {
        $stock = StockCount::query()->findOrFail($count->stock_count_id);
        $lines = $stock->lines()->orderBy('line_no')->get()->map(fn ($line): array => ['id' => $line->id,
            'actual_qty' => $line->book_qty, 'new_waste_qty' => '0.000', 'waste_reason_id' => null, 'adjustment_reason_id' => null,
            'verification_note' => null, 'notes' => null])->all();
        app(StockCountCommands::class)->change($this->actor, $stock->id, 'cash-stock-save', ['version' => $stock->version, 'lines' => $lines], 'save');
        app(StockCountCommands::class)->change($this->actor, $stock->id, 'cash-stock-submit', ['version' => $stock->fresh()->version], 'submit');
        app(StockCountCommands::class)->change($this->actor, $stock->id, 'cash-stock-approve', ['version' => $stock->fresh()->version], 'approve');

        return $stock->fresh();
    }
}
