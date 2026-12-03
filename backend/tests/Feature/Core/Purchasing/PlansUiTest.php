<?php

namespace Tests\Feature\Core\Purchasing;

use App\Livewire\Context\SiteSwitcher;
use App\Livewire\Purchasing\Plans\Form;
use App\Livewire\Purchasing\Plans\Index;
use App\Livewire\Purchasing\Plans\Show;
use App\Models\Permission;
use App\Models\Product;
use App\Models\PurchasePlan;
use App\Models\Role;
use App\Models\Site;
use App\Models\Supplier;
use App\Models\User;
use App\Modules\Purchasing\PurchasePlanCommands;
use App\Support\Clock\Clock;
use App\Support\Database\TestDatabaseGuard;
use Database\Seeders\PermissionSeeder;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use RuntimeException;
use Tests\Support\UsesCommittedTransferDatabase;
use Tests\Unit\Shared\FrozenClock;

class PlansUiTest extends TestCase
{
    use DatabaseMigrations, UsesCommittedTransferDatabase {
        UsesCommittedTransferDatabase::runDatabaseMigrations insteadof DatabaseMigrations;
    }

    private Site $site;

    private Supplier $supplier;

    private Product $product;

    protected function beforeRefreshingDatabase(): void
    {
        app(TestDatabaseGuard::class)->assertSafe();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-02T10:00:00.123456Z')));
        $this->site = Site::factory()->create(['name' => 'Điểm nhận chính']);
        $this->supplier = Supplier::factory()->create(['name' => 'Nhà cung cấp rau củ']);
        $this->product = Product::factory()->create(['name' => 'Cà chua nhận buổi sáng']);
    }

    public function test_create_uses_friendly_catalog_names_decimal_strings_and_per_line_dates_without_stock(): void
    {
        $actor = $this->actor();
        $this->actingAs($actor, 'web')->withSession(['crm.site_id' => $this->site->id]);
        $component = Livewire::test(Form::class)->assertSee('Điểm nhận chính')->assertSee($this->supplier->name)->assertSee($this->product->name);
        $component->set('form.code', 'DK-UI')->set('form.supplier_id', $this->supplier->id)->set('form.expected_date', '2026-12-03')
            ->set('form.lines.0.product_id', $this->product->id)->set('form.lines.0.planned_qty', '100.125')->set('form.lines.0.expected_date', '2026-12-04')
            ->set('form.lines.0.optional_expected_cost', null)->set('form.lines.0.proposed_sale_price', '15000')->call('save')->assertHasNoErrors()->assertRedirect();
        $plan = PurchasePlan::query()->sole();
        $line = $plan->lines()->sole();
        $this->assertSame($this->site->id, $plan->site_id);
        $this->assertSame('DRAFT', $plan->status);
        $this->assertSame('100.125', $line->planned_qty);
        $this->assertSame('2026-12-04', $line->expected_date->format('Y-m-d'));
        $this->assertNull($line->optional_expected_cost);
        $this->assertSame('15000.0000', $line->proposed_sale_price);
        $this->assertDatabaseCount('stock_events', 0);
        $this->assertDatabaseCount('lots', 0);
    }

    public function test_list_retains_date_filter_errors_without_unassigned_site_data(): void
    {
        $actor = $this->actor();
        $this->draft($actor);
        $other = Site::factory()->create(['name' => 'Điểm ngoài quyền']);
        $otherPlan = PurchasePlan::factory()->create(['site_id' => $other->id, 'code' => 'DK-SECRET']);
        $this->actingAs($actor, 'web')->withSession(['crm.site_id' => $this->site->id]);
        Livewire::test(Index::class)->assertSee('DK-SOURCE')->assertDontSee('DK-SECRET')->set('search', 'không-có')->assertDontSee('DK-SOURCE');
        Livewire::test(Index::class)->set('expectedFrom', '2026-12-05')->set('expectedTo', '2026-12-01')->assertSet('expectedTo', '2026-12-01')->assertViewHas('filterError', fn ($message) => $message !== '');
        $this->get(route('crm.purchase-plans.show', $otherPlan->id))->assertForbidden();
    }

    public function test_no_command_site_still_lists_authorized_points_but_creation_requires_selection(): void
    {
        $actor = $this->actor();
        $second = Site::factory()->create();
        $actor->sites()->attach($second);
        $this->actingAs($actor, 'web');
        Livewire::test(Index::class)->assertSee('Tất cả sạp')->assertViewHas('canCreate', false);
        Livewire::test(Form::class)->assertSee('Chọn điểm làm việc')->assertDontSee('Lưu nháp và xem lại');
        $this->withSession(['crm.site_id' => $this->site->id]);
        Livewire::test(SiteSwitcher::class)->assertSee('wire:confirm=', false);
        $this->get(route('crm.purchase-plans.create'))->assertOk()->assertSee('data-crm-dirty="true"', false)->assertSee('Điểm nhận chính');
    }

