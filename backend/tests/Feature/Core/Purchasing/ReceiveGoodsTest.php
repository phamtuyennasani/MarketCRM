<?php

namespace Tests\Feature\Core\Purchasing;

use App\Models\Attachment;
use App\Models\GoodsReceipt;
use App\Models\Lot;
use App\Models\NotificationEvent;
use App\Models\Product;
use App\Models\PurchasePlan;
use App\Models\PurchasePlanLine;
use App\Models\RequestResult;
use App\Models\Role;
use App\Models\Shift;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\StockEvent;
use App\Models\StockMovement;
use App\Models\User;
use App\Modules\Inventory\Services\CostDueDate;
use App\Modules\Purchasing\Actions\ReceiveGoods;
use App\Modules\Purchasing\PurchasePlanCommands;
use App\Support\Clock\Clock;
use App\Support\Database\TestDatabaseGuard;
use App\Support\Errors\DomainError;
use Closure;
use Database\Seeders\PermissionSeeder;
use DateTimeImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\Support\UsesCommittedTransferDatabase;
use Tests\Unit\Shared\FrozenClock;

class ReceiveGoodsTest extends TestCase
{
    use DatabaseMigrations, UsesCommittedTransferDatabase {
        UsesCommittedTransferDatabase::runDatabaseMigrations insteadof DatabaseMigrations;
    }

    private User $actor;

    private Site $site;

    private Shift $shift;

    private PurchasePlan $plan;

    private PurchasePlanLine $line;

    protected function beforeRefreshingDatabase(): void
    {
        app(TestDatabaseGuard::class)->assertSafe();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-02T18:00:00.123456Z')));
        $this->actor = User::factory()->create();
        $this->actor->roles()->attach(Role::query()->where('code', 'manager')->sole());
        $this->site = Site::factory()->create(['opening_status' => 'READY_TO_OPERATE', 'ready_at' => app(Clock::class)->now()]);
        $this->actor->sites()->attach($this->site);
        $this->shift = Shift::factory()->create(['site_id' => $this->site->id]);
        $this->plan = PurchasePlan::factory()->sent()->create(['site_id' => $this->site->id]);
        $this->line = PurchasePlanLine::factory()->create(['purchase_plan_id' => $this->plan->id, 'planned_qty' => '100.000', 'proposed_sale_price' => '15000.0000', 'optional_expected_cost' => '11000.0000']);
    }

    private function input(string $qty = '96', int $version = 1): array
    {
        return ['site_id' => $this->site->id, 'expected_shift_id' => $this->shift->id, 'version' => $version,
            'lines' => [['purchase_plan_line_id' => $this->line->id, 'accepted_qty' => $qty]], 'attachment_ids' => []];
    }

    private function receive(string $qty = '96', string $key = 'receive-first', int $version = 1): array
    {
        return app(ReceiveGoods::class)->handle($this->actor, $this->plan->id, $key, $this->input($qty, $version));
    }

    private function expectDomain(string $code, Closure $write): void
    {
        try {
            $write();
            $this->fail('Expected business failure: '.$code);
        } catch (DomainError $error) {
            $this->assertSame($code, $error->errorCode);
        }
    }

