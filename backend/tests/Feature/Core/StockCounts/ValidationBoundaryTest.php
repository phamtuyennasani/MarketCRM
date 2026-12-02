<?php

namespace Tests\Feature\Core\StockCounts;

use App\Models\AuditLog;
use App\Models\InventoryAdjustmentLine;
use App\Models\NotificationEvent;
use App\Models\RequestResult;
use App\Models\StockBalance;
use App\Modules\Inventory\Actions\ReturnStockCount;
use App\Modules\Inventory\Actions\SaveStockCount;
use App\Modules\Inventory\Actions\SubmitStockCount;
use Illuminate\Validation\ValidationException;

class ValidationBoundaryTest extends StockCountTestCase
{
    public function test_two_thousand_unicode_characters_persist_through_return_and_close_but_two_thousand_and_one_is_rejected_before_any_write(): void
    {
        $this->stock(['10']);
        $atLimit = str_repeat('đ', 2000);
        $overLimit = $atLimit.'đ';
        $count = $this->saveCount($this->beginCount(), [$this->lots[0]->id.'|SELLABLE' => [
            'actual_qty' => '11', 'verification_note' => $atLimit,
        ]]);
        $line = $this->countLine($count);
        $this->assertSame($atLimit, $line->verification_note);
        $before = [RequestResult::count(), AuditLog::count(), NotificationEvent::count(), $count->version, StockBalance::sum('qty')];
        try {
            app(SaveStockCount::class)->handle($this->actor, $count->id, 'verification-over-limit', ['version' => $count->version,
                'lines' => [['id' => $line->id, 'actual_qty' => '11', 'new_waste_qty' => '0',
                    'adjustment_reason_id' => $line->adjustment_reason_id, 'verification_note' => $overLimit]]]);
            $this->fail('A 2001-character verification note must fail validation.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('lines.0.verification_note', $exception->errors());
        }
        $this->assertSame($before, [RequestResult::count(), AuditLog::count(), NotificationEvent::count(), $count->fresh()->version, StockBalance::sum('qty')]);
        $this->assertSame($atLimit, $line->fresh()->verification_note);

        app(SubmitStockCount::class)->handle($this->actor, $count->id, 'boundary-submit', ['version' => $count->version]);
        $count->refresh();
        $before = [RequestResult::count(), AuditLog::count(), NotificationEvent::count(), $count->version, StockBalance::sum('qty')];
        try {
            app(ReturnStockCount::class)->handle($this->actor, $count->id, 'return-over-limit', ['version' => $count->version, 'reason' => $overLimit]);
            $this->fail('A 2001-character return reason must fail validation.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('reason', $exception->errors());
        }
        $this->assertSame($before, [RequestResult::count(), AuditLog::count(), NotificationEvent::count(), $count->fresh()->version, StockBalance::sum('qty')]);
        $this->assertSame('SUBMITTED', $count->fresh()->status);

        app(ReturnStockCount::class)->handle($this->actor, $count->id, 'return-at-limit', ['version' => $count->version, 'reason' => $atLimit]);
        $count->refresh();
        $this->assertSame('DRAFT', $count->status);
        $this->assertSame($atLimit, $count->return_reason);
        $count = $this->approveCount($count);
        $this->closeCount($count);
        $this->assertSame('POSTED', $count->fresh()->status);
        $this->assertSame($atLimit, $count->fresh()->return_reason);
        $this->assertSame($atLimit, InventoryAdjustmentLine::sole()->verification_note);
        $this->assertSame('11.000', StockBalance::sum('qty'));
        $this->assertSame(0, RequestResult::query()->whereIn('request_key', ['verification-over-limit', 'return-over-limit'])->count());
    }
}