    public function test_send_has_separate_confirmation_and_sent_detail_is_read_only_without_stock_writes(): void
    {
        $actor = $this->actor();
        $plan = $this->draft($actor);
        $this->actingAs($actor, 'web');
        $component = Livewire::test(Show::class, ['plan' => $plan->id])->call('prepare', 'send')->assertSet('operation', 'send')->assertSee('Gửi phiếu dự kiến');
        $this->assertSame('DRAFT', $plan->fresh()->status);
        $component->call('confirm')->assertHasNoErrors()->assertSee('Đã gửi phiếu dự kiến')->assertDontSee('Sửa nháp');
        $this->assertSame('SENT', $plan->fresh()->status);
        Livewire::test(Form::class, ['plan' => $plan->id])->assertForbidden();
        $this->assertDatabaseCount('stock_events', 0);
        $this->assertDatabaseCount('goods_receipts', 0);
    }

    public function test_receiving_staff_reads_sent_plan_without_supplier_costs_or_management_controls(): void
    {
        $manager = $this->actor();
        $plan = $this->draft($manager, ['optional_expected_cost' => '12345.6789']);
        app(PurchasePlanCommands::class)->send($manager, $plan->id, 'send-staff', ['site_id' => $this->site->id, 'version' => 1]);
        $staff = $this->actor(['goods-receipts.view', 'goods-receipts.create']);
        $this->actingAs($staff, 'web')->withSession(['crm.site_id' => $this->site->id]);
        $this->get(route('crm.purchase-plans.show', $plan->id))->assertOk()->assertSee($this->product->name)->assertDontSee($this->supplier->name)->assertDontSee('12345.6789')->assertDontSee('12.345,6789')->assertDontSee('Giá nhập dự kiến/kg');
        Livewire::test(Show::class, ['plan' => $plan->id])->assertDontSee('Sửa nháp')->call('prepare', 'cancel')->assertForbidden();
    }

    public function test_copy_creates_new_draft_at_source_site_with_new_dates_and_zero_received_quantity(): void
    {
        $actor = $this->actor();
        $plan = $this->draft($actor);
        app(PurchasePlanCommands::class)->send($actor, $plan->id, 'send-copy', ['site_id' => $this->site->id, 'version' => 1]);
        $other = Site::factory()->create();
        $actor->sites()->attach($other);
        $this->actingAs($actor, 'web')->withSession(['crm.site_id' => $other->id]);
        Livewire::test(Show::class, ['plan' => $plan->id])->call('prepare', 'copy')->set('form.code', 'DK-COPY')->set('form.expected_date', '2026-12-08')->call('confirm')->assertHasNoErrors()->assertRedirect();
        $copy = PurchasePlan::query()->where('code', 'DK-COPY')->sole();
        $this->assertSame($this->site->id, $copy->site_id);
        $this->assertSame('DRAFT', $copy->status);
        $this->assertSame('2026-12-08', $copy->expected_date->format('Y-m-d'));
        $this->assertSame('2026-12-08', $copy->lines()->sole()->expected_date->format('Y-m-d'));
        $this->assertSame('0.000', $copy->lines()->sole()->received_qty);
        $this->assertSame('SENT', $plan->fresh()->status);
    }

    public function test_cancel_and_close_short_require_reason_and_keep_request_key_until_resolved(): void
    {
        $actor = $this->actor();
        $plan = $this->draft($actor);
        $this->actingAs($actor, 'web');
        $component = Livewire::test(Show::class, ['plan' => $plan->id])->call('prepare', 'cancel');
        $key = $component->get('requestKey');
        $component->call('confirm')->assertHasErrors('form.reason')->assertSet('requestKey', $key)->set('form.reason', 'Nhà cung cấp không giao')->call('confirm')->assertHasNoErrors()->assertSee('Đã hủy');
        $this->assertSame('CANCELLED', $plan->fresh()->status);
        $second = $this->draft($actor, code: 'DK-CLOSE');
        app(PurchasePlanCommands::class)->send($actor, $second->id, 'send-close', ['site_id' => $this->site->id, 'version' => 1]);
        Livewire::test(Show::class, ['plan' => $second->id])->call('prepare', 'close_short')->set('form.reason', 'Không giao phần còn lại')->call('confirm')->assertHasNoErrors()->assertSee('Đã đóng thiếu');
        $this->assertSame('CLOSED_SHORT', $second->fresh()->status);
        $this->assertSame('100.000', $second->lines()->sole()->planned_qty);
    }

