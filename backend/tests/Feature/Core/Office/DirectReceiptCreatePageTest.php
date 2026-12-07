<?php

declare(strict_types=1);

namespace Tests\Feature\Core\Office;

use App\Models\AuditLog;
use App\Models\GoodsReceipt;
use App\Models\Lot;
use App\Models\LotSalePriceSuggestion;
use App\Models\Permission;
use App\Models\Product;
use App\Models\PurchasePlan;
use App\Models\RequestResult;
use App\Models\Role;
use App\Models\Shift;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\Supplier;
use App\Models\User;
use App\Modules\Catalog\CatalogKind;
use App\Modules\Catalog\SaveCatalogEntry;
use App\Modules\Catalog\StoreProductImage;
use App\Modules\Inventory\Actions\BeginStockCount;
use App\Modules\Inventory\Actions\PostAdminStockAdjustment;
use App\Modules\Inventory\Actions\PostLotCostVersion;
use App\Modules\Inventory\Actions\PostOpeningBalance;
use App\Modules\Inventory\Actions\SaveOpeningBalance;
use App\Modules\Purchasing\Actions\ReceiveGoods;
use App\Modules\Purchasing\PurchasePlanCommands;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use App\Modules\Shifts\Actions\OpenShift;
use App\Support\Clock\Clock;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Core\Sales\SalesTestCase;
use Tests\Support\AuthenticatesApiDevice;

/** ST011 creates only through the native Office command, in the guarded committed sandbox. */
final class DirectReceiptCreatePageTest extends SalesTestCase
{
    use AuthenticatesApiDevice;

    private const string OPERATION = 'purchasing.admin-receipt.post';

    private const array BASE_GRANTS = ['identity.manage', 'purchase-plans.manage', 'goods-receipts.create', 'goods-receipts.view'];

    private Supplier $supplier;

