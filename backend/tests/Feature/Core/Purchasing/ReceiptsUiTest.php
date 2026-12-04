<?php

namespace Tests\Feature\Core\Purchasing;

use App\Livewire\Purchasing\ReceiptShow;
use App\Livewire\Purchasing\ReceiptsIndex;
use App\Livewire\Purchasing\ReceiveForm;
use App\Models\GoodsReceipt;
use App\Models\Permission;
use App\Models\Product;
use App\Models\PurchasePlan;
use App\Models\PurchasePlanLine;
use App\Models\Role;
use App\Models\Shift;
use App\Models\Site;
use App\Models\Supplier;
use App\Models\User;
use App\Modules\Purchasing\Actions\ReceiveGoods;
use App\Support\Clock\Clock;
use App\Support\Database\TestDatabaseGuard;
use Database\Seeders\PermissionSeeder;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\TestCase;
use Livewire\Livewire;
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

    public function test_goods_receipt_entry_is_flutter_only_and_office_can_read_the_received_document(): void
    {
        $actor = $this->actor();
        $this->actingAs($actor, 'web');
        $this->get(route('crm.purchase-plans.receive', $this->plan->id))->assertForbidden();
        Livewire::test(ReceiveForm::class, ['plan' => $this->plan->id])->assertForbidden();
        $this->get(route('crm.purchase-plans.show', $this->plan->id))->assertOk()->assertDontSee('dusk="purchase-plan-receive"', false);
        $this->assertDatabaseCount('goods_receipts', 0);
        $result = $this->receive($actor);
        Livewire::test(ReceiptShow::class, ['receipt' => $result['document_id']])->assertSee('96.125')->assertSee('Cà chua cân tại điểm')
            ->assertDontSee('Nhà cung cấp riêng tư')->assertDontSee('Giá vốn/kg');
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