    public function test_stale_form_keeps_data_and_key_and_does_not_automatically_send(): void
    {
        $actor = $this->actor();
        $plan = $this->draft($actor);
        $this->actingAs($actor, 'web');
        $component = Livewire::test(Form::class, ['plan' => $plan->id])->set('form.notes', 'Nội dung chưa lưu');
        $key = $component->get('requestKey');
        $plan->update(['version' => 2]);
        $component->call('save')->assertSet('form.notes', 'Nội dung chưa lưu')->assertSet('requestKey', $key)->assertSee('Phiếu đã thay đổi');
        $component->assertSet('pending', false)->assertDispatched('crm-command-resolved');
        $this->assertSame('DRAFT', $plan->fresh()->status);
        $this->assertDatabaseCount('notification_events', 0);
    }

    public function test_cost_reader_without_cost_manage_preserves_existing_price_while_editing_notes(): void
    {
        $manager = $this->actor();
        $plan = $this->draft($manager, ['optional_expected_cost' => '12345.6789']);
        $editor = $this->actor(['purchase-plans.view', 'purchase-plans.manage', 'suppliers.view', 'costs.view']);
        $this->actingAs($editor, 'web');
        Livewire::test(Form::class, ['plan' => $plan->id])->assertSee('12.345,6789')->set('form.notes', 'Giữ nguyên giá dự kiến')->call('save')->assertHasNoErrors()->assertRedirect();
        $this->assertSame('12345.6789', $plan->lines()->sole()->optional_expected_cost);
        $this->assertSame('Giữ nguyên giá dự kiến', $plan->fresh()->notes);
        $blind = $this->actor(['purchase-plans.view', 'purchase-plans.manage', 'suppliers.view']);
        $this->actingAs($blind, 'web');
        Livewire::test(Form::class, ['plan' => $plan->id])->assertForbidden();
    }

    public function test_known_validation_releases_browser_pending_without_private_livewire_internals(): void
    {
        $this->actingAs($this->actor(), 'web')->withSession(['crm.site_id' => $this->site->id]);
        Livewire::test(Form::class)->assertDontSee('__instance', false)->assertDontSee('serverMemo', false)
            ->call('save')->assertHasErrors('form.supplier_id')
            ->assertSet('pending', false)->assertDispatched('crm-command-resolved');
        $this->assertDatabaseCount('purchase_plans', 0);
    }

    public function test_lookup_missing_keeps_original_payload_for_retry_after_first_response_was_lost(): void
    {
        $this->actingAs($this->actor(), 'web')->withSession(['crm.site_id' => $this->site->id]);
        $component = Livewire::test(Form::class)->set('form.code', 'DK-LOOKUP-MISSING')->set('form.supplier_id', $this->supplier->id)
            ->set('form.lines.0.product_id', $this->product->id)->set('form.lines.0.planned_qty', '12.125');
        $key = $component->get('requestKey');
        $component->call('lookupResult')->assertSet('pending', true)->assertSet('requestKey', $key)->assertSee('Chưa tìm thấy kết quả lưu')
            ->assertSet('lastInput.code', 'DK-LOOKUP-MISSING')->assertSet('lastInput.lines.0.planned_qty', '12.125');
        $component->call('save')->assertHasNoErrors()->assertRedirect();
        $plan = PurchasePlan::query()->sole();
        $this->assertSame('DK-LOOKUP-MISSING', $plan->code);
        $this->assertSame('12.125', $plan->lines()->sole()->planned_qty);
    }

