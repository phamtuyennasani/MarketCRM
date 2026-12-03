<?php

namespace Tests\Feature\Core\Purchasing;

use App\Livewire\Purchasing\ReceiptShow;
use App\Livewire\Purchasing\ReceiptsIndex;
use App\Livewire\Purchasing\ReceiveForm;
use App\Models\GoodsReceipt;
use App\Models\Lot;
use App\Models\Permission;
use App\Models\Product;
use App\Models\PurchasePlan;
use App\Models\PurchasePlanLine;
use App\Models\Role;
use App\Models\Shift;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Modules\Purchasing\Actions\ReceiveGoods;
use App\Support\Clock\Clock;
use App\Support\Database\TestDatabaseGuard;
use Database\Seeders\PermissionSeeder;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use RuntimeException;
use Tests\Support\UsesCommittedTransferDatabase;
use Tests\Unit\Shared\FrozenClock;

class ReceiptsUiTest extends TestCase
{
    use DatabaseMigrations, UsesCommittedTransferDatabase {
        UsesCommittedTransferDatabase::runDatabaseMigrations insteadof DatabaseMigrations;
    }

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
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-02T10:00:00.123456Z')));
        $this->site = Site::factory()->create(['name' => 'Điểm nhận buổi chiều', 'opening_status' => 'READY_TO_OPERATE', 'ready_at' => app(Clock::class)->now()]);
        $this->shift = Shift::factory()->create(['site_id' => $this->site->id]);
        $this->plan = PurchasePlan::factory()->sent()->create(['site_id' => $this->site->id, 'code' => 'DK-RECEIVE-UI', 'supplier_id' => Supplier::factory()->create(['name' => 'Nhà cung cấp riêng tư'])->id]);
        $this->line = PurchasePlanLine::factory()->create(['purchase_plan_id' => $this->plan->id, 'planned_qty' => '100.000', 'optional_expected_cost' => '12345.6789',
            'product_id' => Product::factory()->create(['name' => 'Cà chua cân tại điểm'])->id]);
    }

    public function test_fill_remaining_and_review_do_not_post_until_explicit_confirmation_then_only_actual_kg_is_added(): void
    {
        $this->actingAs($this->actor(), 'web');
        $component = Livewire::test(ReceiveForm::class, ['plan' => $this->plan->id])
            ->assertSee('Cà chua cân tại điểm')->assertSee('Điểm nhận buổi chiều')->assertDontSee('Nhà cung cấp riêng tư')->assertDontSee('12345.6789')->assertDontSee('12.345,6789')
            ->call('fillRemaining')->assertSet('form.lines.0.accepted_qty', '100.000')->assertSet('form.lines.0.selected', true);
        $this->assertDatabaseCount('goods_receipts', 0);
        $this->assertDatabaseCount('stock_movements', 0);
        $component->set('form.lines.0.accepted_qty', '96.125')->call('prepare')->assertHasNoErrors()->assertSet('confirmationOpen', true)->assertSee('96.125');
        $this->assertDatabaseCount('goods_receipts', 0);
        $component->call('receive')->assertHasNoErrors()->assertRedirect();
        $this->assertSame('96.125', StockBalance::query()->sole()->qty);
        $this->assertSame('100.000', $this->line->fresh()->planned_qty);
        $this->assertSame('96.125', $this->line->fresh()->received_qty);
        $this->assertSame('PARTIAL', $this->plan->fresh()->status);
        Livewire::test(ReceiptShow::class, ['receipt' => GoodsReceipt::query()->sole()->id])->assertSee('96.125')->assertSee('Cà chua cân tại điểm')
            ->assertDontSee('Nhà cung cấp riêng tư')->assertDontSee('12345.6789')->assertDontSee('12.345,6789')->assertDontSee('Giá vốn/kg');
        $this->assertSame('PENDING', Lot::query()->sole()->cost_status);
    }

    public function test_over_receipt_validation_releases_pending_explicitly_and_keeps_weights_and_key_for_correction(): void
    {
        $this->actingAs($this->actor(), 'web');
        $component = Livewire::test(ReceiveForm::class, ['plan' => $this->plan->id])->call('fillRemaining')->set('form.lines.0.accepted_qty', '101.125')->call('prepare');
        $key = $component->get('requestKey');
        $component->call('receive')->assertHasErrors('form.lines.0.discrepancy_note')->assertSet('pending', false)->assertDispatched('crm-command-resolved')
            ->assertSet('requestKey', $key)->assertSet('form.lines.0.accepted_qty', '101.125');
        $this->assertDatabaseCount('goods_receipts', 0);
        $component->call('cancelReview')->set('form.lines.0.discrepancy_note', 'Cân xác nhận giao thêm')->call('prepare')->call('receive')->assertHasNoErrors()->assertRedirect();
        $line = GoodsReceipt::query()->sole()->lines()->sole();
        $this->assertSame('101.125', $line->accepted_qty);
        $this->assertSame('1.125', $line->over_received_qty);
        $this->assertSame('Cân xác nhận giao thêm', $line->discrepancy_note);
        $this->assertSame('100.000', $this->line->fresh()->planned_qty);
    }

    public function test_multiple_products_keep_decimal_weights_and_hold_condition(): void
    {
        PurchasePlanLine::factory()->create(['purchase_plan_id' => $this->plan->id, 'line_no' => 2, 'planned_qty' => '2.250']);
        $this->actingAs($this->actor(), 'web');
        Livewire::test(ReceiveForm::class, ['plan' => $this->plan->id])->call('fillRemaining')->set('form.lines.1.condition', 'HOLD')
            ->call('prepare')->assertViewHas('totalQty', '102.250')->call('receive')->assertHasNoErrors()->assertRedirect();
        $this->assertDatabaseHas('stock_balances', ['condition' => 'SELLABLE', 'qty' => '100.000']);
        $this->assertDatabaseHas('stock_balances', ['condition' => 'HOLD', 'qty' => '2.250']);
        $this->assertDatabaseCount('goods_receipts', 1);
        $this->assertDatabaseCount('lots', 2);
    }

    public function test_stale_version_keeps_form_until_explicit_reload_and_never_posts_automatically(): void
    {
        $this->actingAs($this->actor(), 'web');
        $component = Livewire::test(ReceiveForm::class, ['plan' => $this->plan->id])->call('fillRemaining')->set('form.lines.0.accepted_qty', '96')->call('prepare');
        $key = $component->get('requestKey');
        $this->plan->update(['version' => 2]);
        $component->call('receive')->assertSet('pending', false)->assertDispatched('crm-command-resolved')->assertSet('requestKey', $key)
            ->assertSet('expectedVersion', 1)->assertSet('form.lines.0.accepted_qty', '96')->assertSee('Phiếu đã có thay đổi');
        $this->assertDatabaseCount('goods_receipts', 0);
        $component->call('reloadForReview')->assertSet('expectedVersion', 2)->assertSet('confirmationOpen', false)->assertSet('form.lines.0.accepted_qty', '96');
        $this->assertNotSame($key, $component->get('requestKey'));
        $this->assertDatabaseCount('goods_receipts', 0);
    }

    public function test_shift_changed_rejects_receipt_and_no_open_shift_prepare_retains_weights(): void
    {
        $this->actingAs($this->actor(), 'web');
        $component = Livewire::test(ReceiveForm::class, ['plan' => $this->plan->id])->call('fillRemaining')->call('prepare');
        $key = $component->get('requestKey');
        $this->shift->update(['status' => 'COUNTING']);
        $component->call('receive')->assertSet('pending', false)->assertDispatched('crm-command-resolved')->assertSet('requestKey', $key)->assertSee('Ca đã thay đổi');
        $component->call('reloadForReview')->assertSet('expectedShiftId', null)->assertSet('form.lines.0.accepted_qty', '100.000')
            ->call('prepare')->assertHasErrors('form.shift')->assertSet('confirmationOpen', false);
        $this->assertDatabaseCount('goods_receipts', 0);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_private_image_uses_cookie_web_route_and_links_only_on_confirmation(): void
    {
        Storage::fake('local');
        $actor = $this->actor();
        $this->actingAs($actor, 'web');
        $component = Livewire::test(ReceiveForm::class, ['plan' => $this->plan->id])->set('photo', UploadedFile::fake()->image('can-hang.png', 100, 80))->call('uploadPhoto')->assertHasNoErrors();
        $images = $component->get('images');
        $this->assertCount(1, $images);
        $this->assertSame(route('crm.receipt-images.show', $images[0]['id']), $images[0]['url']);
        $this->assertDatabaseCount('goods_receipt_attachments', 0);
        $this->get($images[0]['url'])->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $component->call('fillRemaining')->call('prepare')->call('receive')->assertRedirect();
        $receipt = GoodsReceipt::query()->sole();
        $this->assertSame($images[0]['id'], $receipt->attachments()->sole()->id);
        $this->get(route('crm.goods-receipts.show', $receipt->id))->assertOk()->assertSee($images[0]['url'], false)->assertDontSee('/api/v1/receipt-images/', false);
        $this->actingAs($this->actor(site: Site::factory()->create()), 'web');
        $this->get($images[0]['url'])->assertForbidden();
    }

    public function test_unassigned_documents_and_receipt_without_current_read_are_forbidden(): void
    {
        $owner = $this->actor();
        $result = $this->receive($owner);
        $outsider = $this->actor(site: Site::factory()->create());
        $this->actingAs($outsider, 'web')->withSession(['crm.site_id' => $this->site->id]);
        $this->get(route('crm.purchase-plans.receive', $this->plan->id))->assertForbidden();
        $this->get(route('crm.goods-receipts.show', $result['document_id']))->assertForbidden();
        $this->actingAs($owner, 'web');
        $owner->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'goods-receipts.view')->sole());
        $this->get(route('crm.goods-receipts.show', $result['document_id']))->assertForbidden();
    }

    public function test_receipt_filters_use_business_local_time_retain_bad_calendar_and_keep_other_site_hidden(): void
    {
        $actor = $this->actor();
        $this->receive($actor);
        $other = GoodsReceipt::factory()->create(['code' => 'NH-SECRET-OTHER']);
        $this->actingAs($actor, 'web')->withSession(['crm.site_id' => $this->site->id]);
        Livewire::test(ReceiptsIndex::class)->assertSee('DK-RECEIVE-UI')->assertDontSee($other->code)->set('discrepancy', '0')->assertDontSee('DK-RECEIVE-UI');
        Livewire::test(ReceiptsIndex::class)->set('fromAt', '2026-12-02T17:00:00')->set('toAt', '2026-12-02T17:00:01')->assertSee('DK-RECEIVE-UI')
            ->set('fromAt', '2026-02-30T17:00')->assertSet('fromAt', '2026-02-30T17:00')->assertViewHas('filterError', fn ($error) => $error !== '');
        Livewire::test(ReceiptsIndex::class)->set('fromAt', '2026-12-02T18:00')->set('toAt', '2026-12-02T17:00')->assertSet('toAt', '2026-12-02T17:00')
            ->assertViewHas('filterError', fn ($error) => $error !== '');
    }

    public function test_unknown_failure_and_missing_result_keep_exact_payload_and_key_for_retry(): void
    {
        $this->actingAs($this->actor(), 'web');
        $component = Livewire::test(ReceiveForm::class, ['plan' => $this->plan->id])->call('fillRemaining')->set('form.lines.0.accepted_qty', '96.125')->call('prepare');
        $input = $component->get('confirmedInput');
        $key = $component->get('requestKey');
        $event = 'eloquent.created: '.StockMovement::class;
        Event::listen($event, fn () => throw new RuntimeException('Injected unavailable receipt response.'));
        try {
            $component->call('receive')->assertSet('pending', true)->assertNotDispatched('crm-command-resolved')->assertSet('confirmedInput', $input)->assertSet('requestKey', $key);
        } finally {
            Event::forget($event);
        }
        $this->assertDatabaseCount('goods_receipts', 0);
        $component->call('lookupResult')->assertSet('pending', true)->assertSet('requestKey', $key)->assertSet('confirmedInput', $input)->assertSee('Chưa tìm thấy kết quả');
        $component->call('receive')->assertHasNoErrors()->assertRedirect();
        $this->assertDatabaseCount('goods_receipts', 1);
        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertSame('96.125', StockBalance::query()->sole()->qty);
    }

    public function test_committed_result_lookup_after_lost_response_needs_current_read_but_no_write_permission(): void
    {
        $actor = $this->actor();
        $this->actingAs($actor, 'web');
        $component = Livewire::test(ReceiveForm::class, ['plan' => $this->plan->id])->call('fillRemaining')->call('prepare');
        $result = app(ReceiveGoods::class)->handle($actor, $this->plan->id, $component->get('requestKey'), $component->get('confirmedInput'));
        $actor->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'goods-receipts.create')->sole());
        $this->site->update(['is_active' => false]);
        $component->call('lookupResult')->assertRedirect(route('crm.goods-receipts.show', $result['document_id']));
        $this->assertDatabaseCount('goods_receipts', 1);
        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertSame('100.000', StockBalance::query()->sole()->qty);
    }

    public function test_pending_result_cannot_be_discarded_by_reload_or_editor_actions(): void
    {
        $this->actingAs($this->actor(), 'web');
        $component = Livewire::test(ReceiveForm::class, ['plan' => $this->plan->id])->call('fillRemaining')->call('prepare')->call('lookupResult')->assertSet('pending', true);
        $component->call('reloadForReview')->assertStatus(409);
        $this->assertDatabaseCount('goods_receipts', 0);
    }

    /** @param list<string> $permissions */
    private function actor(array $permissions = ['goods-receipts.view', 'goods-receipts.create'], ?Site $site = null): User
    {
        $actor = User::factory()->create();
        $role = Role::factory()->create();
        $role->permissions()->sync(Permission::query()->whereIn('code', $permissions)->pluck('id'));
        $actor->roles()->attach($role);
        $actor->sites()->attach($site ?? $this->site);

        return $actor;
    }

    /** @return array<string, mixed> */
    private function receive(User $actor): array
    {
        return app(ReceiveGoods::class)->handle($actor, $this->plan->id, 'receive-for-ui', ['site_id' => $this->site->id, 'expected_shift_id' => $this->shift->id, 'version' => 1,
            'lines' => [['purchase_plan_line_id' => $this->line->id, 'accepted_qty' => '96.125']]]);
    }
}
