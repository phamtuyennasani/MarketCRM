<?php

namespace Tests\Feature\Core\StockCounts;

use App\Models\Permission;
use App\Models\Reason;
use App\Models\Role;
use App\Models\Shift;
use App\Models\StockBalance;
use App\Models\StockCount;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Str;
use Tests\Support\AuthenticatesApiDevice;

class ApiTest extends StockCountTestCase
{
    use AuthenticatesApiDevice;

    public function test_http_count_lifecycle_requires_explicit_actuals_and_close_is_replayed_with_current_read_permission(): void
    {
        $this->stock();
        $this->authenticateApiDevice($this->actor);
        $begin = ['site_id' => $this->site->id, 'expected_shift_id' => $this->shift, 'version' => 1];
        $id = $this->postJson('/api/v1/shifts/'.$this->shift.'/counts', $begin, ['Idempotency-Key' => 'api-count-begin'])->assertOk()
            ->assertJsonPath('operation', 'inventory.stock-count.begin')->assertJsonPath('status', 'DRAFT')->json('document_id');
        $count = StockCount::query()->findOrFail($id);
        $this->getJson('/api/v1/stock-counts/'.$id)->assertOk()->assertJsonCount(4, 'data.lines')->assertJsonPath('data.lines.0.actual_qty', null);
        $hold = $this->countLine($count, 'HOLD');
        $this->patchJson('/api/v1/stock-counts/'.$id, ['version' => 1, 'lines' => [['id' => $hold->id, 'actual_qty' => '0', 'new_waste_qty' => '0']]], ['Idempotency-Key' => 'api-partial-save'])
            ->assertOk()->assertJsonPath('version', 2);
        $this->assertSame('0.000', $hold->fresh()->actual_qty);
        $this->assertNull($this->countLine($count)->actual_qty);
        $this->postJson('/api/v1/stock-counts/'.$id.'/submit', ['version' => 2, 'request_key' => 'api-missing-count'])->assertUnprocessable();
        $count = $this->saveCount($count->fresh());
        $this->postJson('/api/v1/stock-counts/'.$id.'/submit', ['version' => $count->version, 'request_key' => 'api-submit'])->assertOk()->assertJsonPath('status', 'SUBMITTED');
        $this->postJson('/api/v1/stock-counts/'.$id.'/approve', ['version' => $count->fresh()->version, 'request_key' => 'api-approve'])->assertOk()->assertJsonPath('status', 'APPROVED');
        $this->assertSame('38.000', StockBalance::query()->sum('qty'));
        $input = $this->closeInput($count->fresh());
        $closed = $this->postJson('/api/v1/shifts/'.$this->shift.'/close', $input, ['Idempotency-Key' => 'api-close-once'])->assertOk()->assertJsonPath('status', 'CLOSED')->json();
        $this->actor->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'shifts.close')->sole());
        $this->postJson('/api/v1/shifts/'.$this->shift.'/close', [...$input, 'request_key' => 'api-close-once'])->assertOk()->assertExactJson($closed);
        $this->getJson('/api/v1/request-results?'.http_build_query(['operation' => 'shifts.close', 'request_key' => 'api-close-once', 'site_id' => $this->site->id]))
            ->assertOk()->assertJsonPath('document_id', $closed['document_id']);
        $this->getJson('/api/v1/shifts/'.$this->shift.'/close-report')->assertOk()->assertJsonPath('data.id', $closed['document_id'])->assertJsonPath('data.actual_total_qty', '38.000')->assertJsonPath('data.approver.id', $this->actor->id);
        $this->assertDatabaseCount('shift_close_snapshots', 1);
        $this->assertDatabaseCount('waste_documents', 0);
        $this->assertDatabaseCount('inventory_adjustments', 0);
    }

    public function test_condition_and_waste_endpoints_keep_friendly_labels_and_block_normal_commands_while_counting(): void
    {
        $this->stock();
        $this->authenticateApiDevice($this->actor);
        $base = ['site_id' => $this->site->id, 'expected_shift_id' => $this->shift];
        $change = [...$base, 'from_condition' => 'SELLABLE', 'to_condition' => 'HOLD', 'reason' => 'Chờ kiểm tra chất lượng',
            'lines' => [['lot_id' => $this->lots[0]->id, 'qty' => '3', 'notes' => 'Đã tách riêng']]];
        $held = $this->postJson('/api/v1/inventory/condition-changes', $change, ['Idempotency-Key' => 'api-hold'])->assertOk()->assertJsonPath('total_qty', '3.000')->json('document_id');
        $this->getJson('/api/v1/request-results?'.http_build_query(['operation' => 'inventory.condition-change.post', 'request_key' => 'api-hold', 'site_id' => $this->site->id]))
            ->assertOk()->assertJsonPath('from_condition', 'SELLABLE')->assertJsonPath('to_condition', 'HOLD');
        $this->getJson('/api/v1/inventory/condition-changes/'.$held)->assertOk()->assertJsonPath('data.lines.0.lot_code', 'SALE-LOT-1')
            ->assertJsonPath('data.lines.0.product.name', $this->product->name)->assertJsonPath('data.lines.0.from_after_qty', '5.000');
        $this->postJson('/api/v1/inventory/condition-changes', [...$change, 'from_condition' => 'HOLD', 'to_condition' => 'SELLABLE',
            'lines' => [['lot_id' => $this->lots[0]->id, 'qty' => '2']]], ['Idempotency-Key' => 'api-release'])->assertOk();
        $reason = Reason::factory()->create(['type' => 'WASTE', 'name' => 'Dập sau vận chuyển']);
        $waste = [...$base, 'lines' => [['lot_id' => $this->lots[0]->id, 'condition' => 'HOLD', 'qty' => '1', 'reason_id' => $reason->id]]];
        $id = $this->postJson('/api/v1/waste-documents', $waste, ['Idempotency-Key' => 'api-waste'])->assertOk()->json('document_id');
        $this->getJson('/api/v1/waste-documents/'.$id)->assertOk()->assertJsonPath('data.lines.0.reason.name', $reason->name)->assertJsonPath('data.lines.0.after_qty', '0.000');
        $this->getJson('/api/v1/waste-documents?site_id='.$this->site->id)->assertOk()->assertJsonPath('pagination.total', 1);
        $this->assertSame('37.000', StockBalance::query()->sum('qty'));
        $count = $this->beginCount();
        $this->assertSame('1.000', $count->cutoff_totals['recorded_waste_qty']);
        $this->postJson('/api/v1/waste-documents', $waste, ['Idempotency-Key' => 'blocked-waste'])->assertConflict()->assertJsonPath('code', 'SHIFT_CHANGED');
        $this->postJson('/api/v1/inventory/condition-changes', $change, ['Idempotency-Key' => 'blocked-hold'])->assertConflict()->assertJsonPath('code', 'SHIFT_CHANGED');
        $this->assertDatabaseCount('waste_documents', 1);
        $this->assertSame('37.000', StockBalance::query()->sum('qty'));
    }

    public function test_count_and_close_projections_hide_sales_sources_and_money_without_sales_read_and_preserve_frozen_labels(): void
    {
        $this->stock();
        $originalName = $this->product->name;
        $this->postSale($this->confirmed($this->input('8')));
        $count = $this->beginCount();
        $this->product->update(['name' => 'Tên đổi sau mốc kiểm kê']);
        $this->lots[0]->update(['lot_code' => 'LOT-RENAMED']);
        $count = $this->approveCount($this->saveCount($count));
        $this->closeCount($count);
        $reader = $this->reader(['stock.view', 'shifts.view']);
        $this->authenticateApiDevice($reader);
        foreach (['/api/v1/stock-counts/'.$count->id, '/api/v1/shifts/'.$this->shift.'/close-report'] as $url) {
            $response = $this->getJson($url)->assertOk()->assertJsonPath('data.cutoff_total_qty', '30.000');
            $decoded = json_encode($response->json(), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            foreach (['cutoff_sales_qty', 'cutoff_sales_amount', 'sales_count', 'source_manifest', 'cutoff_totals', 'close_event_ids'] as $field) {
                $response->assertJsonMissingPath('data.'.$field);
            }
            foreach (['unit_cost', 'supplier_id', 'customer_id', 'SALE_OUT', 'Tên đổi sau mốc kiểm kê', 'LOT-RENAMED'] as $secret) {
                $this->assertStringNotContainsString($secret, $decoded);
            }
            $this->assertStringContainsString($originalName, $decoded);
            $this->assertStringContainsString('SALE-LOT-1', $response->getContent());
        }
        $this->getJson('/api/v1/shifts/'.$this->shift.'/close-report')->assertJsonCount(2, 'data.cost_lots')->assertJsonPath('data.cost_lots.0.cost_status', 'PENDING');
        $this->getJson('/api/v1/stock-counts?site_id='.$this->site->id)->assertOk()->assertJsonMissingPath('data.0.cutoff_sales_amount');
    }

    public function test_current_stock_and_shift_read_and_site_assignment_are_all_required_even_for_global_calendar_manager(): void
    {
        $this->stock();
        $count = $this->beginCount();
        foreach ([['stock.view'], ['shifts.view'], ['periods.manage']] as $permissions) {
            $this->authenticateApiDevice($this->reader($permissions));
            $this->getJson('/api/v1/stock-counts/'.$count->id)->assertForbidden();
            $this->getJson('/api/v1/stock-counts?site_id='.$this->site->id)->assertForbidden();
        }
        $reader = $this->reader(['stock.view', 'shifts.view']);
        $this->authenticateApiDevice($reader);
        $this->getJson('/api/v1/stock-counts/'.$count->id)->assertOk();
        $reader->sites()->detach();
        $this->getJson('/api/v1/stock-counts/'.$count->id)->assertForbidden();
        $this->assertSame('COUNTING', Shift::query()->findOrFail($this->shift)->status);
    }

    public function test_strict_keys_shift_path_unknown_fields_and_decimal_types_fail_without_claiming_a_count_write(): void
    {
        $this->stock();
        $this->authenticateApiDevice($this->actor);
        $input = ['site_id' => $this->site->id, 'expected_shift_id' => $this->shift, 'version' => 1];
        $this->postJson('/api/v1/shifts/'.$this->shift.'/counts', $input)->assertUnprocessable()->assertJsonValidationErrors('request_key', 'details.errors');
        $this->postJson('/api/v1/shifts/'.$this->shift.'/counts', [...$input, 'request_key' => 'different'], ['Idempotency-Key' => 'strict-key'])->assertUnprocessable();
        $this->postJson('/api/v1/shifts/'.Str::uuid().'/counts', $input, ['Idempotency-Key' => 'wrong-path'])->assertUnprocessable()->assertJsonValidationErrors('expected_shift_id', 'details.errors');
        $this->postJson('/api/v1/shifts/'.$this->shift.'/counts', [...$input, 'site_id' => (string) Str::uuid()], ['Idempotency-Key' => 'unknown-site'])->assertUnprocessable();
        $this->postJson('/api/v1/shifts/'.$this->shift.'/counts', [...$input, 'source_manifest' => []], ['Idempotency-Key' => 'client-manifest'])->assertUnprocessable();
        $this->assertDatabaseCount('stock_counts', 0);
        $count = $this->beginCount();
        $line = $this->countLine($count);
        $this->patchJson('/api/v1/stock-counts/'.$count->id, ['version' => 1, 'lines' => [['id' => $line->id, 'actual_qty' => 1.5, 'new_waste_qty' => '0']]], ['Idempotency-Key' => 'float-count'])
            ->assertUnprocessable()->assertJsonValidationErrors('lines.0.actual_qty', 'details.errors');
        $this->assertDatabaseMissing('request_results', ['request_key' => 'float-count']);
        $this->assertSame(1, $count->fresh()->version);
        $this->assertNull($line->fresh()->actual_qty);
    }

    public function test_return_requires_reason_then_only_draft_can_cancel_without_stock_changes(): void
    {
        $this->stock();
        $count = $this->saveCount($this->beginCount());
        $this->authenticateApiDevice($this->actor);
        $this->postJson('/api/v1/stock-counts/'.$count->id.'/submit', ['version' => $count->version, 'request_key' => 'submit-return'])->assertOk();
        $version = $count->fresh()->version;
        $this->postJson('/api/v1/stock-counts/'.$count->id.'/return', ['version' => $version, 'request_key' => 'empty-return'])->assertUnprocessable()->assertJsonValidationErrors('reason', 'details.errors');
        $this->postJson('/api/v1/stock-counts/'.$count->id.'/cancel', ['version' => $version, 'request_key' => 'cancel-submitted'])->assertConflict();
        $this->postJson('/api/v1/stock-counts/'.$count->id.'/return', ['version' => $version, 'reason' => 'Cân lại lô có chênh lệch', 'request_key' => 'return-count'])->assertOk()->assertJsonPath('status', 'DRAFT');
        $this->getJson('/api/v1/stock-counts/'.$count->id)->assertOk()->assertJsonPath('data.return_reason', 'Cân lại lô có chênh lệch');
        $this->postJson('/api/v1/stock-counts/'.$count->id.'/cancel', ['version' => $count->fresh()->version, 'request_key' => 'cancel-draft'])->assertOk()->assertJsonPath('status', 'CANCELLED');
        $this->assertSame('OPEN', Shift::query()->findOrFail($this->shift)->status);
        $this->assertSame('38.000', StockBalance::query()->sum('qty'));
        $this->assertDatabaseCount('shift_close_snapshots', 0);
        $this->assertSame(0, StockMovement::query()->whereIn('event_type', ['WASTE', 'ADJUSTMENT'])->count());
    }

    public function test_list_filters_normalize_timezone_and_reject_invalid_calendar_status_and_unknown_filters(): void
    {
        $this->stock();
        $count = $this->beginCount();
        $this->authenticateApiDevice($this->actor);
        $this->getJson('/api/v1/stock-counts?'.http_build_query(['site_id' => $this->site->id, 'status' => 'DRAFT', 'shift_id' => $this->shift,
            'from_at' => '2026-12-02T17:00:00+07:00']))->assertOk()->assertJsonPath('pagination.total', 1)->assertJsonPath('data.0.id', $count->id)
            ->assertJsonPath('filters.from_at', '2026-12-02T10:00:00.000000Z');
        foreach (['from_at' => '2026-02-30T10:00:00Z', 'status' => 'READY', 'source_manifest' => 'x'] as $field => $value) {
            $this->getJson('/api/v1/stock-counts?'.http_build_query(['site_id' => $this->site->id, $field => $value]))->assertUnprocessable()->assertJsonValidationErrors($field, 'details.errors');
        }
    }

    public function test_zero_stock_count_and_close_return_empty_rows_without_zero_movements(): void
    {
        $this->stock([]);
        $count = $this->approveCount($this->saveCount($this->beginCount()));
        $this->closeCount($count);
        $this->authenticateApiDevice($this->actor);
        $this->getJson('/api/v1/stock-counts/'.$count->id)->assertOk()->assertJsonCount(0, 'data.lines')->assertJsonPath('data.cutoff_total_qty', '0.000');
        $this->getJson('/api/v1/shifts/'.$this->shift.'/close-report')->assertOk()->assertJsonCount(0, 'data.book_rows')
            ->assertJsonCount(0, 'data.actual_rows')->assertJsonCount(0, 'data.cost_lots')->assertJsonPath('data.actual_total_qty', '0.000');
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertDatabaseCount('waste_documents', 0);
        $this->assertDatabaseCount('inventory_adjustments', 0);
    }

    public function test_submit_approve_and_close_require_their_distinct_current_permissions(): void
    {
        $this->stock();
        $count = $this->saveCount($this->beginCount());
        $counter = $this->reader(['stock.view', 'shifts.view', 'inventory.count', 'shifts.close.request']);
        $this->authenticateApiDevice($counter);
        $this->postJson('/api/v1/stock-counts/'.$count->id.'/submit', ['version' => $count->version, 'request_key' => 'counter-submit'])->assertOk();
        $this->postJson('/api/v1/stock-counts/'.$count->id.'/approve', ['version' => $count->fresh()->version, 'request_key' => 'counter-approve'])->assertForbidden();
        $approver = $this->reader(['stock.view', 'shifts.view', 'inventory.adjust']);
        $this->authenticateApiDevice($approver);
        $this->postJson('/api/v1/stock-counts/'.$count->id.'/approve', ['version' => $count->fresh()->version, 'request_key' => 'adjuster-approve'])->assertOk();
        $this->postJson('/api/v1/shifts/'.$this->shift.'/close', [...$this->closeInput($count->fresh()), 'request_key' => 'adjuster-close'])->assertForbidden();
        $this->assertSame('APPROVED', $count->fresh()->status);
        $this->assertSame('COUNTING', Shift::query()->findOrFail($this->shift)->status);
        $this->assertSame('38.000', StockBalance::query()->sum('qty'));
        $this->assertDatabaseCount('shift_close_snapshots', 0);
    }

    /** @param list<string> $permissions */
    private function reader(array $permissions): User
    {
        $actor = User::factory()->create();
        $role = Role::factory()->create();
        $role->permissions()->sync(Permission::query()->whereIn('code', $permissions)->pluck('id'));
        $actor->roles()->attach($role);
        $actor->sites()->attach($this->site);

        return $actor;
    }
}
