<?php

namespace Tests\Feature\Core\Purchasing;

use App\Models\GoodsReceipt;
use App\Models\NotificationEvent;
use App\Models\Product;
use App\Models\PurchasePlan;
use App\Models\Role;
use App\Models\Site;
use App\Models\Supplier;
use App\Models\User;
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
use Illuminate\Validation\ValidationException;
use Tests\Support\UsesCommittedTransferDatabase;

class PurchasePlanCommandsTest extends TestCase
{
    use DatabaseMigrations, UsesCommittedTransferDatabase {
        UsesCommittedTransferDatabase::runDatabaseMigrations insteadof DatabaseMigrations;
    }

    private User $actor;

    private Site $site;

    private Product $product;

    private Supplier $supplier;

    protected function beforeRefreshingDatabase(): void
    {
        app(TestDatabaseGuard::class)->assertSafe();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        $this->actor = User::factory()->create();
        $this->actor->roles()->attach(Role::query()->where('code', 'manager')->sole());
        $this->site = Site::factory()->create();
        $this->actor->sites()->attach($this->site);
        $this->product = Product::factory()->create();
        $this->supplier = Supplier::factory()->create();
        app()->instance(Clock::class, new class implements Clock
        {
            public function now(): DateTimeImmutable
            {
                return new DateTimeImmutable('2026-12-02T18:00:00.123456Z');
            }
        });
    }

    private function input(): array
    {
        return ['site_id' => $this->site->id, 'code' => 'PO-TEST-1', 'supplier_id' => $this->supplier->id, 'expected_date' => '2026-12-03',
            'notes' => 'Giao sáng mai.', 'lines' => [['product_id' => $this->product->id, 'planned_qty' => '100', 'optional_expected_cost' => null, 'proposed_sale_price' => '15000']]];
    }

    private function state(int $version, ?string $reason = null): array
    {
        return ['site_id' => $this->site->id, 'version' => $version, ...($reason !== null ? ['reason' => $reason] : [])];
    }