    public function test_96_of_100_adds_only_actual_stock_and_second_receipt_creates_a_separate_lot_then_completes(): void
    {
        $first = $this->receive();
        $this->assertSame('PARTIAL', $first['plan_status']);
        $this->assertSame('96.000', $first['total_qty']);
        $this->assertTrue($first['has_discrepancy']);
        $this->assertSame('100.000', $this->line->fresh()->planned_qty);
        $this->assertSame('96.000', $this->line->fresh()->received_qty);
        $this->assertSame('96.000', StockBalance::query()->sole()->qty);
        $this->assertSame('96.000', StockMovement::query()->sole()->qty_delta);
        $lot = Lot::query()->sole();
        $this->assertSame('SUPPLIER_RECEIPT', $lot->origin_type);
        $this->assertSame('96.000', $lot->original_qty);
        $this->assertSame($this->line->product_id, $lot->product_id);
        $this->assertSame($this->plan->supplier_id, $lot->supplier_id);
        $this->assertSame('15000.0000', $lot->salePriceSuggestions()->sole()->suggested_price);
        $this->assertSame('PENDING', $lot->cost_status, 'Expected purchase cost is not a confirmed receipt cost.');
        $this->assertNull($lot->current_cost_version_id);
        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-03T01:30:00.654321Z')));
        $second = $this->receive('4', 'receive-second', 2);
        $this->assertSame('RECEIVED', $second['plan_status']);
        $this->assertFalse($second['has_discrepancy']);
        $this->assertNotSame($first['document_id'], $second['document_id']);
        $this->assertSame('100.000', $this->line->fresh()->received_qty);
        $this->assertDatabaseCount('goods_receipts', 2);
        $this->assertDatabaseCount('goods_receipt_lines', 2);
        $this->assertDatabaseCount('lots', 2);
        $this->assertDatabaseCount('stock_events', 2);
        $this->assertDatabaseCount('stock_movements', 2);
        $this->assertSame('100.000', StockBalance::query()->sum('qty'));
        $this->assertSame('4.000', GoodsReceipt::query()->whereKey($second['document_id'])->sole()->lines()->sole()->remaining_before_qty);
        $this->assertSame('654321', $this->plan->fresh()->completed_at->format('u'));
        $this->assertSame(['goods-receipt.discrepancy', 'purchase-plan.completed'], NotificationEvent::query()->orderBy('type')->pluck('type')->all());
        $this->artisan('crm:reconcile-inventory')->assertSuccessful();
    }

    public function test_ac68_uses_actual_local_receipt_day_and_saves_cost_terms_without_rewriting_old_lots_after_configuration_changes(): void
    {
        $this->receive();
        $first = Lot::query()->sole();
        $this->assertSame('2026-12-02 18:00:00.123456', $first->origin_received_at->format('Y-m-d H:i:s.u'));
        $this->assertTrue($first->fifo_at->equalTo($first->origin_received_at));
        $this->assertFalse($first->fifo_date_estimated);
        $this->assertSame('2026-12-03', $first->received_local_date->format('Y-m-d'));
        $this->assertSame('Asia/Ho_Chi_Minh', $first->cost_due_timezone);
        $this->assertSame(2, $first->cost_due_days_applied);
        $this->assertSame('2026-12-05', $first->cost_due_date->format('Y-m-d'));
        config(['crm.supplier_cost_due_days' => 3]);
        $this->receive('4', 'receive-new-terms', 2);
        $next = Lot::query()->whereKeyNot($first->id)->sole();
        $this->assertSame(3, $next->cost_due_days_applied);
        $this->assertSame('2026-12-06', $next->cost_due_date->format('Y-m-d'));
        $this->assertSame('2026-12-05', $first->fresh()->cost_due_date->format('Y-m-d'));
        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-05T16:59:59.999999Z')));
        $this->assertFalse(app(CostDueDate::class)->isPastDue($first->cost_due_date->format('Y-m-d'), $first->cost_due_timezone));
        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-05T17:00:00Z')));
        $this->assertTrue(app(CostDueDate::class)->isPastDue($first->cost_due_date->format('Y-m-d'), $first->cost_due_timezone));
        $this->assertFalse(app(CostDueDate::class)->isPastDue($next->cost_due_date->format('Y-m-d'), $next->cost_due_timezone));
    }

    public function test_ac59_receiving_persists_net_12_350_kg_without_another_tare_deduction(): void
    {
        $this->line->update(['planned_qty' => '12.350']);
        $result = $this->receive('12.350', 'net-weight-receipt');
        $this->assertSame('12.350', $result['total_qty']);
        $this->assertSame('RECEIVED', $result['plan_status']);
        $this->assertSame('12.350', GoodsReceipt::query()->sole()->lines()->sole()->accepted_qty);
        $this->assertSame('12.350', Lot::query()->sole()->original_qty);
        $this->assertSame('12.350', StockBalance::query()->sole()->qty);
        $this->assertSame('12.350', StockMovement::query()->sole()->qty_delta);
        $this->artisan('crm:reconcile-inventory')->assertSuccessful();
    }

