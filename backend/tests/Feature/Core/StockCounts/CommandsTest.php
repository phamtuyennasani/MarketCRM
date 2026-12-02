<?php

namespace Tests\Feature\Core\StockCounts;

use App\Models\InventoryAdjustment;
use App\Models\LotCostVersion;
use App\Models\NotificationEvent;
use App\Models\Permission;
use App\Models\Reason;
use App\Models\RequestResult;
use App\Models\Shift;
use App\Models\ShiftCloseCostLot;
use App\Models\ShiftCloseSnapshot;
use App\Models\StockBalance;
use App\Models\StockEvent;
use App\Models\WasteDocument;
use App\Modules\Inventory\Actions\ApproveStockCount;
use App\Modules\Inventory\Actions\BeginStockCount;
use App\Modules\Inventory\Actions\CancelStockCount;
use App\Modules\Inventory\Actions\PostWaste;
use App\Modules\Inventory\Actions\ReturnStockCount;
use App\Modules\Inventory\Actions\SaveStockCount;
use App\Modules\Inventory\Actions\SubmitStockCount;
use App\Modules\Sales\Actions\PostSale;
use App\Modules\Sales\Actions\PreviewSale;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CloseShift;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use App\Modules\Shifts\Actions\OpenShift;
use App\Support\Clock\Clock;
use App\Support\Commands\RequestResultLookup;
use DateTimeImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\Unit\Shared\FrozenClock;