    private Product $otherProduct;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->withoutVite();
        $this->site->update(['code' => 'ST011-A', 'name' => 'Sạp nhận A']);
        $this->supplier = Supplier::factory()->create(['code' => 'NCC-ST011', 'name' => 'Nhà cung cấp riêng ST011', 'notes' => 'Không công khai ghi chú NCC']);
        $this->product->update(['code' => 'ST011-P1', 'name' => 'Bắp cải']);
        $this->otherProduct = Product::factory()->create(['code' => 'ST011-P2', 'name' => 'Cà rốt']);
    }

    public function test_page_options_show_real_blocked_sites_and_mask_catalog_images_without_adding_a_catalog_gate(): void
    {
        Storage::fake('local');
        $this->ready($this->site);
        $notReady = Site::factory()->create(['code' => 'ST011-B']);
        $counting = Site::factory()->create(['code' => 'ST011-C']);
        $inactive = Site::factory()->create(['code' => 'ST011-D', 'is_active' => false]);
        $this->actor->sites()->attach([$notReady->id, $counting->id]);
        $this->ready($counting);
        $this->counting($counting);
        $image = app(StoreProductImage::class)->handle($this->actor, UploadedFile::fake()->image('st011-product.png', 12, 12), 'st011-photo');
        $this->linkImage($image['attachment_id']);
        $inactiveProduct = Product::factory()->create(['is_active' => false]);
        $inactiveSupplier = Supplier::factory()->create(['is_active' => false]);
        $this->get('/crm/goods-receipts/create')->assertRedirect('/login');
        $this->getJson($this->optionsUrl())->assertUnauthorized();
        $reader = $this->reader([...self::BASE_GRANTS, 'suppliers.view'], [$this->site, $notReady, $counting, $inactive]);
        $this->actingAs($reader, 'web')->get('/crm/goods-receipts/create')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Crm/DirectReceipt', false)
                ->where('user.id', $reader->id)->where('initialSiteId', $this->site->id)->where('initialDate', '2026-12-02')
                ->where('directReceiptCreateUrl', '/crm/goods-receipts/create')
                ->has('sites', 3)->where('sites.0.can_post', true)->where('sites.1.can_post', false)
                ->where('sites.2.can_post', false)->etc());
        $options = $this->receiptOptions();
        $this->assertTrue($options['can_post']);
        $this->assertNull($options['blocked_reason']);
        $this->assertFalse($options['can_manage_cost']);
        $this->assertSame(['SELLABLE', 'HOLD'], $options['conditions']);
        $this->assertSame(['lines' => 200, 'qty_scale' => 3, 'cost_scale' => 4, 'options' => 20000], $options['limits']);
        $this->assertFalse(collect($options['products'])->contains('id', $inactiveProduct->id));
        $this->assertFalse(collect($options['suppliers'])->contains('id', $inactiveSupplier->id));
        $product = collect($options['products'])->where('id', $this->product->id)->sole();
        $this->assertFalse($product['image_available']);
        $this->assertNull($product['image_url']);
        $this->assertStringNotContainsString($image['attachment_id'], json_encode($options, JSON_THROW_ON_ERROR));
        foreach ([$notReady, $counting] as $site) {
            $blocked = $this->receiptOptions($site);
            $this->assertFalse($blocked['can_post']);
            $this->assertNotEmpty($blocked['blocked_reason']);
        }
        $this->getJson($this->optionsUrl($inactive))->assertForbidden();
        $role = $reader->roles()->sole();
        $role->permissions()->attach(Permission::query()->where('code', 'catalog.view')->value('id'));
        $product = collect($this->receiptOptions()['products'])->where('id', $this->product->id)->sole();
        $this->assertTrue($product['image_available']);
        $this->assertSame('/api/office/v1/attachments/'.$image['attachment_id'], $product['image_url']);
        $this->get($product['image_url'])->assertOk();
        $blockedOnly = $this->reader([...self::BASE_GRANTS, 'suppliers.view'], [$notReady]);
        $this->actingAs($blockedOnly, 'web')->get('/crm/goods-receipts/create')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('directReceiptCreateUrl', '/crm/goods-receipts/create')
                ->where('initialSiteId', $notReady->id)->where('sites.0.can_post', false)->etc());
        $this->assertDatabaseCount('goods_receipts', 0);
    }

    public function test_native_cookie_create_posts_exact_quantity_price_and_condition_facts_without_open_shift_or_cash_setup(): void
    {
        $this->ready($this->site);
        $this->actingAs($this->actor, 'web');
        $body = $this->directBody('ST011-DirectRef');
        $body['received_date'] = '2026-12-01';
        $body['code'] = 'st011-receipt';
        $result = $this->createReceipt($body, 'st011-native');
        $this->assertCount(18, $result);
        $this->assertSame('ST011-RECEIPT', $result['code']);
        $this->assertSame('POSTED', $result['status']);
        $this->assertSame(1, $result['version']);
        $this->assertSame('OFFICE', $result['receipt_channel']);
        $this->assertSame('3.126', $result['total_qty']);
        $this->assertNull($result['shift_id']);
        $this->assertNull($result['business_period_id']);
        $this->assertCount(2, $result['lot_ids']);
        $receipt = GoodsReceipt::query()->findOrFail($result['document_id']);
        $plan = PurchasePlan::query()->findOrFail($result['plan_id']);
        $this->assertSame('RECEIVED', $plan->status);
        $this->assertSame(1, $plan->version);
        $this->assertSame('2026-12-01', $plan->expected_date->format('Y-m-d'));
        $this->assertSame(app(Clock::class)->now()->format('Y-m-d\TH:i:s.u\Z'), $receipt->posted_at->utc()->format('Y-m-d\TH:i:s.u\Z'));
        $this->assertSame($receipt->posted_at->utc()->format('Y-m-d\TH:i:s.u\Z'), $result['posted_at']);
        $this->assertSame(['1.125', '2.001'], $receipt->lines()->orderBy('line_no')->get()->pluck('accepted_qty')->all());
        $first = Lot::query()->with('currentCostVersion')->findOrFail($result['lot_ids'][0]);
        $second = Lot::query()->with('currentCostVersion')->findOrFail($result['lot_ids'][1]);
        $this->assertSame('KNOWN', $first->cost_status);
        $this->assertSame('0.0000', $first->currentCostVersion->unit_cost);
        $this->assertSame('PENDING', $second->cost_status);
        $this->assertNull($second->currentCostVersion);
        $this->assertSame('0.0000', LotSalePriceSuggestion::query()->where('lot_id', $first->id)->sole()->suggested_price);
        $this->assertSame('14000.0001', LotSalePriceSuggestion::query()->where('lot_id', $second->id)->sole()->suggested_price);
        $this->assertTrue($first->fifo_at->equalTo($receipt->received_at));
        $this->assertTrue($second->origin_received_at->equalTo($receipt->received_at));
        $this->assertDatabaseHas('stock_balances', ['lot_id' => $first->id, 'condition' => 'SELLABLE', 'qty' => '1.125']);
        $this->assertDatabaseHas('stock_balances', ['lot_id' => $second->id, 'condition' => 'HOLD', 'qty' => '2.001']);
        $this->assertSame(2, DB::table('stock_movements')->where('event_id', $result['stock_event_id'])->count());
        $this->assertSame(1, DB::table('stock_events')->where('source_document_type', 'GOODS_RECEIPT')->where('source_document_id', $receipt->id)->count());
        foreach (['shifts', 'business_periods', 'cash_sessions', 'cash_events', 'receivable_entries'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    public function test_native_validation_and_cost_permissions_do_not_turn_optional_null_or_zero_into_partial_stock(): void
    {
        $this->ready($this->site);
        $minimal = $this->reader(self::BASE_GRANTS);
        $this->actingAs($minimal, 'web')->get('/crm/goods-receipts/create')->assertForbidden();
        $body = $this->directBody('ST011-NoSupplierRead');
        unset($body['lines'][0]['unit_cost']);
        $result = $this->createReceipt($body, 'st011-base-write');
        $this->assertSame('PENDING', Lot::query()->findOrFail($result['lot_ids'][0])->cost_status);
        $this->assertSame('0.0000', LotSalePriceSuggestion::query()->where('lot_id', $result['lot_ids'][0])->sole()->suggested_price);
        $before = $this->businessState();
        $priced = [...$body, 'delivery_ref' => 'ST011-DeniedZero'];
        $priced['lines'][0]['unit_cost'] = '0';
        $this->postJson('/api/office/v1/goods-receipts/direct', $priced, ['Idempotency-Key' => 'st011-denied-zero'])->assertForbidden();
        $this->assertSame($before, $this->businessState());
        $this->actingAs($this->actor, 'web');
        $base = $this->directBody('ST011-Invalid');
        $invalid = [[...$base, 'version' => 1], [...$base, 'status' => 'POSTED'], [...$base, 'received_date' => '2026-02-30'],
            [...$base, 'lines' => [$base['lines'][0], $base['lines'][0]]]];
        foreach (['0', '1.0001', 1.125] as $qty) {
            $invalid[] = [...$base, 'lines' => [['product_id' => $this->product->id, 'accepted_qty' => $qty]]];
        }
        foreach (['1.00001', '-1', 0] as $cost) {
            $invalid[] = [...$base, 'lines' => [['product_id' => $this->product->id, 'accepted_qty' => '1', 'unit_cost' => $cost]]];
        }
        foreach ($invalid as $index => $input) {
            $this->postJson('/api/office/v1/goods-receipts/direct', $input, ['Idempotency-Key' => 'st011-invalid-'.$index])->assertUnprocessable();
            $this->assertDatabaseMissing('request_results', ['request_key' => 'st011-invalid-'.$index]);
        }
        $this->supplier->update(['is_active' => false]);
        $this->postJson('/api/office/v1/goods-receipts/direct', $base, ['Idempotency-Key' => 'st011-inactive-supplier'])->assertUnprocessable();
        $this->supplier->update(['is_active' => true]);
        $this->product->update(['is_active' => false]);
        $this->postJson('/api/office/v1/goods-receipts/direct', $base, ['Idempotency-Key' => 'st011-inactive-product'])->assertUnprocessable();
        $this->assertSame($before, $this->businessState());
    }

    public function test_native_admin_scope_site_guards_and_idempotency_never_duplicate_an_actual_receipt(): void
    {
        $this->ready($this->site);
        $this->actingAs($this->actor, 'web');
        $body = $this->directBody('ST011-Once');
        $this->postJson('/api/office/v1/goods-receipts/direct', $body)->assertUnprocessable();
        $first = $this->createReceipt($body, 'st011-once');
        $after = $this->businessState();
        $this->assertEquals($first, $this->postJson('/api/office/v1/goods-receipts/direct', [...$body, 'request_key' => 'st011-once'])->assertOk()->json());
        $this->postJson('/api/office/v1/goods-receipts/direct', [...$body, 'notes' => 'Nội dung khác'], ['Idempotency-Key' => 'st011-once'])
            ->assertConflict()->assertJsonPath('code', 'REQUEST_KEY_CONFLICT');
        $this->postJson('/api/office/v1/goods-receipts/direct', $body, ['Idempotency-Key' => 'st011-delivery-duplicate'])
            ->assertConflict()->assertJsonPath('code', 'GOODS_RECEIPT_DELIVERY_REF_CONFLICT');
        $this->assertSame($after, $this->businessState());
        foreach (self::BASE_GRANTS as $missing) {
            $reader = $this->reader(array_values(array_diff(self::BASE_GRANTS, [$missing])));
            $input = [...$body, 'delivery_ref' => 'ST011-Denied-'.$missing];
            unset($input['lines'][0]['unit_cost']);
            $this->actingAs($reader, 'web')->postJson('/api/office/v1/goods-receipts/direct', $input,
                ['Idempotency-Key' => 'st011-denied-'.str_replace('.', '-', $missing)])->assertForbidden();
            $this->assertSame($after, $this->businessState());
        }
        $staff = $this->reader([...self::BASE_GRANTS, 'suppliers.view']);
        $staff->roles()->attach(Role::query()->where('code', 'staff')->sole());
        $this->actingAs($staff, 'web')->get('/crm/goods-receipts/create')->assertForbidden();
        $this->postJson('/api/office/v1/goods-receipts/direct', [...$body, 'delivery_ref' => 'ST011-Staff'], ['Idempotency-Key' => 'st011-staff'])->assertForbidden();
        $this->actingAs($this->actor, 'web');
        $notReady = Site::factory()->create();
        $this->actor->sites()->attach($notReady);
        $this->postJson('/api/office/v1/goods-receipts/direct', [...$body, 'site_id' => $notReady->id], ['Idempotency-Key' => 'st011-not-ready'])
            ->assertConflict()->assertJsonPath('code', 'STOCK_SITE_NOT_READY');
        $this->site->update(['is_active' => false]);
        $this->postJson('/api/office/v1/goods-receipts/direct', [...$body, 'delivery_ref' => 'ST011-Inactive'], ['Idempotency-Key' => 'st011-inactive'])
            ->assertConflict()->assertJsonPath('code', 'STOCK_SITE_NOT_READY');
        $this->site->update(['is_active' => true]);
        $this->counting($this->site);
        $beforeCountingPost = $this->businessState();
        $this->postJson('/api/office/v1/goods-receipts/direct', [...$body, 'delivery_ref' => 'ST011-Counting'], ['Idempotency-Key' => 'st011-counting'])
            ->assertConflict()->assertJsonPath('code', 'SITE_COUNTING_IN_PROGRESS');
        $this->assertSame($beforeCountingPost, $this->businessState());
        $this->assertDatabaseCount('goods_receipts', 1);
    }

    public function test_exact_delivery_lookup_covers_field_and_office_receipts_without_supplier_price_or_other_site_leaks(): void
    {
        $this->ready($this->site);
        $this->actingAs($this->actor, 'web');
        $office = $this->createReceipt($this->directBody('ST011-Office_%'), 'st011-lookup-office');
        $shift = $this->openShift($this->site);
        $saved = app(PurchasePlanCommands::class)->save($this->actor, 'st011-field-plan', [
            'site_id' => $this->site->id, 'supplier_id' => $this->supplier->id, 'code' => 'ST011-FIELD-PLAN',
            'expected_date' => '2026-12-03', 'lines' => [['product_id' => $this->product->id, 'planned_qty' => '2']]]);
        app(PurchasePlanCommands::class)->send($this->actor, $saved['document_id'], 'st011-field-send', ['site_id' => $this->site->id, 'version' => 1]);
        $plan = PurchasePlan::query()->findOrFail($saved['document_id']);
        $field = app(ReceiveGoods::class)->handle($this->actor, $plan->id, 'st011-field-receive', [
            'site_id' => $this->site->id, 'expected_shift_id' => $shift, 'version' => 2, 'delivery_ref' => 'ST011-FieldRef',
            'lines' => [['purchase_plan_line_id' => $plan->lines()->sole()->id, 'accepted_qty' => '2']]]);
        $reader = $this->reader(['goods-receipts.view']);
        $this->actingAs($reader, 'web');
        $this->get('/crm/goods-receipts/'.$office['document_id'])->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Crm/PlanDetail', false)->where('directReceiptCreateUrl', null)->etc());
        $before = $this->businessState();
        foreach ([['ST011-Office_%', $office['document_id']], ['ST011-FieldRef', $field['document_id']]] as [$reference, $id]) {
            $receipt = GoodsReceipt::query()->findOrFail($id);
            $response = $this->getJson($this->deliveryUrl($reference))->assertOk();
            $this->assertSame(['duplicate' => true, 'receipt' => ['id' => $id, 'code' => $receipt->code, 'url' => '/crm/goods-receipts/'.$id]], $response->json());
            foreach ([$this->supplier->name, 'unit_cost', 'lot_ids', '14000.0001'] as $private) {
                $this->assertStringNotContainsString($private, $response->getContent());
            }
        }
        foreach (['st011-office_%', 'ST011-Office_', 'ST011-Office-XX', '%', 'not-present'] as $missing) {
            $this->getJson($this->deliveryUrl($missing))->assertOk()->assertExactJson(['duplicate' => false]);
        }
        $this->assertSame($before, $this->businessState());
        $otherSite = Site::factory()->create();
        $this->getJson($this->deliveryUrl('ST011-Office_%', $otherSite))->assertForbidden();
        $this->getJson('/crm/goods-receipts/create/delivery?site_id='.$this->site->id)->assertUnprocessable();
        $this->getJson($this->deliveryUrl('ST011-Office_%').'&supplier_id='.$this->supplier->id)->assertUnprocessable();
        $claim = RequestResult::query()->where('operation', self::OPERATION)->where('request_key', 'st011-lookup-office')->sole();
        $native = $claim->result_payload;
        $claim->update(['result_payload' => [...$native, 'total_qty' => '1.000']]);
        $this->getJson($this->deliveryUrl('ST011-Office_%'))->assertConflict()->assertJsonPath('code', 'DIRECT_RECEIPT_SOURCE_INCONSISTENT');
    }

    public function test_typed_recovery_returns_original_ack_after_price_stock_and_admin_rights_change_but_pat_stays_unsupported(): void
    {
        $this->ready($this->site);
        $this->actingAs($this->actor, 'web');
        $body = $this->directBody('ST011-Recover');
        $original = $this->createReceipt($body, 'st011-recover');
        $lot = Lot::query()->findOrFail($original['lot_ids'][0]);
        app(PostLotCostVersion::class)->handle($this->actor, $lot->id, 'st011-later-cost', [
            'site_id' => $this->site->id, 'version' => $lot->version, 'unit_cost' => '123.4567', 'reason' => 'Bổ sung giá vốn có đối chiếu.']);
        $balance = StockBalance::query()->where('lot_id', $lot->id)->where('condition', 'SELLABLE')->sole();
        app(PostAdminStockAdjustment::class)->handle($this->actor, 'st011-later-stock', [
            'site_id' => $this->site->id, 'reason_text' => 'Kiểm tra lại lượng tồn.', 'notes' => 'Chứng từ điều chỉnh độc lập sau nhận.',
            'lines' => [['lot_id' => $lot->id, 'condition' => 'SELLABLE', 'qty_delta' => '-0.125',
                'expected_qty_before' => '1.125', 'expected_balance_version' => $balance->version]]]);
        $this->actor->roles()->sole()->permissions()->sync(Permission::query()->where('code', 'goods-receipts.view')->pluck('id'));
        $before = $this->businessState();
        $response = $this->getJson($this->resultUrl('st011-recover'))->assertOk();
        $this->assertEquals($original, $response->json());
        $this->assertCount(18, $response->json());
        $this->assertSame('3.126', $response->json('total_qty'));
        $this->assertSame('1.000', $balance->fresh()->qty);
        $this->assertStringNotContainsString('123.4567', $response->getContent());
        $this->assertEquals($original, $this->postJson('/api/office/v1/goods-receipts/direct', $body, ['Idempotency-Key' => 'st011-recover'])->assertOk()->json());
        $this->assertSame($before, $this->businessState());
        $this->get('/crm/goods-receipts/create')->assertForbidden();
        $this->authenticateApiDevice($this->actor);
        $this->getJson('/api/v1/request-results?'.http_build_query(['operation' => self::OPERATION,
            'request_key' => 'st011-recover', 'site_id' => $this->site->id]))->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_ERROR');
    }

    public function test_malformed_or_rebound_receipt_claim_audit_and_stock_evidence_never_return_a_completed_ack(): void
    {
        $this->ready($this->site);
        $this->actingAs($this->actor, 'web');
        $first = $this->createReceipt($this->directBody('ST011-ProofA'), 'st011-proof-a');
        $second = $this->createReceipt($this->directBody('ST011-ProofB'), 'st011-proof-b');
        $claim = RequestResult::query()->where('operation', self::OPERATION)->where('request_key', 'st011-proof-a')->sole();
        $native = $claim->result_payload;
        foreach (['scalar-json', [], [...$native, 'version' => 1.5], [...$native, 'version' => '1'],
            [...$native, 'lot_ids' => [$native['lot_ids'][0], $native['lot_ids'][0]]], [...$native, 'private_data' => 'must-not-escape']] as $invalid) {
            $claim->update(['result_payload' => $invalid]);
            $response = $this->getJson($this->resultUrl('st011-proof-a'))->assertNotFound()->assertJsonPath('code', 'REQUEST_RESULT_NOT_FOUND');
            $this->assertStringNotContainsString('must-not-escape', $response->getContent());
        }
        $otherClaim = RequestResult::query()->where('operation', self::OPERATION)->where('request_key', 'st011-proof-b')->sole();
        $claim->update(['result_reference' => $second['document_id'], 'result_payload' => $otherClaim->result_payload]);
        $this->getJson($this->resultUrl('st011-proof-a'))->assertNotFound();
        $claim->update(['result_reference' => $first['document_id'], 'result_payload' => $native]);
        $audit = AuditLog::query()->where('operation', self::OPERATION)->where('request_key', 'st011-proof-a')->where('action', self::OPERATION)->sole();
        $after = $audit->after_data;
        $audit->update(['after_data' => [...$after, 'total_qty' => 3.126]]);
        $this->getJson($this->resultUrl('st011-proof-a'))->assertNotFound();
        $audit->update(['after_data' => $after]);
        $event = DB::table('stock_events')->where('id', $native['stock_event_id'])->first();
        DB::table('stock_events')->where('id', $event->id)->update(['idempotency_key' => hash('sha256', 'different-key')]);
        $this->getJson($this->resultUrl('st011-proof-a'))->assertNotFound();
        DB::table('stock_events')->where('id', $event->id)->update(['idempotency_key' => $event->idempotency_key]);
        $this->assertEquals($first, $this->getJson($this->resultUrl('st011-proof-a'))->assertOk()->json());
        $postedAt = $claim->posted_at;
        $claim->update(['posted_at' => null]);
        $this->getJson($this->resultUrl('st011-proof-a'))->assertNotFound();
        $claim->update(['posted_at' => $postedAt, 'result_payload' => null]);
        $this->getJson($this->resultUrl('st011-proof-a'))->assertNotFound();
    }

    public function test_options_duplicate_and_pending_or_completed_recovery_recheck_current_primary_grants_after_reads(): void
    {
        $this->ready($this->site);
        $this->actingAs($this->actor, 'web');
        $original = $this->createReceipt($this->directBody('ST011-Live'), 'st011-live');
        RequestResult::query()->create(['operation' => self::OPERATION, 'request_key' => 'st011-live-pending',
            'actor_user_id' => $this->actor->id, 'site_id' => $this->site->id, 'payload_hash' => str_repeat('b', 64)]);
        $this->getJson($this->resultUrl('st011-live-pending'))->assertStatus(202)->assertHeader('Retry-After', '1');
        $this->getJson($this->resultUrl('st011-not-recorded'))->assertNotFound();
        $reader = $this->reader(['goods-receipts.view']);
        $this->actingAs($reader, 'web')->getJson($this->resultUrl('st011-live'))->assertNotFound();
        $this->getJson($this->resultUrl('st011-live-pending'))->assertNotFound();
        $this->actingAs($this->actor, 'web');
        $foreign = Site::factory()->create();
        $this->actor->sites()->attach($foreign);
        $this->getJson($this->resultUrl('st011-live', $foreign))->assertNotFound();
        $this->getJson($this->resultUrl('st011-live').'&actor_user_id='.$reader->id)->assertUnprocessable();
        $chooser = $this->reader([...self::BASE_GRANTS, 'suppliers.view', 'catalog.view']);
        $role = $chooser->roles()->sole();
        $this->actingAs($chooser, 'web');
        $revokedImage = false;
        DB::listen(function (QueryExecuted $event) use ($role, &$revokedImage): void {
            if (! $revokedImage && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `products`')) {
                $revokedImage = true;
                $role->permissions()->detach(Permission::query()->where('code', 'catalog.view')->value('id'));
            }
        });
        $this->getJson($this->optionsUrl())->assertForbidden();
        $this->assertTrue($revokedImage);
        $readRole = $reader->roles()->sole();
        $this->actingAs($reader, 'web');
        $revokedDuplicate = false;
        DB::listen(function (QueryExecuted $event) use ($readRole, &$revokedDuplicate): void {
            if (! $revokedDuplicate && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `goods_receipts`')) {
                $revokedDuplicate = true;
                $readRole->permissions()->detach();
            }
        });
        $this->getJson($this->deliveryUrl('ST011-Live'))->assertForbidden();
        $this->assertTrue($revokedDuplicate);
        $this->actingAs($this->actor, 'web');
        $actorRole = $this->actor->roles()->sole();
        $revokedPending = false;
        DB::listen(function (QueryExecuted $event) use ($actorRole, &$revokedPending): void {
            if (! $revokedPending && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `request_results`')) {
                $revokedPending = true;
                $actorRole->permissions()->detach(Permission::query()->where('code', 'goods-receipts.view')->value('id'));
            }
        });
        $this->getJson($this->resultUrl('st011-live-pending'))->assertForbidden();
        $this->assertTrue($revokedPending);
        $actorRole->permissions()->attach(Permission::query()->where('code', 'goods-receipts.view')->value('id'));
        $disabled = false;
        DB::listen(function (QueryExecuted $event) use (&$disabled): void {
            if (! $disabled && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `audit_logs`')) {
                $disabled = true;
                DB::table('users')->where('id', $this->actor->id)->update(['is_active' => false]);
            }
        });
        $this->getJson($this->resultUrl('st011-live'))->assertForbidden();
        $this->assertTrue($disabled);
        $this->assertDatabaseHas('goods_receipts', ['id' => $original['document_id'], 'status' => 'POSTED']);
    }

    private function ready(Site $site): void
    {
        $saved = app(SaveOpeningBalance::class)->handle($this->actor, 'st011-ready-save-'.$site->id, [
            'site_id' => $site->id, 'code' => 'OPEN-'.$site->code, 'opening_at' => '2026-12-01T16:00:00Z',
            'count_confirmed' => true, 'counted_total_qty' => '0', 'lines' => []]);
        app(PostOpeningBalance::class)->handle($this->actor, 'st011-ready-post-'.$site->id, ['opening_balance_id' => $saved['document_id'], 'version' => 1]);
    }

    private function openShift(Site $site): string
    {
        $created = app(CreateBusinessPeriod::class)->handle($this->actor, 'st011-period', ['start_date' => '2026-12-02', 'end_date' => '2026-12-03']);
        app(ActivateBusinessPeriod::class)->handle($this->actor, 'st011-period-active', ['business_period_id' => $created['document_id'], 'version' => 1]);

        return app(OpenShift::class)->handle($this->actor, 'st011-open-shift-'.$site->id,
            ['site_id' => $site->id, 'business_period_id' => $created['document_id']])['document_id'];
    }

    private function counting(Site $site): void
    {
        $shift = $this->openShift($site);
        app(BeginStockCount::class)->handle($this->actor, 'st011-count-'.$site->id, ['site_id' => $site->id,
            'expected_shift_id' => $shift, 'version' => Shift::query()->findOrFail($shift)->version]);
    }

    /** @param list<string> $permissions @param list<Site>|null $sites */
    private function reader(array $permissions, ?array $sites = null): User
    {
        $role = Role::factory()->create();
        $role->permissions()->sync(Permission::query()->whereIn('code', $permissions)->pluck('id'));
        $reader = User::factory()->create();
        $reader->roles()->attach($role);
        $reader->sites()->attach(array_map(fn (Site $site) => $site->id, $sites ?? [$this->site]));

        return $reader;
    }

    /** @return array<string,mixed> */
    private function directBody(string $reference): array
    {
        return ['site_id' => $this->site->id, 'supplier_id' => $this->supplier->id, 'delivery_ref' => $reference,
            'notes' => 'Nhập hàng có đối chiếu tại văn phòng.', 'lines' => [
                ['product_id' => $this->product->id, 'accepted_qty' => '1.125', 'condition' => 'SELLABLE', 'unit_cost' => '0', 'suggested_sale_price' => '0'],
                ['product_id' => $this->otherProduct->id, 'accepted_qty' => '2.001', 'condition' => 'HOLD', 'suggested_sale_price' => '14000.0001'],
            ]];
    }

    /** @param array<string,mixed> $body @return array<string,mixed> */
    private function createReceipt(array $body, string $key): array
    {
        return $this->postJson('/api/office/v1/goods-receipts/direct', $body, ['Idempotency-Key' => $key])->assertOk()
            ->assertJsonPath('operation', self::OPERATION)->assertJsonPath('request_key', $key)->assertJsonPath('site_id', $body['site_id'])->json();
    }

    private function optionsUrl(?Site $site = null): string
    {
        return '/crm/goods-receipts/create/options?site_id='.($site ?? $this->site)->id;
    }

    /** @return array<string,mixed> */
    private function receiptOptions(?Site $site = null): array
    {
        return $this->getJson($this->optionsUrl($site))->assertOk()->json();
    }

    private function deliveryUrl(string $reference, ?Site $site = null): string
    {
        return '/crm/goods-receipts/create/delivery?'.http_build_query(['site_id' => ($site ?? $this->site)->id, 'delivery_ref' => $reference]);
    }

    private function resultUrl(string $key, ?Site $site = null): string
    {
        return '/api/office/v1/request-results?'.http_build_query(['operation' => self::OPERATION, 'request_key' => $key, 'site_id' => ($site ?? $this->site)->id]);
    }

    private function linkImage(string $imageId): void
    {
        $product = $this->product->fresh();
        app(SaveCatalogEntry::class)->handle($this->actor, CatalogKind::Products, ['code' => $product->code, 'name' => $product->name,
            'category' => $product->category, 'unit' => $product->unit, 'is_active' => $product->is_active,
            'version' => $product->version, 'image_attachment_id' => $imageId], 'st011-link-image', $product->id);
    }

    /** @return array<string,string> */
    private function businessState(): array
    {
        $result = [];
        foreach (['purchase_plans', 'purchase_plan_lines', 'goods_receipts', 'goods_receipt_lines', 'lots', 'lot_cost_versions',
            'lot_sale_price_suggestions', 'lot_valuation_requests', 'stock_events', 'stock_movements', 'stock_balances',
            'cash_events', 'receivable_entries', 'request_results', 'audit_logs', 'notification_events'] as $table) {
            $rows = DB::table($table)->get()->map(fn ($row) => json_encode((array) $row, JSON_THROW_ON_ERROR))->sort()->values()->all();
            $result[$table] = hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR));
        }

        return $result;
    }
}