    private function draft(): PurchasePlan
    {
        $result = app(PurchasePlanCommands::class)->save($this->actor, 'create-plan', $this->input());

        return PurchasePlan::query()->whereKey($result['document_id'])->firstOrFail();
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

    public function test_draft_normalizes_quantities_dates_null_and_zero_without_creating_stock(): void
    {
        $input = $this->input();
        $other = Product::factory()->create();
        $input['lines'][] = ['product_id' => $other->id, 'planned_qty' => '2.125', 'expected_date' => '2026-12-04', 'optional_expected_cost' => '0', 'proposed_sale_price' => '0'];
        $result = app(PurchasePlanCommands::class)->save($this->actor, 'draft-unknown-zero', $input);
        $plan = PurchasePlan::query()->whereKey($result['document_id'])->sole();
        $lines = $plan->lines()->orderBy('line_no')->get();
        $this->assertSame('DRAFT', $plan->status);
        $this->assertNull($lines[0]->optional_expected_cost);
        $this->assertSame('100.000', $lines[0]->planned_qty);
        $this->assertSame('2026-12-03', $lines[0]->expected_date->format('Y-m-d'));
        $this->assertSame('2026-12-04', $lines[1]->expected_date->format('Y-m-d'));
        $this->assertSame('0.0000', $lines[1]->optional_expected_cost);
        $this->assertSame('0.0000', $lines[1]->proposed_sale_price);
        foreach (['goods_receipts', 'lots', 'stock_events', 'stock_movements', 'stock_balances', 'notification_events'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->assertArrayNotHasKey('optional_expected_cost', $result);
    }

    public function test_send_records_one_outbox_event_without_increasing_stock_and_replay_precedes_current_state(): void
    {
        $plan = $this->draft();
        $commands = app(PurchasePlanCommands::class);
        $first = $commands->send($this->actor, $plan->id, 'send-plan', $this->state(1));
        $this->assertSame('SENT', $first['status']);
        $this->assertSame(2, $first['version']);
        $this->assertSame('123456', $plan->fresh()->sent_at->format('u'));
        $this->assertSame('purchase-plan.sent', NotificationEvent::query()->sole()->type);
        $commands->closeShort($this->actor, $plan->id, 'close-plan', $this->state(2, 'Nhà cung cấp hủy chuyến.'));
        $replay = $commands->send($this->actor, $plan->id, 'send-plan', $this->state(1));
        $this->assertEquals($first, $replay);
        $this->assertSame('CLOSED_SHORT', $plan->fresh()->status);
        $this->assertDatabaseCount('notification_events', 1);
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertDatabaseCount('lots', 0);
    }

    public function test_only_drafts_can_be_edited_and_stale_commands_leave_no_claim_or_changes(): void
    {
        $plan = $this->draft();
        $commands = app(PurchasePlanCommands::class);
        $edit = $commands->save($this->actor, 'edit-plan', [...$this->input(), 'version' => 1, 'notes' => 'Giao lại giờ.'], $plan->id);
        $this->assertSame(2, $edit['version']);
        $this->expectDomain('PURCHASE_PLAN_VERSION_CONFLICT', fn () => $commands->send($this->actor, $plan->id, 'stale-send', $this->state(1)));
        $commands->send($this->actor, $plan->id, 'valid-send', $this->state(2));
        $this->expectDomain('PURCHASE_PLAN_STATE_INVALID', fn () => $commands->save($this->actor, 'edit-sent', [...$this->input(), 'version' => 3], $plan->id));
        $this->assertDatabaseMissing('request_results', ['request_key' => 'stale-send']);
        $this->assertDatabaseMissing('request_results', ['request_key' => 'edit-sent']);
        $this->assertSame('Giao lại giờ.', $plan->fresh()->notes);
        $this->assertSame('100.000', $plan->lines()->sole()->planned_qty);
    }

    public function test_cancel_keeps_document_and_sent_metadata_with_mandatory_reason(): void
    {
        $commands = app(PurchasePlanCommands::class);
        $plan = $this->draft();
        $commands->send($this->actor, $plan->id, 'send-before-cancel', $this->state(1));
        $result = $commands->cancel($this->actor, $plan->id, 'cancel-sent', $this->state(2, '  Đặt nhầm ngày.  '));
        $this->assertSame('CANCELLED', $result['status']);
        $plan->refresh();
        $this->assertSame('Đặt nhầm ngày.', $plan->cancel_reason);
        $this->assertSame($this->actor->id, $plan->cancelled_by);
        $this->assertNotNull($plan->sent_at);
        $this->assertSame(1, $plan->lines()->count());
        $this->assertDatabaseCount('stock_events', 0);
    }

    public function test_partial_receipt_cannot_be_cancelled_and_close_short_preserves_received_and_expected_quantities(): void
    {
        $plan = PurchasePlan::factory()->sent()->create(['site_id' => $this->site->id, 'created_by' => $this->actor->id, 'status' => 'PARTIAL']);
        $receipt = GoodsReceipt::factory()->create(['purchase_plan_id' => $plan->id]);
        $line = $plan->lines()->create(['product_id' => $this->product->id, 'line_no' => 1, 'expected_date' => '2026-12-03', 'planned_qty' => '100.000', 'received_qty' => '96.000']);
        $commands = app(PurchasePlanCommands::class);
        $this->expectDomain('PURCHASE_PLAN_STATE_INVALID', fn () => $commands->cancel($this->actor, $plan->id, 'cancel-partial', $this->state(1, 'Không được xóa lần nhận.')));
        $result = $commands->closeShort($this->actor, $plan->id, 'close-short-partial', $this->state(1, 'Không giao 4kg còn lại.'));
        $this->assertSame('CLOSED_SHORT', $result['status']);
        $this->assertSame('100.000', $line->fresh()->planned_qty);
        $this->assertSame('96.000', $line->fresh()->received_qty);
        $this->assertDatabaseHas('goods_receipts', ['id' => $receipt->id]);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_cancel_checks_receipt_existence_even_if_status_is_inconsistent_and_close_checks_actual_remainder(): void
    {
        $plan = PurchasePlan::factory()->sent()->create(['site_id' => $this->site->id]);
        GoodsReceipt::factory()->create(['purchase_plan_id' => $plan->id]);
        $plan->lines()->create(['product_id' => $this->product->id, 'line_no' => 1, 'expected_date' => '2026-12-03', 'planned_qty' => '100.000', 'received_qty' => '101.000']);
        $commands = app(PurchasePlanCommands::class);
        $this->expectDomain('PURCHASE_PLAN_ALREADY_RECEIVED', fn () => $commands->cancel($this->actor, $plan->id, 'cancel-inconsistent', $this->state(1, 'Hủy sai.')));
        $this->expectDomain('PURCHASE_PLAN_NO_REMAINDER', fn () => $commands->closeShort($this->actor, $plan->id, 'close-without-remainder', $this->state(1, 'Không thiếu.')));
        $this->assertSame('SENT', $plan->fresh()->status);
    }

    public function test_copy_creates_a_new_draft_resets_progress_and_dates_without_mutating_source_or_stock(): void
    {
        $plan = $this->draft();
        app(PurchasePlanCommands::class)->send($this->actor, $plan->id, 'send-copy-source', $this->state(1));
        $plan->lines()->sole()->update(['received_qty' => '96.000']);
        $plan->refresh()->update(['status' => 'PARTIAL']);
        $input = [...$this->state(2), 'code' => 'po-copy', 'expected_date' => '2026-12-05'];
        $result = app(PurchasePlanCommands::class)->copy($this->actor, $plan->id, 'copy-previous', $input);
        $this->assertNotSame($plan->id, $result['document_id']);
        $copy = PurchasePlan::query()->whereKey($result['document_id'])->sole();
        $this->assertSame('PO-COPY', $copy->code);
        $this->assertSame('DRAFT', $copy->status);
        $this->assertNull($copy->sent_at);
        $this->assertSame('0.000', $copy->lines()->sole()->received_qty);
        $this->assertSame('2026-12-05', $copy->lines()->sole()->expected_date->format('Y-m-d'));
        $this->assertSame('96.000', $plan->lines()->sole()->received_qty);
        $this->assertEquals($result, app(PurchasePlanCommands::class)->copy($this->actor, $plan->id, 'copy-previous', $input));
        $this->assertDatabaseCount('purchase_plans', 2);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_replay_uses_current_read_permission_without_requiring_the_original_write_permission(): void
    {
        $input = $this->input();
        $commands = app(PurchasePlanCommands::class);
        $first = $commands->save($this->actor, 'save-acl-replay', $input);
        $role = $this->actor->roles()->sole();
        $role->permissions()->detach($role->permissions()->where('code', 'purchase-plans.manage')->sole());
        $this->assertEquals($first, $commands->save($this->actor, 'save-acl-replay', $input));
        $this->actor->sites()->detach();
        $this->expectException(AuthorizationException::class);
        $commands->save($this->actor, 'save-acl-replay', $input);
    }

    public function test_wrong_site_cannot_modify_or_copy_a_plan_even_for_an_actor_assigned_to_both_sites(): void
    {
        $plan = $this->draft();
        $other = Site::factory()->create();
        $this->actor->sites()->attach($other);
        $commands = app(PurchasePlanCommands::class);
        $this->expectDomain('PURCHASE_PLAN_SITE_IMMUTABLE', fn () => $commands->save($this->actor, 'cross-site-edit', [...$this->input(), 'site_id' => $other->id, 'version' => 1], $plan->id));
        $this->expectDomain('PURCHASE_PLAN_SITE_IMMUTABLE', fn () => $commands->copy($this->actor, $plan->id, 'cross-site-copy', ['site_id' => $other->id, 'version' => 1, 'code' => 'PO-CROSS', 'expected_date' => '2026-12-04']));
        $this->assertSame($this->site->id, $plan->fresh()->site_id);
        $this->assertDatabaseCount('purchase_plans', 1);
    }

    public function test_cost_reader_cannot_clear_change_or_remove_a_saved_price_but_can_change_quantity(): void
    {
        $commands = app(PurchasePlanCommands::class);
        $input = $this->input();
        $input['lines'][0]['optional_expected_cost'] = '12000';
        $created = $commands->save($this->actor, 'priced-plan', $input);
        $role = $this->actor->roles()->sole();
        $role->permissions()->detach($role->permissions()->where('code', 'costs.manage')->sole());
        $input['lines'][0]['planned_qty'] = '101';
        $commands->save($this->actor, 'keep-cost-edit-qty', [...$input, 'version' => 1], $created['document_id']);
        foreach ([null, '0', '12001'] as $index => $cost) {
            $changed = [...$input, 'version' => 2];
            $changed['lines'][0]['optional_expected_cost'] = $cost;
            try {
                $commands->save($this->actor, 'unauthorized-cost-'.$index, $changed, $created['document_id']);
                $this->fail('Changing a price requires its own permission.');
            } catch (AuthorizationException) {
                $this->assertDatabaseMissing('request_results', ['request_key' => 'unauthorized-cost-'.$index]);
            }
        }
        $plan = PurchasePlan::query()->whereKey($created['document_id'])->sole();
        $this->assertSame('12000.0000', $plan->lines()->sole()->optional_expected_cost);
        $this->assertSame('101.000', $plan->lines()->sole()->planned_qty);
        $role->permissions()->detach($role->permissions()->where('code', 'costs.view')->sole());
        $this->expectException(AuthorizationException::class);
        $commands->save($this->actor, 'invisible-cost-edit', [...$input, 'version' => 2], $created['document_id']);
    }

    public function test_invalid_quantities_dates_versions_duplicate_products_and_unknown_fields_are_rejected_at_their_field(): void
    {
        $invalids = [
            ['lines.0.planned_qty', '0'], ['lines.0.planned_qty', '-1'], ['lines.0.planned_qty', '1.0001'], ['lines.0.planned_qty', 1.5],
            ['lines.0.optional_expected_cost', '-0.0001'], ['lines.0.optional_expected_cost', 0], ['lines.0.proposed_sale_price', '2.00001'],
            ['expected_date', '2026-02-31'], ['expected_date', '0999-12-31'], ['lines.0.expected_date', '10000-01-01'], ['lines.0.received_qty', '5'], ['status', 'SENT'],
        ];
        foreach ($invalids as $index => [$field, $value]) {
            $input = $this->input();
            data_set($input, $field, $value);
            try {
                app(PurchasePlanCommands::class)->save($this->actor, 'invalid-plan-'.$index, $input);
                $this->fail('Invalid plan should fail: '.$field);
            } catch (ValidationException $error) {
                $this->assertArrayHasKey($field, $error->errors());
            }
        }
        $input = $this->input();
        $input['lines'][] = $input['lines'][0];
        try {
            app(PurchasePlanCommands::class)->save($this->actor, 'duplicate-product', $input);
            $this->fail('Duplicate products must fail.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('lines.1.product_id', $error->errors());
        }
        $plan = $this->draft();
        foreach ([1.0, true, '1e0', '1.0', '4294967296'] as $version) {
            try {
                app(PurchasePlanCommands::class)->send($this->actor, $plan->id, 'bad-plan-version', ['site_id' => $this->site->id, 'version' => $version]);
                $this->fail('Version must be a bounded integer.');
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('version', $error->errors());
            }
        }
        $this->assertDatabaseCount('purchase_plans', 1);
        $this->assertDatabaseCount('request_results', 1);
    }

    public function test_inactive_catalog_blocks_new_drafts_and_sends_but_not_historical_replay(): void
    {
        $commands = app(PurchasePlanCommands::class);
        $input = $this->input();
        $first = $commands->save($this->actor, 'historical-plan', $input);
        $this->supplier->update(['is_active' => false]);
        $this->assertEquals($first, $commands->save($this->actor, 'historical-plan', $input));
        foreach (['save', 'send'] as $operation) {
            try {
                $operation === 'save'
                    ? $commands->save($this->actor, 'inactive-supplier-save', [...$input, 'code' => 'PO-OTHER'])
                    : $commands->send($this->actor, $first['document_id'], 'inactive-supplier-send', $this->state(1));
                $this->fail('Inactive supplier must block a new command.');
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('supplier_id', $error->errors());
            }
        }
        $this->supplier->update(['is_active' => true]);
        $this->product->update(['is_active' => false]);
        try {
            $commands->send($this->actor, $first['document_id'], 'inactive-product-send', $this->state(1));
            $this->fail('Inactive product must block sending.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('lines.0.product_id', $error->errors());
        }
        $this->assertDatabaseCount('notification_events', 0);
    }

    public function test_duplicate_code_is_a_field_error_and_failed_result_authorization_rolls_back_the_draft(): void
    {
        $this->draft();
        try {
            app(PurchasePlanCommands::class)->save($this->actor, 'duplicate-code', $this->input());
            $this->fail('Duplicate code must produce validation.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('code', $error->errors());
            $this->assertDatabaseMissing('request_results', ['request_key' => 'duplicate-code']);
        }
        $role = $this->actor->roles()->sole();
        $role->permissions()->detach($role->permissions()->whereIn('code', ['purchase-plans.view', 'goods-receipts.view', 'goods-receipts.create'])->pluck('id'));
        try {
            app(PurchasePlanCommands::class)->save($this->actor, 'cannot-read-result', [...$this->input(), 'code' => 'PO-HIDDEN']);
            $this->fail('A committed result must remain readable to its actor.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('purchase_plans', ['code' => 'PO-HIDDEN']);
            $this->assertDatabaseMissing('request_results', ['request_key' => 'cannot-read-result']);
        }
    }
}