class CommandsTest extends StockCountTestCase
{
    public function test_ac61_core_only_cancel_count_does_not_post_then_approved_shortage_closes_once_and_next_shift_opens(): void
    {
        $this->stock(['27']);
        $first = $this->beginCount();
        $this->assertSame('COUNTING', Shift::findOrFail($this->shift)->status);
        $this->domain('SHIFT_COUNTING', fn () => app(PreviewSale::class)->handle($this->actor, $this->input('1')));
        $this->saveCount($first, [$this->lots[0]->id.'|SELLABLE' => ['actual_qty' => '26']]);
        $first->refresh();
        app(CancelStockCount::class)->handle($this->actor, $first->id, 'count-cancel', ['version' => $first->version]);
        $this->assertSame('OPEN', Shift::findOrFail($this->shift)->status);
        $this->assertSame('27.000', StockBalance::sum('qty'));
        $this->assertDatabaseCount('inventory_adjustments', 0);
        $count = $this->saveCount($this->beginCount('count-again'), [$this->lots[0]->id.'|SELLABLE' => ['actual_qty' => '26']], 'count-save-again');
        $count = $this->approveCount($count);
        $payload = $this->closeInput($count);
        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });
        $closed = $this->closeCount($count);
        $replay = app(CloseShift::class)->handle($this->actor, $this->shift, 'count-close', $payload);
        $this->assertEquals($closed, $replay);
        $this->assertSame('26.000', StockBalance::sum('qty'));
        $this->assertSame('CLOSED', Shift::findOrFail($this->shift)->status);
        $this->assertDatabaseCount('inventory_adjustments', 1);
        $this->assertDatabaseCount('shift_close_snapshots', 1);
        $this->assertSame(1, StockEvent::where('type', 'COUNT_ADJUSTMENT')->count());
        foreach ($queries as $sql) {
            $this->assertDoesNotMatchRegularExpression('/\b(cash_sessions|cash_movements|payment_receipts|customer_accounts|debt_movements)\b/i', $sql);
        }
        $next = app(CreateBusinessPeriod::class)->handle($this->actor, 'next-period', ['start_date' => '2026-12-03', 'end_date' => '2026-12-04']);
        app(ActivateBusinessPeriod::class)->handle($this->actor, 'next-active', ['business_period_id' => $next['document_id'], 'version' => 1]);
        $nextShift = app(OpenShift::class)->handle($this->actor, 'next-open', ['site_id' => $this->site->id, 'business_period_id' => $next['document_id']]);
        $this->assertNotSame($this->shift, $nextShift['document_id']);
        $this->assertSame('26.000', StockBalance::sum('qty'));
        $this->artisan('crm:reconcile-inventory')->assertSuccessful();
    }

    public function test_ac31_recorded_waste_is_already_in_book_and_new_waste_and_residual_shortage_are_separate(): void
    {
        $this->stock(['30']);
        $reason = Reason::factory()->create(['type' => 'WASTE']);
        app(PostWaste::class)->handle($this->actor, 'waste-three', ['site_id' => $this->site->id, 'expected_shift_id' => $this->shift,
            'lines' => [['lot_id' => $this->lots[0]->id, 'condition' => 'SELLABLE', 'qty' => '3', 'reason_id' => $reason->id]]]);
        $count = $this->beginCount();
        $this->assertSame('27.000', $count->cutoff_total_qty);
        $this->assertSame('3.000', $count->cutoff_totals['recorded_waste_qty']);
        $count = $this->approveCount($this->saveCount($count, [$this->lots[0]->id.'|SELLABLE' => ['actual_qty' => '24', 'new_waste_qty' => '2']]));
        $this->closeCount($count);
        $this->assertSame('24.000', StockBalance::sum('qty'));
        $this->assertSame('5.000', WasteDocument::sum('total_qty'));
        $this->assertSame('-1.000', InventoryAdjustment::sole()->total_qty_delta);
        $snapshot = ShiftCloseSnapshot::sole();
        $this->assertSame('27.000', $snapshot->cutoff_total_qty);
        $this->assertSame('2.000', $snapshot->new_waste_total_qty);
        $this->assertSame('-1.000', $snapshot->adjustment_total_qty);
        $this->assertCount(2, $snapshot->close_event_ids);
        $this->artisan('crm:reconcile-inventory')->assertSuccessful();
    }

    public function test_null_actual_is_incomplete_while_real_zero_can_be_submitted_and_closed(): void
    {
        $this->stock(['10']);
        $count = $this->beginCount();
        $this->assertNull($this->countLine($count)->actual_qty);
        try {
            app(SubmitStockCount::class)->handle($this->actor, $count->id, 'incomplete-submit', ['version' => 1]);
            $this->fail('Blank must not become zero.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('lines.0.actual_qty', $error->errors());
        }
        $count = $this->approveCount($this->saveCount($count, [$this->lots[0]->id.'|SELLABLE' => ['actual_qty' => '0']]));
        $this->closeCount($count);
        $this->assertSame('0.000', StockBalance::sum('qty'));
        $this->assertSame('-10.000', InventoryAdjustment::sole()->total_qty_delta);
    }

    public function test_submit_freezes_editing_and_only_a_reasoned_return_makes_it_draft_again(): void
    {
        $this->stock(['10']);
        $count = $this->saveCount($this->beginCount());
        app(SubmitStockCount::class)->handle($this->actor, $count->id, 'send-count', ['version' => $count->version]);
        $count->refresh();
        $this->domain('STOCK_COUNT_STATE_INVALID', fn () => app(SaveStockCount::class)->handle($this->actor, $count->id, 'save-submitted', ['version' => $count->version, 'lines' => []]));
        $this->domain('STOCK_COUNT_STATE_INVALID', fn () => app(CancelStockCount::class)->handle($this->actor, $count->id, 'cancel-submitted', ['version' => $count->version]));
        try {
            app(ReturnStockCount::class)->handle($this->actor, $count->id, 'return-blank', ['version' => $count->version, 'reason' => '  ']);
            $this->fail('Return needs a reason.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('inventory_adjustments', 0);
        }
        app(ReturnStockCount::class)->handle($this->actor, $count->id, 'return-count', ['version' => $count->version, 'reason' => 'Cân lại lô cuối.']);
        $count->refresh();
        $this->assertSame('DRAFT', $count->status);
        $this->assertSame('Cân lại lô cuối.', $count->return_reason);
        $this->assertSame('COUNTING', Shift::findOrFail($this->shift)->status);
        $this->assertDatabaseCount('stock_events', 1);
    }

    public function test_cancelled_cutoff_membership_and_totals_stay_frozen_when_same_clock_gets_another_sale(): void
    {
        $this->stock(['10']);
        $first = $this->beginCount();
        $manifest = $first->source_manifest;
        app(CancelStockCount::class)->handle($this->actor, $first->id, 'cancel-first', ['version' => 1]);
        $this->postSale($this->confirmed($this->input('1')));
        $second = $this->beginCount('new-count');
        $this->assertTrue($first->cutoff_at->equalTo($second->cutoff_at));
        $this->assertSame($manifest, $first->fresh()->source_manifest);
        $this->assertSame('10.000', $first->fresh()->cutoff_total_qty);
        $this->assertSame('0', $first->fresh()->cutoff_sales_amount);
        $this->assertSame('9.000', $second->cutoff_total_qty);
        $this->assertSame('15000', $second->cutoff_sales_amount);
        $this->assertCount(count($manifest) + 1, $second->source_manifest);
        $this->assertNotSame($first->cutoff_fingerprint, $second->cutoff_fingerprint);
    }

    public function test_ac34_zero_ending_lot_with_shift_activity_is_in_cost_snapshot_and_close_posts_no_empty_event(): void
    {
        $this->stock(['10']);
        $this->postSale($this->confirmed($this->input('10')));
        $count = $this->approveCount($this->saveCount($this->beginCount()));
        $events = StockEvent::count();
        $this->closeCount($count);
        $this->assertSame($events, StockEvent::count());
        $this->assertDatabaseCount('waste_documents', 0);
        $this->assertDatabaseCount('inventory_adjustments', 0);
        $this->assertSame('0.000', ShiftCloseSnapshot::sole()->actual_total_qty);
        $cost = ShiftCloseCostLot::sole();
        $this->assertSame($this->lots[0]->id, $cost->lot_id);
        $this->assertSame('PENDING', $cost->cost_status);
        $this->assertNull($cost->cost_version_id);
        $this->assertSame('10.000', ShiftCloseSnapshot::sole()->cutoff_sales_qty);
        $this->assertSame('150000', ShiftCloseSnapshot::sole()->cutoff_sales_amount);
        $this->artisan('crm:reconcile-inventory')->assertSuccessful();
    }

    public function test_cost_metadata_uses_close_visibility_and_later_cost_update_does_not_rewrite_snapshot(): void
    {
        $this->stock(['10']);
        $count = $this->beginCount();
        $v1 = LotCostVersion::factory()->create(['lot_id' => $this->lots[0]->id, 'version' => 1, 'unit_cost' => '0']);
        $this->lots[0]->fill(['cost_status' => 'KNOWN', 'current_cost_version_id' => $v1->id])->save();
        $count = $this->approveCount($this->saveCount($count));
        $this->closeCount($count);
        $snapshot = ShiftCloseSnapshot::sole();
        $this->assertSame('KNOWN', ShiftCloseCostLot::sole()->cost_status);
        $this->assertSame($v1->id, ShiftCloseCostLot::sole()->cost_version_id);
        $fingerprint = $snapshot->snapshot_fingerprint;
        $v2 = LotCostVersion::factory()->create(['lot_id' => $this->lots[0]->id, 'version' => 2, 'unit_cost' => '9000']);
        $this->lots[0]->fill(['current_cost_version_id' => $v2->id])->save();
        $this->assertSame($v1->id, ShiftCloseCostLot::sole()->cost_version_id);
        $this->assertSame($fingerprint, $snapshot->fresh()->snapshot_fingerprint);
        $this->assertArrayNotHasKey('unit_cost', ShiftCloseCostLot::sole()->getAttributes());
    }

    public function test_rollback_after_snapshot_removes_both_ledger_groups_outbox_and_request_then_same_key_retries(): void
    {
        $this->stock(['10']);
        $count = $this->approveCount($this->saveCount($this->beginCount(), [$this->lots[0]->id.'|SELLABLE' => ['actual_qty' => '7', 'new_waste_qty' => '2']]));
        $events = NotificationEvent::count();
        Event::listen('eloquent.created: '.ShiftCloseSnapshot::class, fn () => throw new RuntimeException('after-snapshot'));
        try {
            $this->closeCount($count);
            $this->fail('Fault must roll back the entire close.');
        } catch (RuntimeException $error) {
            $this->assertSame('after-snapshot', $error->getMessage());
        } finally {
            Event::forget('eloquent.created: '.ShiftCloseSnapshot::class);
        }
        $this->assertSame('10.000', StockBalance::sum('qty'));
        $this->assertSame('APPROVED', $count->fresh()->status);
        $this->assertSame('COUNTING', Shift::findOrFail($this->shift)->status);
        $this->assertDatabaseCount('waste_documents', 0);
        $this->assertDatabaseCount('inventory_adjustments', 0);
        $this->assertDatabaseCount('shift_close_snapshots', 0);
        $this->assertSame(1, StockEvent::count());
        $this->assertSame($events, NotificationEvent::count());
        $this->assertFalse(RequestResult::where('operation', 'shifts.close')->exists());
        $this->closeCount($count);
        $this->assertSame('7.000', StockBalance::sum('qty'));
        $this->artisan('crm:reconcile-inventory')->assertSuccessful();
    }

    public function test_sale_replay_after_real_close_and_expired_preview_returns_old_sale_before_shift_guards(): void
    {
        $this->stock(['10']);
        $saleInput = $this->confirmed($this->input('1'));
        $sale = $this->postSale($saleInput);
        $count = $this->approveCount($this->saveCount($this->beginCount()));
        $this->closeCount($count);
        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-02T10:20:00Z')));
        $this->assertEquals($sale, app(PostSale::class)->handle($this->actor, 'sale-first', $saleInput));
        $lookup = app(RequestResultLookup::class)->handle($this->actor, ['operation' => 'sales.post', 'request_key' => 'sale-first', 'site_id' => $this->site->id]);
        $this->assertSame($sale['document_id'], $lookup['document_id']);
        $this->assertSame('9.000', StockBalance::sum('qty'));
    }

    public function test_close_replay_needs_current_read_but_not_current_close_permission_and_other_key_cannot_close_twice(): void
    {
        $this->stock(['10']);
        $count = $this->approveCount($this->saveCount($this->beginCount(), [$this->lots[0]->id.'|SELLABLE' => ['actual_qty' => '9']]));
        $input = $this->closeInput($count);
        $closed = $this->closeCount($count);
        $this->domain('SHIFT_CHANGED', fn () => app(CloseShift::class)->handle($this->actor, $this->shift, 'close-another-key', $input));
        $role = $this->actor->roles()->sole();
        $role->permissions()->detach(Permission::where('code', 'shifts.close')->value('id'));
        $this->assertEquals($closed, app(CloseShift::class)->handle($this->actor, $this->shift, 'count-close', $input));
        $lookup = app(RequestResultLookup::class)->handle($this->actor, ['operation' => 'shifts.close', 'request_key' => 'count-close', 'site_id' => $this->site->id]);
        $this->assertSame($closed['document_id'], $lookup['document_id']);
        $role->permissions()->detach(Permission::where('code', 'stock.view')->value('id'));
        $this->expectException(AuthorizationException::class);
        app(CloseShift::class)->handle($this->actor, $this->shift, 'count-close', $input);
    }

    public function test_approval_requires_complete_current_version_and_cannot_be_changed_before_close(): void
    {
        $this->stock(['10']);
        $count = $this->approveCount($this->saveCount($this->beginCount()));
        $this->domain('STOCK_COUNT_VERSION_CONFLICT', fn () => app(ApproveStockCount::class)->handle($this->actor, $count->id, 'approve-old', ['version' => 1]));
        $line = $this->countLine($count);
        $line->fill(['actual_qty' => '9', 'adjustment_reason_id' => Reason::factory()->create(['type' => 'ADJUSTMENT'])->id])->save();
        $this->domain('STOCK_COUNT_APPROVAL_CHANGED', fn () => $this->closeCount($count));
        $this->assertSame('10.000', StockBalance::sum('qty'));
        $this->assertDatabaseCount('shift_close_snapshots', 0);
    }

    public function test_increase_requires_verified_known_lot_and_zero_net_adjustment_still_keeps_two_source_lines(): void
    {
        $this->stock(['5', '5']);
        $count = $this->beginCount();
        $line = $this->countLine($count);
        try {
            app(SaveStockCount::class)->handle($this->actor, $count->id, 'unverified-increase', ['version' => 1,
                'lines' => [['id' => $line->id, 'actual_qty' => '6', 'new_waste_qty' => '0', 'adjustment_reason_id' => Reason::factory()->create(['type' => 'ADJUSTMENT'])->id]]]);
            $this->fail('Increase must be verified.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('lines.0.verification_note', $error->errors());
        }
        $count = $this->approveCount($this->saveCount($count, [
            $this->lots[0]->id.'|SELLABLE' => ['actual_qty' => '6', 'verification_note' => 'Đối chiếu nhãn lô và chứng từ gốc; phân loại nhầm một kg.'],
            $this->lots[1]->id.'|SELLABLE' => ['actual_qty' => '4'],
        ]));
        $this->closeCount($count);
        $this->assertSame('0.000', InventoryAdjustment::sole()->total_qty_delta);
        $this->assertSame(2, InventoryAdjustment::sole()->lines()->count());
        $this->assertSame('10.000', StockBalance::sum('qty'));
        $this->artisan('crm:reconcile-inventory')->assertSuccessful();
    }

    public function test_a_zero_stock_site_has_an_empty_valid_count_and_closes_without_a_stock_event(): void
    {
        $this->stock([]);
        $count = $this->beginCount();
        $this->assertSame(0, $count->lines()->count());
        $count = $this->approveCount($count);
        $this->closeCount($count);
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertDatabaseCount('stock_events', 1);
        $this->assertDatabaseCount('shift_close_cost_lots', 0);
        $this->assertSame('0.000', ShiftCloseSnapshot::sole()->actual_total_qty);
    }

    public function test_count_payload_cannot_inject_frozen_book_or_negative_waste_and_unknown_site_is_422_before_claim(): void
    {
        $this->stock(['10']);
        try {
            app(BeginStockCount::class)->handle($this->actor, 'unknown-site-count', ['site_id' => (string) Str::uuid(), 'expected_shift_id' => $this->shift, 'version' => 1]);
            $this->fail('Unknown site must validate before request FK claim.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('site_id', $error->errors());
        }
        $this->assertFalse(RequestResult::where('operation', 'inventory.stock-count.begin')->exists());
        $count = $this->beginCount();
        $line = $this->countLine($count);
        foreach ([['book_qty' => '999'], ['actual_qty' => 1.5], ['new_waste_qty' => '-1'], ['new_waste_qty' => '11']] as $invalid) {
            try {
                app(SaveStockCount::class)->handle($this->actor, $count->id, 'invalid-count', ['version' => 1,
                    'lines' => [['id' => $line->id, 'actual_qty' => '10', 'new_waste_qty' => '0', ...$invalid]]]);
                $this->fail('Client cannot change frozen data or invalid decimals.');
            } catch (ValidationException) {
                $this->assertNull($line->fresh()->actual_qty);
                $this->assertSame('10.000', $line->fresh()->book_qty);
            }
        }
        $this->assertSame(1, $count->fresh()->version);
        $this->domain('SHIFT_CHANGED', fn () => app(BeginStockCount::class)->handle($this->actor, 'duplicate-count', ['site_id' => $this->site->id, 'expected_shift_id' => $this->shift, 'version' => 2]));
        $this->assertDatabaseCount('stock_counts', 1);
    }

    public function test_an_unexpected_balance_change_is_detected_instead_of_posting_approved_delta_on_another_book(): void
    {
        $this->stock(['10']);
        $count = $this->approveCount($this->saveCount($this->beginCount(), [$this->lots[0]->id.'|SELLABLE' => ['actual_qty' => '9']]));
        // Simulate a writer violating the shared site/COUNTING contract.
        StockBalance::query()->where('lot_id', $this->lots[0]->id)->where('condition', 'SELLABLE')->update(['qty' => '8', 'version' => 99]);
        $this->domain('STOCK_COUNT_BOOK_CHANGED', fn () => $this->closeCount($count));
        $this->assertSame('8.000', StockBalance::sum('qty'));
        $this->assertSame('APPROVED', $count->fresh()->status);
        $this->assertDatabaseCount('inventory_adjustments', 0);
        $this->assertDatabaseCount('shift_close_snapshots', 0);
    }

    public function test_disabling_a_reason_after_approval_keeps_approved_history_closeable(): void
    {
        $this->stock(['10']);
        $count = $this->approveCount($this->saveCount($this->beginCount(), [$this->lots[0]->id.'|SELLABLE' => ['actual_qty' => '9']]));
        Reason::query()->whereKey($this->countLine($count)->adjustment_reason_id)->update(['is_active' => false]);
        $this->closeCount($count);
        $this->assertSame('9.000', StockBalance::sum('qty'));
        $this->assertDatabaseCount('shift_close_snapshots', 1);
        $this->artisan('crm:reconcile-inventory')->assertSuccessful();
    }
}