    public function test_a_multi_product_receipt_creates_one_new_lot_per_product_with_its_actual_stock_condition(): void
    {
        $other = PurchasePlanLine::factory()->create(['purchase_plan_id' => $this->plan->id, 'line_no' => 2, 'planned_qty' => '2.250']);
        $input = $this->input('100');
        $input['lines'][] = ['purchase_plan_line_id' => $other->id, 'accepted_qty' => '2.250', 'condition' => 'HOLD'];
        $result = app(ReceiveGoods::class)->handle($this->actor, $this->plan->id, 'multi-product-receipt', $input);
        $this->assertSame('102.250', $result['total_qty']);
        $this->assertSame('RECEIVED', $result['plan_status']);
        $this->assertFalse($result['has_discrepancy']);
        $this->assertDatabaseCount('goods_receipts', 1);
        $this->assertDatabaseCount('goods_receipt_lines', 2);
        $this->assertDatabaseCount('lots', 2);
        $this->assertDatabaseCount('stock_events', 1);
        $this->assertDatabaseCount('stock_movements', 2);
        $this->assertDatabaseHas('stock_balances', ['condition' => 'SELLABLE', 'qty' => '100.000']);
        $this->assertDatabaseHas('stock_balances', ['condition' => 'HOLD', 'qty' => '2.250']);
        $this->assertSame(2, Lot::query()->distinct()->count('origin_receipt_line_id'));
        $this->artisan('crm:reconcile-inventory')->assertSuccessful();
    }

