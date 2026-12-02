<?php

namespace Tests\Feature\Core\StockCounts;

use App\Models\Attachment;
use App\Models\Reason;
use App\Models\Role;
use App\Models\Shift;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\StockConditionChange;
use App\Models\StockConditionChangeLine;
use App\Models\StockEvent;
use App\Models\StockMovement;
use App\Models\WasteDocument;
use App\Modules\Inventory\Actions\ChangeStockCondition;
use App\Modules\Inventory\Actions\PostStockEvent;
use App\Modules\Inventory\Actions\PostWaste;
use App\Modules\Inventory\Attachments\InventoryAttachments;
use App\Modules\Sales\Actions\PreviewSale;
use App\Support\Clock\Clock;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class StockMutationsTest extends StockCountTestCase
{
    private function changeInput(string $qty = '3', string $from = 'SELLABLE'): array
    {
        return ['site_id' => $this->site->id, 'expected_shift_id' => $this->shift,
            'from_condition' => $from, 'to_condition' => $from === 'SELLABLE' ? 'HOLD' : 'SELLABLE', 'reason' => 'Kiểm tra chất lượng thực tế',
            'lines' => [['lot_id' => $this->lots[0]->id, 'qty' => $qty, 'notes' => 'Ghi chú dòng có thật']]];
    }

    private function wasteInput(string $qty = '1', string $condition = 'SELLABLE'): array
    {
        return ['site_id' => $this->site->id, 'expected_shift_id' => $this->shift,
            'lines' => [['lot_id' => $this->lots[0]->id, 'condition' => $condition, 'qty' => $qty,
                'reason_id' => Reason::factory()->create(['type' => 'WASTE'])->id, 'notes' => 'Đã cân lượng hư hỏng']]];
    }

    private function quantity(string $condition): string
    {
        return StockBalance::query()->where('lot_id', $this->lots[0]->id)->where('condition', $condition)->value('qty') ?? '0.000';
    }

    private function writes(): array
    {
        $result = [];
        foreach (['stock_condition_changes', 'stock_condition_change_lines', 'waste_documents', 'waste_document_lines', 'stock_events', 'stock_movements', 'request_results', 'audit_logs'] as $table) {
            $result[$table] = DB::table($table)->count();
        }

        return $result;
    }

    public function test_ac44_hold_and_release_keep_total_original_lot_fifo_and_only_sellable_stock_is_saleable(): void
    {
        $this->stock(['10']);
        $fifo = $this->lots[0]->fifo_at->format('Y-m-d H:i:s.u');
        $held = app(ChangeStockCondition::class)->handle($this->actor, 'hold-3', $this->changeInput());
        $this->assertSame('7.000', $this->quantity('SELLABLE'));
        $this->assertSame('3.000', $this->quantity('HOLD'));
        $this->assertSame('10.000', StockBalance::query()->sum('qty'));
        $this->assertSame('10.000', $this->lots[0]->fresh()->original_qty);
        $this->assertSame($fifo, $this->lots[0]->fresh()->fifo_at->format('Y-m-d H:i:s.u'));
        $this->assertSame('Ghi chú dòng có thật', StockConditionChangeLine::query()->sole()->notes);
        $this->assertSame('7.000', app(PreviewSale::class)->handle($this->actor, $this->input('7'))['total_qty']);
        $this->domain('INSUFFICIENT_STOCK', fn () => app(PreviewSale::class)->handle($this->actor, $this->input('8')));
        $released = app(ChangeStockCondition::class)->handle($this->actor, 'release-3', $this->changeInput('3', 'HOLD'));
        $this->assertNotSame($held['document_id'], $released['document_id']);
        $this->assertSame('10.000', $this->quantity('SELLABLE'));
        $this->assertSame('0.000', $this->quantity('HOLD'));
        $this->assertDatabaseCount('stock_condition_changes', 2);
        $this->assertSame('0.000', StockMovement::query()->where('event_type', 'CONDITION_CHANGE')->sum('qty_delta'));
        $this->assertSame(['-3.000', '3.000'], StockMovement::query()->where('event_id', $held['stock_event_id'])->orderBy('line_no')->pluck('qty_delta')->all());
        $this->artisan('crm:reconcile-inventory')->assertSuccessful();
    }

    public function test_ac31_previously_posted_waste_is_not_subtracted_again_when_counting_and_closing(): void
    {
        $this->stock(['10']);
        app(ChangeStockCondition::class)->handle($this->actor, 'hold', $this->changeInput());
        $input = $this->wasteInput('1', 'HOLD');
        $waste = app(PostWaste::class)->handle($this->actor, 'waste-before-count', $input);
        $this->assertSame('7.000', $this->quantity('SELLABLE'));
        $this->assertSame('2.000', $this->quantity('HOLD'));
        $this->assertNull(WasteDocument::query()->sole()->stock_count_id);
        $this->assertSame('-1.000', StockMovement::query()->where('event_id', $waste['stock_event_id'])->sole()->qty_delta);
        $count = $this->beginCount();
        $this->assertSame('9.000', $count->cutoff_total_qty);
        $this->assertSame('1.000', $count->cutoff_totals['recorded_waste_qty']);
        $this->assertSame('2.000', $this->countLine($count, 'HOLD')->book_qty);
        $count = $this->approveCount($this->saveCount($count));
        $this->closeCount($count);
        $this->assertSame('9.000', StockBalance::query()->sum('qty'));
        $this->assertDatabaseCount('waste_documents', 1);
        $this->assertDatabaseCount('inventory_adjustments', 0);
        $this->assertSame(1, StockEvent::query()->where('type', 'WASTE')->count());
        $this->artisan('crm:reconcile-inventory')->assertSuccessful();
    }

    public function test_both_commands_replay_after_closed_shift_and_revoked_write_right_with_current_read_permission(): void
    {
        $this->stock(['10']);
        $holdInput = $this->changeInput();
        $held = app(ChangeStockCondition::class)->handle($this->actor, 'hold-replay', $holdInput);
        $wasteInput = $this->wasteInput('1', 'HOLD');
        $wasted = app(PostWaste::class)->handle($this->actor, 'waste-replay', $wasteInput);
        Shift::query()->whereKey($this->shift)->update(['status' => 'CLOSED', 'closed_by' => $this->actor->id, 'closed_at' => app(Clock::class)->now()->modify('+1 hour')]);
        $role = Role::query()->where('code', 'manager')->sole();
        $role->permissions()->detach($role->permissions()->whereIn('code', ['hold.create', 'hold.release', 'wastage.create'])->pluck('id'));
        $before = $this->writes();
        $this->assertEquals($held, app(ChangeStockCondition::class)->handle($this->actor, 'hold-replay', $holdInput));
        $this->assertEquals($wasted, app(PostWaste::class)->handle($this->actor, 'waste-replay', $wasteInput));
        $this->assertSame($before, $this->writes());
        $this->assertSame('9.000', StockBalance::query()->sum('qty'));
        $role->permissions()->detach($role->permissions()->where('code', 'shifts.view')->sole());
        try {
            app(ChangeStockCondition::class)->handle($this->actor, 'hold-replay', $holdInput);
            $this->fail('Replay needs current stock and shift read permissions.');
        } catch (AuthorizationException) {
            $this->assertSame($before, $this->writes());
        }
        $this->expectException(AuthorizationException::class);
        app(PostWaste::class)->handle($this->actor, 'waste-replay', $wasteInput);
    }

    public function test_shortage_and_counting_roll_back_document_claim_audit_and_stock_for_both_commands(): void
    {
        $this->stock(['10']);
        $before = $this->writes();
        $this->domain('STOCK_INSUFFICIENT', fn () => app(ChangeStockCondition::class)->handle($this->actor, 'too-much-hold', $this->changeInput('10.001')));
        $this->domain('STOCK_INSUFFICIENT', fn () => app(PostWaste::class)->handle($this->actor, 'too-much-waste', $this->wasteInput('10.001')));
        $this->assertSame($before, $this->writes());
        $this->beginCount();
        $before = $this->writes();
        $this->domain('SHIFT_CHANGED', fn () => app(ChangeStockCondition::class)->handle($this->actor, 'during-count-hold', $this->changeInput('1')));
        $this->domain('SHIFT_CHANGED', fn () => app(PostWaste::class)->handle($this->actor, 'during-count-waste', $this->wasteInput()));
        $this->assertSame($before, $this->writes());
        $this->assertSame('10.000', StockBalance::query()->sum('qty'));
    }

    public function test_release_and_other_site_commands_require_the_exact_current_permission_and_assignment(): void
    {
        $this->stock(['10']);
        app(ChangeStockCondition::class)->handle($this->actor, 'hold-before-release', $this->changeInput());
        $role = Role::query()->where('code', 'manager')->sole();
        $role->permissions()->detach($role->permissions()->where('code', 'hold.release')->sole());
        $before = $this->writes();
        foreach ([$this->changeInput('1', 'HOLD'), [...$this->changeInput(), 'site_id' => Site::factory()->create()->id]] as $index => $input) {
            try {
                app(ChangeStockCondition::class)->handle($this->actor, 'denied-'.$index, $input);
                $this->fail('Current permission and assignment are both required.');
            } catch (AuthorizationException) {
                $this->assertSame($before, $this->writes());
            }
        }
        $this->assertSame('7.000', $this->quantity('SELLABLE'));
        $this->assertSame('3.000', $this->quantity('HOLD'));
    }

    public function test_client_cannot_supply_float_hidden_fields_duplicate_lots_unknown_sites_or_wrong_waste_reasons(): void
    {
        $this->stock(['10']);
        $base = $this->wasteInput();
        $badReason = Reason::factory()->create(['type' => 'ADJUSTMENT']);
        $inactiveReason = Reason::factory()->create(['type' => 'WASTE', 'is_active' => false]);
        $cases = [];
        foreach ([['lines.0.qty', 1.005], ['lines.0.qty', '1.0001'], ['lines.0.qty', '0'], ['lines.0.reason_id', $badReason->id], ['lines.0.reason_id', $inactiveReason->id], ['site_id', (string) Str::uuid()], ['owner_user_id', $this->actor->id], ['lines.0.unit_cost', '1']] as [$field, $value]) {
            $input = $base;
            data_set($input, $field, $value);
            $cases[] = $input;
        }
        $cases[] = [...$base, 'lines' => [$base['lines'][0], $base['lines'][0]]];
        $before = $this->writes();
        foreach ($cases as $index => $input) {
            try {
                app(PostWaste::class)->handle($this->actor, 'bad-input-'.$index, $input);
                $this->fail('Invalid input must fail before business writes commit.');
            } catch (ValidationException) {
                $this->assertSame($before, $this->writes());
            }
        }
        foreach ([['from_condition' => 'HOLD', 'to_condition' => 'HOLD'], ['reason' => '  '], ['lines' => [['lot_id' => $this->lots[0]->id, 'qty' => 1.0]]]] as $index => $overrides) {
            try {
                app(ChangeStockCondition::class)->handle($this->actor, 'bad-condition-'.$index, [...$this->changeInput(), ...$overrides]);
                $this->fail('A condition command cannot silently coerce a float or noop.');
            } catch (ValidationException) {
                $this->assertSame($before, $this->writes());
            }
        }
        $this->assertSame('10.000', StockBalance::query()->sum('qty'));
    }

    public function test_failure_after_stock_movement_rolls_back_both_legs_document_image_binding_and_claim_then_same_key_retries(): void
    {
        $this->stock(['10']);
        $image = Attachment::factory()->create(['owner_user_id' => $this->actor->id, 'site_id' => $this->site->id, 'purpose' => InventoryAttachments::STOCK_CONDITION_IMAGE]);
        $input = [...$this->changeInput(), 'attachment_ids' => [$image->id]];
        $eventName = 'eloquent.created: '.StockMovement::class;
        Event::listen($eventName, function (StockMovement $movement): void {
            if ($movement->event_type === 'CONDITION_CHANGE' && $movement->line_no === 2) {
                throw new RuntimeException('Failure after both condition ledger legs');
            }
        });
        $before = $this->writes();
        try {
            app(ChangeStockCondition::class)->handle($this->actor, 'condition-rollback', $input);
            $this->fail('The injected error must escape.');
        } catch (RuntimeException $error) {
            $this->assertSame('Failure after both condition ledger legs', $error->getMessage());
        } finally {
            Event::forget($eventName);
        }
        $this->assertSame($before, $this->writes());
        $this->assertNull($image->fresh()->bound_source_id);
        $this->assertSame('10.000', $this->quantity('SELLABLE'));
        $this->assertSame('0.000', $this->quantity('HOLD'));
        $result = app(ChangeStockCondition::class)->handle($this->actor, 'condition-rollback', $input);
        $this->assertSame($result['document_id'], $image->fresh()->bound_source_id);
        $this->assertSame('7.000', $this->quantity('SELLABLE'));
        $this->assertSame('3.000', $this->quantity('HOLD'));
        $this->artisan('crm:reconcile-inventory')->assertSuccessful();
    }

    public function test_waste_failure_after_ledger_rolls_back_every_write_and_retry_does_not_double_subtract(): void
    {
        $this->stock(['10']);
        $input = $this->wasteInput('1.125');
        $eventName = 'eloquent.created: '.StockMovement::class;
        Event::listen($eventName, function (StockMovement $movement): void {
            if ($movement->event_type === 'WASTE') {
                throw new RuntimeException('Failure after waste ledger');
            }
        });
        $before = $this->writes();
        try {
            app(PostWaste::class)->handle($this->actor, 'waste-rollback', $input);
            $this->fail('The injected waste failure must escape.');
        } catch (RuntimeException $error) {
            $this->assertSame('Failure after waste ledger', $error->getMessage());
        } finally {
            Event::forget($eventName);
        }
        $this->assertSame($before, $this->writes());
        $this->assertSame('10.000', $this->quantity('SELLABLE'));
        $first = app(PostWaste::class)->handle($this->actor, 'waste-rollback', $input);
        $this->assertEquals($first, app(PostWaste::class)->handle($this->actor, 'waste-rollback', $input));
        $this->assertSame('8.875', $this->quantity('SELLABLE'));
        $this->assertDatabaseCount('waste_documents', 1);
        $this->artisan('crm:reconcile-inventory')->assertSuccessful();
    }

    public function test_source_resolver_rejects_missing_positive_condition_leg_even_for_a_valid_persisted_document(): void
    {
        $this->stock(['10']);
        $shift = Shift::query()->findOrFail($this->shift);
        $balance = StockBalance::query()->sole();
        $document = StockConditionChange::factory()->create(['shift_id' => $shift->id, 'created_by' => $this->actor->id, 'posted_by' => $this->actor->id, 'total_qty' => '3']);
        StockConditionChangeLine::factory()->create(['stock_condition_change_id' => $document->id, 'lot_id' => $balance->lot_id,
            'qty' => '3', 'from_before_qty' => '10', 'from_after_qty' => '7', 'to_before_qty' => '0', 'to_after_qty' => '3']);
        $before = $this->writes();
        $this->domain('STOCK_SOURCE_LINES_MISMATCH', fn () => DB::transaction(fn () => app(PostStockEvent::class)->post($this->actor, 'CONDITION_CHANGE', 'STOCK_CONDITION_CHANGE', $document->id, 'forged-half-pair', [
            ['site_id' => $shift->site_id, 'location_id' => $balance->location_id, 'lot_id' => $balance->lot_id,
                'condition' => 'SELLABLE', 'qty_delta' => '-3', 'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id],
        ])));
        $this->assertSame($before, $this->writes());
        $this->assertSame('10.000', StockBalance::query()->sum('qty'));
        $this->artisan('crm:reconcile-inventory')->assertSuccessful();
    }

    public function test_same_key_different_payload_conflicts_without_creating_another_document(): void
    {
        $this->stock(['10']);
        app(ChangeStockCondition::class)->handle($this->actor, 'same-condition-key', $this->changeInput());
        $before = $this->writes();
        $this->domain('REQUEST_KEY_CONFLICT', fn () => app(ChangeStockCondition::class)->handle($this->actor, 'same-condition-key', $this->changeInput('2')));
        $waste = $this->wasteInput();
        app(PostWaste::class)->handle($this->actor, 'same-waste-key', $waste);
        $after = $this->writes();
        $waste['lines'][0]['qty'] = '2';
        $this->domain('REQUEST_KEY_CONFLICT', fn () => app(PostWaste::class)->handle($this->actor, 'same-waste-key', $waste));
        $this->assertSame($after, $this->writes());
        $this->assertSame(1, $before['stock_condition_changes']);
        $this->assertDatabaseCount('stock_condition_changes', 1);
        $this->assertDatabaseCount('waste_documents', 1);
        $this->artisan('crm:reconcile-inventory')->assertSuccessful();
    }
}