    public function test_plan_lookup_after_committed_save_uses_current_read_without_manage_permission(): void
    {
        $actor = $this->actor(['purchase-plans.view', 'purchase-plans.manage', 'suppliers.view']);
        $plan = $this->draft($actor);
        $this->actingAs($actor, 'web');
        $component = Livewire::test(Form::class, ['plan' => $plan->id])->set('form.notes', 'Đã lưu nhưng mất phản hồi');
        app(PurchasePlanCommands::class)->save($actor, $component->get('requestKey'), [...$component->get('form'), 'site_id' => $this->site->id, 'version' => 1], $plan->id);
        $actor->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'purchase-plans.manage')->sole());
        $component->call('lookupResult')->assertRedirect(route('crm.purchase-plans.show', $plan->id));
        $this->assertSame(2, $plan->fresh()->version);
        $this->assertSame('Đã lưu nhưng mất phản hồi', $plan->fresh()->notes);
        $this->assertDatabaseCount('purchase_plans', 1);
    }

    public function test_open_priced_draft_fails_closed_when_cost_read_is_revoked_mid_form(): void
    {
        $manager = $this->actor();
        $plan = $this->draft($manager, ['optional_expected_cost' => '12345.6789']);
        $editor = $this->actor(['purchase-plans.view', 'purchase-plans.manage', 'suppliers.view', 'costs.view']);
        $this->actingAs($editor, 'web');
        $component = Livewire::test(Form::class, ['plan' => $plan->id])->assertSee('12.345,6789');
        $editor->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'costs.view')->sole());
        $component->call('$refresh')->assertForbidden();
        $this->assertSame(1, $plan->fresh()->version);
    }

    public function test_copy_unknown_failure_and_missing_lookup_retry_same_payload_without_duplicate_draft(): void
    {
        $actor = $this->actor();
        $plan = $this->draft($actor);
        $this->actingAs($actor, 'web');
        $component = Livewire::test(Show::class, ['plan' => $plan->id])->call('prepare', 'copy')->set('form.code', 'DK-COPY-UNKNOWN')->set('form.expected_date', '2026-12-08');
        $key = $component->get('requestKey');
        $event = 'eloquent.created: '.PurchasePlan::class;
        Event::listen($event, fn () => throw new RuntimeException('Injected copy response failure.'));
        try {
            $component->call('confirm')->assertSet('pending', true)->assertSet('requestKey', $key)->assertNotDispatched('crm-command-resolved');
        } finally {
            Event::forget($event);
        }
        $this->assertDatabaseCount('purchase_plans', 1);
        $input = $component->get('lastInput');
        $component->call('lookupResult')->assertSet('pending', true)->assertSet('requestKey', $key)->assertSet('lastInput', $input)->assertSee('Chưa tìm thấy kết quả');
        $component->call('confirm')->assertHasNoErrors()->assertRedirect();
        $this->assertDatabaseCount('purchase_plans', 2);
        $this->assertSame(1, PurchasePlan::query()->where('code', 'DK-COPY-UNKNOWN')->count());
    }

    public function test_copy_committed_with_lost_response_looks_up_after_manage_revoke_without_creating_again(): void
    {
        $actor = $this->actor(['purchase-plans.view', 'purchase-plans.manage', 'suppliers.view']);
        $plan = $this->draft($actor);
        $this->actingAs($actor, 'web');
        $component = Livewire::test(Show::class, ['plan' => $plan->id])->call('prepare', 'copy')->set('form.code', 'DK-COPY-LOST')->set('form.expected_date', '2026-12-09');
        $result = app(PurchasePlanCommands::class)->copy($actor, $plan->id, $component->get('requestKey'), ['site_id' => $this->site->id, 'version' => 1,
            'code' => 'DK-COPY-LOST', 'expected_date' => '2026-12-09']);
        $actor->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'purchase-plans.manage')->sole());
        $component->call('lookupResult')->assertRedirect(route('crm.purchase-plans.show', $result['document_id']));
        $this->assertDatabaseCount('purchase_plans', 2);
        $this->assertSame(1, $plan->fresh()->version);
    }

    public function test_unknown_plan_action_cannot_be_closed_to_rotate_the_request_key(): void
    {
        $actor = $this->actor();
        $plan = $this->draft($actor);
        $this->actingAs($actor, 'web');
        Livewire::test(Show::class, ['plan' => $plan->id])->call('prepare', 'copy')->call('lookupResult')->assertSet('pending', true)->call('cancelForm')->assertStatus(409);
        $this->assertDatabaseCount('purchase_plans', 1);
    }

    /** @param list<string>|null $permissions */
    private function actor(?array $permissions = null): User
    {
        $actor = User::factory()->create();
        if ($permissions === null) {
            $role = Role::query()->where('code', 'manager')->sole();
        } else {
            $role = Role::factory()->create();
            $role->permissions()->sync(Permission::query()->whereIn('code', $permissions)->pluck('id'));
        }
        $actor->roles()->attach($role);
        $actor->sites()->attach($this->site);

        return $actor;
    }

    /** @param array<string, mixed> $lineOverrides */
    private function draft(User $actor, array $lineOverrides = [], string $code = 'DK-SOURCE'): PurchasePlan
    {
        $result = app(PurchasePlanCommands::class)->save($actor, 'save-'.$code, ['site_id' => $this->site->id, 'supplier_id' => $this->supplier->id,
            'code' => $code, 'expected_date' => '2026-12-03', 'notes' => 'Giao đúng giờ', 'lines' => [[...['product_id' => $this->product->id,
                'planned_qty' => '100', 'expected_date' => '2026-12-03', 'optional_expected_cost' => null, 'proposed_sale_price' => '15000', 'notes' => null], ...$lineOverrides]]]);

        return PurchasePlan::query()->whereKey($result['document_id'])->firstOrFail();
    }
}