    public function test_over_receipt_requires_reason_and_records_exact_accepted_and_over_quantities_without_changing_the_plan(): void
    {
        $input = $this->input('101.125');
        try {
            app(ReceiveGoods::class)->handle($this->actor, $this->plan->id, 'missing-overage-reason', $input);
            $this->fail('Over-receipt needs a reason.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('lines.0.discrepancy_note', $error->errors());
        }
        $input['lines'][0]['discrepancy_note'] = 'Cân xác nhận giao thêm 1,125 kg.';
        $result = app(ReceiveGoods::class)->handle($this->actor, $this->plan->id, 'receive-over', $input);
        $receivedLine = GoodsReceipt::query()->whereKey($result['document_id'])->sole()->lines()->sole();
        $this->assertSame('101.125', $receivedLine->accepted_qty);
        $this->assertSame('1.125', $receivedLine->over_received_qty);
        $this->assertSame('100.000', $this->line->fresh()->planned_qty);
        $this->assertSame('101.125', StockBalance::query()->sole()->qty);
        $this->assertSame('RECEIVED', $this->plan->fresh()->status);
        $this->assertDatabaseMissing('request_results', ['request_key' => 'missing-overage-reason']);
    }

    public function test_replay_after_shift_closes_returns_original_receipt_and_stale_or_new_keys_do_not_duplicate_it(): void
    {
        $first = $this->receive();
        $this->shift->update(['status' => 'CLOSED', 'closed_at' => app(Clock::class)->now(), 'closed_by' => $this->actor->id]);
        $this->assertEquals($first, $this->receive());
        $this->expectDomain('SHIFT_CHANGED', fn () => $this->receive('96', 'receive-in-closed-shift'));
        $this->assertDatabaseCount('goods_receipts', 1);
        $this->assertDatabaseCount('lots', 1);
        $this->assertDatabaseCount('stock_events', 1);
        $this->assertDatabaseCount('notification_events', 1);
    }

    public function test_changed_plan_or_counting_shift_preserves_current_state_and_rolls_back_new_request_claim(): void
    {
        $this->receive();
        $this->expectDomain('PURCHASE_PLAN_VERSION_CONFLICT', fn () => $this->receive('4', 'stale-receive', 1));
        $this->shift->update(['status' => 'COUNTING']);
        $this->expectDomain('SHIFT_CHANGED', fn () => $this->receive('4', 'receive-during-count', 2));
        $this->assertSame('96.000', $this->line->fresh()->received_qty);
        $this->assertDatabaseMissing('request_results', ['request_key' => 'stale-receive']);
        $this->assertDatabaseMissing('request_results', ['request_key' => 'receive-during-count']);
        $this->assertDatabaseCount('goods_receipts', 1);
    }

    public function test_draft_closed_and_cancelled_plans_cannot_be_received(): void
    {
        $this->plan->update(['status' => 'DRAFT', 'sent_at' => null, 'sent_by' => null]);
        $this->expectDomain('PURCHASE_PLAN_STATE_INVALID', fn () => $this->receive('96', 'receive-draft'));
        $this->plan->update(['status' => 'SENT', 'sent_at' => app(Clock::class)->now(), 'sent_by' => $this->actor->id]);
        app(PurchasePlanCommands::class)->closeShort($this->actor, $this->plan->id, 'close-before-receive', ['site_id' => $this->site->id, 'version' => 1, 'reason' => 'Không giao.']);
        $this->expectDomain('PURCHASE_PLAN_STATE_INVALID', fn () => $this->receive('96', 'receive-closed', 2));
        $this->assertDatabaseCount('goods_receipts', 0);
        $this->assertDatabaseCount('lots', 0);
    }

    public function test_zero_confirmed_price_differs_from_unknown_and_needs_separate_cost_write_permission(): void
    {
        $input = $this->input('96');
        $input['lines'][0]['unit_cost'] = '0';
        app(ReceiveGoods::class)->handle($this->actor, $this->plan->id, 'receive-zero-cost', $input);
        $zero = Lot::query()->sole();
        $this->assertSame('KNOWN', $zero->cost_status);
        $this->assertSame('0.0000', $zero->currentCostVersion->unit_cost);
        $role = $this->actor->roles()->sole();
        $role->permissions()->detach($role->permissions()->where('code', 'costs.manage')->sole());
        $input = $this->input('4', 2);
        $input['lines'][0]['unit_cost'] = '12500';
        try {
            app(ReceiveGoods::class)->handle($this->actor, $this->plan->id, 'receive-unpermitted-cost', $input);
            $this->fail('A receipt does not implicitly grant cost write permission.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('goods_receipts', 1);
        }
        $this->receive('4', 'receive-unknown-cost', 2);
        $pending = Lot::query()->whereKeyNot($zero->id)->sole();
        $this->assertSame('PENDING', $pending->cost_status);
        $this->assertNull($pending->current_cost_version_id);
    }

    public function test_failure_after_lot_creation_rolls_back_receipt_lot_progress_stock_and_outbox_together(): void
    {
        Event::listen('eloquent.created: '.Lot::class, function (): never {
            throw new RuntimeException('Injected failure after receipt lot.');
        });
        try {
            $this->receive();
            $this->fail('Injected failure must escape the transaction.');
        } catch (RuntimeException $error) {
            $this->assertSame('Injected failure after receipt lot.', $error->getMessage());
        } finally {
            Event::forget('eloquent.created: '.Lot::class);
        }
        foreach (['goods_receipts', 'goods_receipt_lines', 'lots', 'lot_sale_price_suggestions', 'stock_events', 'stock_movements', 'stock_balances', 'notification_events', 'request_results'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->assertSame('SENT', $this->plan->fresh()->status);
        $this->assertSame('0.000', $this->line->fresh()->received_qty);
        $this->assertSame('96.000', $this->receive()['total_qty']);
    }

    public function test_failure_after_outbox_creation_also_rolls_back_the_ledger_and_the_same_key_can_be_retried(): void
    {
        Event::listen('eloquent.updated: '.RequestResult::class, function (): never {
            throw new RuntimeException('Injected failure while saving result.');
        });
        try {
            $this->receive('100');
            $this->fail('A failure after stock and outbox must still roll back.');
        } catch (RuntimeException $error) {
            $this->assertSame('Injected failure while saving result.', $error->getMessage());
        } finally {
            Event::forget('eloquent.updated: '.RequestResult::class);
        }
        foreach (['goods_receipts', 'lots', 'stock_events', 'stock_movements', 'notification_events', 'request_results'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->assertSame('RECEIVED', $this->receive('100')['plan_status']);
    }

    public function test_current_read_permission_is_required_on_replay_but_removed_write_permission_does_not_block_a_committed_result(): void
    {
        $first = $this->receive();
        $role = $this->actor->roles()->sole();
        $role->permissions()->detach($role->permissions()->where('code', 'goods-receipts.create')->sole());
        $this->assertEquals($first, $this->receive());
        $role->permissions()->detach($role->permissions()->where('code', 'goods-receipts.view')->sole());
        $this->expectException(AuthorizationException::class);
        $this->receive();
    }

    public function test_optional_images_require_same_actor_purpose_site_and_unused_link_but_no_image_does_not_block_receiving(): void
    {
        $good = Attachment::factory()->create(['owner_user_id' => $this->actor->id, 'site_id' => $this->site->id, 'purpose' => 'GOODS_RECEIPT_IMAGE']);
        foreach (['owner_user_id' => User::factory()->create()->id, 'site_id' => Site::factory()->create()->id, 'purpose' => 'PRODUCT_IMAGE'] as $field => $wrong) {
            $bad = Attachment::factory()->create(['owner_user_id' => $this->actor->id, 'site_id' => $this->site->id, 'purpose' => 'GOODS_RECEIPT_IMAGE', $field => $wrong]);
            try {
                app(ReceiveGoods::class)->handle($this->actor, $this->plan->id, 'bad-image-'.$field, [...$this->input(), 'attachment_ids' => [$bad->id]]);
                $this->fail('An unrelated image must not be attached.');
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('attachment_ids.0', $error->errors());
            }
        }
        $first = app(ReceiveGoods::class)->handle($this->actor, $this->plan->id, 'receive-with-image', [...$this->input(), 'attachment_ids' => [$good->id]]);
        $this->assertSame($good->id, GoodsReceipt::query()->whereKey($first['document_id'])->sole()->attachments()->sole()->id);
        try {
            app(ReceiveGoods::class)->handle($this->actor, $this->plan->id, 'reuse-image', [...$this->input('4', 2), 'attachment_ids' => [$good->id]]);
            $this->fail('An image is linked to one receipt only.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('attachment_ids.0', $error->errors());
        }
        $this->receive('4', 'receive-without-image', 2);
        $this->assertDatabaseCount('goods_receipt_attachments', 1);
        $this->assertDatabaseCount('goods_receipts', 2);
    }

    public function test_input_rejects_float_precision_zero_duplicate_sources_and_client_origin_or_product_fields(): void
    {
        foreach ([['lines.0.accepted_qty', 96.0], ['lines.0.accepted_qty', '0'], ['lines.0.accepted_qty', '-1'], ['lines.0.accepted_qty', '0.0001'],
            ['lines.0.unit_cost', 0], ['lines.0.unit_cost', '-1'], ['lines.0.product_id', Product::factory()->create()->id], ['received_at', '2026-12-01T10:00:00Z']] as $index => [$field, $value]) {
            $input = $this->input();
            data_set($input, $field, $value);
            try {
                app(ReceiveGoods::class)->handle($this->actor, $this->plan->id, 'bad-receipt-'.$index, $input);
                $this->fail('Invalid receipt input must fail at '.$field);
            } catch (ValidationException $error) {
                $this->assertArrayHasKey($field, $error->errors());
            }
        }
        $input = $this->input();
        $input['lines'][] = $input['lines'][0];
        try {
            app(ReceiveGoods::class)->handle($this->actor, $this->plan->id, 'duplicate-receipt-line', $input);
            $this->fail('Duplicate source lines must fail.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('lines.1.purchase_plan_line_id', $error->errors());
        }
        $this->assertDatabaseCount('goods_receipts', 0);
        $this->assertDatabaseCount('request_results', 0);
    }

    public function test_hold_receipt_uses_its_own_stock_condition_and_different_plan_lines_are_rejected(): void
    {
        $other = PurchasePlanLine::factory()->create();
        $input = $this->input();
        $input['lines'][0]['purchase_plan_line_id'] = $other->id;
        try {
            app(ReceiveGoods::class)->handle($this->actor, $this->plan->id, 'cross-plan-line', $input);
            $this->fail('Cannot receive another plan line.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('lines.0.purchase_plan_line_id', $error->errors());
        }
        $input = $this->input('100');
        $input['lines'][0]['condition'] = 'HOLD';
        app(ReceiveGoods::class)->handle($this->actor, $this->plan->id, 'hold-receipt', $input);
        $this->assertSame('HOLD', StockBalance::query()->sole()->condition);
        $this->assertSame('100.000', StockBalance::query()->sole()->qty);
        $this->assertSame('SUPPLIER_RECEIPT', StockEvent::query()->sole()->type);
        $this->assertSame($this->shift->business_period_id, StockMovement::query()->sole()->business_period_id);
        $this->artisan('crm:reconcile-inventory')->assertSuccessful();
    }
}
