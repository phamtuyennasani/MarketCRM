<?php

declare(strict_types=1);

namespace Tests\Feature\Core\Inventory;

use App\Models\AdminStockAdjustment;
use App\Models\Lot;
use App\Models\LotSalePriceSuggestion;
use App\Models\Product;
use App\Models\PurchasePlan;
use App\Models\Reason;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\Supplier;
use App\Models\User;
use App\Modules\Inventory\Actions\PostAdminStockAdjustment;
use App\Modules\Inventory\Actions\PostLotSalePriceSuggestion;
use App\Modules\Inventory\Actions\PostOpeningBalance;
use App\Modules\Inventory\Actions\SaveOpeningBalance;
use App\Modules\Inventory\Queries\AdminStockAdjustmentQuery;
use App\Modules\Inventory\Queries\InventoryQuery;
use App\Modules\Inventory\Queries\LotSalePriceQuery;
use App\Modules\Purchasing\Actions\PostAdminDirectReceipt;
use App\Modules\Purchasing\Actions\ReceiveGoods;
use App\Modules\Purchasing\PurchasePlanCommands;
use App\Modules\Reporting\Queries\ReportQuery;
use App\Support\Errors\DomainError;
use App\Support\Http\PageParameters;
use Database\Seeders\PermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Core\Sales\SalesTestCase;
use Tests\Support\AuthenticatesApiDevice;

final class AdminInventoryOperationsTest extends SalesTestCase
{
    use AuthenticatesApiDevice;

    public function test_admin_direct_receipt_posts_without_open_shift_creates_lots_with_prices_and_blocks_staff_or_duplicate_delivery(): void
    {
        $this->seed(PermissionSeeder::class);
        $this->stock(['10']);
        // Close or mark no open shift on a brand-new ready site
        $site = Site::factory()->create(['code' => 'ADM-S1']);
        $this->actor->sites()->attach($site);
        $opening = app(SaveOpeningBalance::class)->handle($this->actor, 'adm-s1-open', [
            'site_id' => $site->id, 'code' => 'OP-ADMS1', 'opening_at' => '2026-12-01T16:00:00Z',
            'count_confirmed' => true, 'counted_total_qty' => '0', 'lines' => [],
        ]);
        app(PostOpeningBalance::class)->handle($this->actor, 'adm-s1-post', ['opening_balance_id' => $opening['document_id'], 'version' => 1]);
        $this->assertSame(0, Shift::query()->where('site_id', $site->id)->count());

        $supplier = Supplier::factory()->create();
        $productB = Product::factory()->create(['code' => 'SP-B', 'name' => 'Su su']);
        $action = app(PostAdminDirectReceipt::class);

        $payload = [
            'supplier_id' => $supplier->id,
            'site_id' => $site->id,
            'delivery_ref' => 'DELIV-20261204-001',
            'notes' => 'Admin nhập hàng trực tiếp sáng sớm',
            'lines' => [
                ['product_id' => $this->product->id, 'accepted_qty' => '100', 'unit_cost' => '12000', 'suggested_sale_price' => '15000'],
                ['product_id' => $productB->id, 'accepted_qty' => '50.5', 'unit_cost' => null, 'suggested_sale_price' => '18000'],
            ],
        ];
        $first = $action->handle($this->actor, 'admin-direct-001', $payload);
        // Replay returns exact same document without duplicating stock
        $replay = $action->handle($this->actor, 'admin-direct-001', $payload);
        $this->assertSame($first['document_id'], $replay['document_id']);
        $this->assertSame('OFFICE', $first['receipt_channel']);
        $this->assertNull($first['shift_id']);
        $this->assertCount(2, $first['lot_ids']);

        // Second direct receipt of same product at same site aggregates to 200 kg in grouped stock view
        $second = $action->handle($this->actor, 'admin-direct-002', [
            'supplier_id' => $supplier->id,
            'site_id' => $site->id,
            'delivery_ref' => 'DELIV-20261204-002',
            'lines' => [
                ['product_id' => $this->product->id, 'accepted_qty' => '100', 'unit_cost' => '13000', 'suggested_sale_price' => '16000'],
            ],
        ]);
        $grouped = app(InventoryQuery::class)->productBalancesForSites($this->actor, [$site->id], ['product_id' => $this->product->id], PageParameters::fromArray(['page' => 1, 'per_page' => 20]));
        $this->assertSame('200.000', $grouped['data'][0]['qty']);
        $this->assertSame('200.000', $grouped['data'][0]['sellable_qty']);

        // Duplicate delivery_ref with new request key is rejected with 409
        try {
            $action->handle($this->actor, 'admin-direct-dup', $payload);
            $this->fail('Duplicate delivery_ref must be rejected.');
        } catch (DomainError $error) {
            $this->assertSame('GOODS_RECEIPT_DELIVERY_REF_CONFLICT', $error->errorCode);
            $this->assertSame(409, $error->httpStatus);
        }

        // Single-site staff/leader cannot invoke Admin direct receipt
        $leader = User::factory()->create();
        $leader->roles()->attach(Role::query()->where('code', 'leader')->sole());
        $leader->sites()->attach($site);
        try {
            $action->handle($leader, 'leader-direct-denied', [...$payload, 'delivery_ref' => 'DELIV-LEADER']);
            $this->fail('Leader must be denied Admin direct receipt.');
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }

        // Verify distinct lot pricing: lot 1 has cost 12000 & suggested 15000, lot 2 has cost PENDING & suggested 18000
        $lot1 = Lot::query()->findOrFail($first['lot_ids'][0]);
        $lot2 = Lot::query()->findOrFail($first['lot_ids'][1]);
        $lot3 = Lot::query()->findOrFail($second['lot_ids'][0]);
        $this->assertSame('KNOWN', $lot1->cost_status);
        $this->assertSame('PENDING', $lot2->cost_status);
        $this->assertSame('15000.0000', LotSalePriceSuggestion::query()->where('lot_id', $lot1->id)->sole()->suggested_price);
        $this->assertSame('16000.0000', LotSalePriceSuggestion::query()->where('lot_id', $lot3->id)->sole()->suggested_price);
    }

    public function test_admin_plan_confirmation_prevents_flutter_double_receipt_on_same_plan(): void
    {
        $this->stock(['10']);
        $supplier = Supplier::factory()->create();
        $plans = app(PurchasePlanCommands::class);
        $saved = $plans->save($this->actor, 'plan-anti-dup-save', [
            'code' => 'PN-ANTIDUP', 'supplier_id' => $supplier->id, 'site_id' => $this->site->id,
            'expected_date' => '2026-12-03',
            'lines' => [['product_id' => $this->product->id, 'planned_qty' => '30', 'expected_date' => '2026-12-03', 'proposed_sale_price' => '20000']],
        ]);
        $sent = $plans->send($this->actor, $saved['document_id'], 'plan-anti-dup-send', ['site_id' => $this->site->id, 'version' => $saved['version']]);
        $plan = PurchasePlan::query()->with('lines')->findOrFail($saved['document_id']);
        $planLineId = $plan->lines->sole()->id;

        // Admin receives plan directly on CRM
        $received = app(PostAdminDirectReceipt::class)->receivePlan($this->actor, $plan->id, 'admin-plan-recv', [
            'site_id' => $this->site->id, 'version' => $sent['version'], 'delivery_ref' => 'PLAN-DELIV-01',
            'lines' => [['purchase_plan_line_id' => $planLineId, 'accepted_qty' => '30', 'suggested_sale_price' => '21000']],
        ]);
        $this->assertSame('RECEIVED', $received['plan_status']);

        // Flutter attempts to receive the same plan with stale version -> rejected
        try {
            app(ReceiveGoods::class)->handle($this->actor, $plan->id, 'flutter-plan-dup', [
                'site_id' => $this->site->id, 'expected_shift_id' => $this->shift, 'version' => $sent['version'],
                'delivery_ref' => 'PLAN-DELIV-01',
                'lines' => [['purchase_plan_line_id' => $planLineId, 'accepted_qty' => '30']],
            ]);
            $this->fail('Flutter must not double-receive a plan already received by Admin.');
        } catch (DomainError $error) {
            $this->assertSame('PURCHASE_PLAN_VERSION_CONFLICT', $error->errorCode);
        }
    }

    public function test_lot_suggested_sale_price_updates_with_version_history_without_changing_posted_sales(): void
    {
        $this->stock(['50']);
        $sold = $this->postSale($this->confirmed($this->input('10', '15000')), 'sale-before-price-change');
        $saleBefore = Sale::query()->findOrFail($sold['document_id'])->total_amount;

        $action = app(PostLotSalePriceSuggestion::class);
        $v1 = $action->handle($this->actor, $this->lots[0]->id, 'lot-price-v1', [
            'site_id' => $this->site->id, 'suggested_price' => '18000', 'reason' => 'Cập nhật giá bán dự kiến buổi sáng', 'expected_version' => 0,
        ]);
        $this->assertSame(1, $v1['version']);
        $v2 = $action->handle($this->actor, $this->lots[0]->id, 'lot-price-v2', [
            'site_id' => $this->site->id, 'suggested_price' => '17500', 'reason' => 'Giảm giá bán nhanh cuối phiên', 'expected_version' => 1,
        ]);
        $this->assertSame(2, $v2['version']);

        // Stale version conflict
        try {
            $action->handle($this->actor, $this->lots[0]->id, 'lot-price-stale', [
                'site_id' => $this->site->id, 'suggested_price' => '19000', 'reason' => 'Thử ghi đè bản cũ', 'expected_version' => 1,
            ]);
            $this->fail('Stale version must fail.');
        } catch (DomainError $error) {
            $this->assertSame('LOT_SALE_PRICE_VERSION_CONFLICT', $error->errorCode);
        }

        // Posted sale revenue is unchanged
        $this->assertSame($saleBefore, Sale::query()->findOrFail($sold['document_id'])->total_amount);

        $history = app(LotSalePriceQuery::class)->history($this->actor, $this->lots[0]->id, $this->site->id);
        $this->assertSame('17500.0000', $history['current']['suggested_price']);
        $this->assertCount(2, $history['history']);
    }

    public function test_admin_independent_stock_adjustment_records_history_reports_separately_and_enforces_guards(): void
    {
        $this->seed(PermissionSeeder::class);
        $this->stock(['200']);
        $reason = Reason::factory()->create(['type' => 'ADJUSTMENT', 'is_active' => true]);
        $adjust = app(PostAdminStockAdjustment::class);
        $balance = StockBalance::query()->where('lot_id', $this->lots[0]->id)->sole();

        // Adjust 200 -> 180 via target_qty (-20)
        $doc = $adjust->handle($this->actor, 'adj-minus-20', [
            'site_id' => $this->site->id,
            'reason_id' => $reason->id,
            'reason_text' => 'Hao hụt cân đối sổ quản trị',
            'notes' => 'Kiểm tra lại thực tế còn 180 kg tại sạp.',
            'lines' => [[
                'lot_id' => $this->lots[0]->id, 'condition' => 'SELLABLE',
                'target_qty' => '180', 'expected_qty_before' => '200', 'expected_balance_version' => $balance->version,
            ]],
        ]);
        $this->assertSame('-20.000', $doc['lines'][0]['qty_delta']);
        $this->assertSame('180.000', $doc['lines'][0]['qty_after']);
        $this->assertSame('180.000', $balance->fresh()->qty);

        $baseline = ['expected_qty_before' => '180', 'expected_balance_version' => $balance->fresh()->version];

        // Replay does not double-subtract
        $replay = $adjust->handle($this->actor, 'adj-minus-20', [
            'site_id' => $this->site->id,
            'reason_id' => $reason->id,
            'reason_text' => 'Hao hụt cân đối sổ quản trị',
            'notes' => 'Kiểm tra lại thực tế còn 180 kg tại sạp.',
            'lines' => [[
                'lot_id' => $this->lots[0]->id, 'condition' => 'SELLABLE',
                'target_qty' => '180', 'expected_qty_before' => '200', 'expected_balance_version' => $balance->version,
            ]],
        ]);
        $this->assertSame($doc['document_id'], $replay['document_id']);
        $this->assertSame('180.000', $balance->fresh()->qty);

        // Stock report shows admin_adjustment_qty separately and zero sales revenue
        $report = app(ReportQuery::class)->read($this->actor, 'stock', ['site_ids' => [$this->site->id]]);
        $this->assertSame('-20.000', $report['summary']['flows']['admin_adjustment_qty']);
        $this->assertSame('180.000', $report['summary']['stock']['system_stock_qty']);

        // Negative stock rejected
        try {
            $adjust->handle($this->actor, 'adj-negative', [
                'site_id' => $this->site->id, 'reason_text' => 'Trừ quá tồn', 'notes' => 'Thử trừ âm tồn',
                'lines' => [['lot_id' => $this->lots[0]->id, 'condition' => 'SELLABLE', 'qty_delta' => '-200', ...$baseline]],
            ]);
            $this->fail('Negative stock adjustment must be rejected.');
        } catch (DomainError $error) {
            $this->assertSame('STOCK_INSUFFICIENT', $error->errorCode);
        }

        // Positive adjustment without source_basis rejected
        try {
            $adjust->handle($this->actor, 'adj-plus-no-basis', [
                'site_id' => $this->site->id, 'reason_text' => 'Tăng không căn cứ', 'notes' => 'Thử tăng không ghi nguồn',
                'lines' => [['lot_id' => $this->lots[0]->id, 'condition' => 'SELLABLE', 'qty_delta' => '5', ...$baseline]],
            ]);
            $this->fail('Positive adjustment without source_basis must be rejected.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('lines.0.source_basis', $error->errors());
        }

        // Reversal/offset adjustment with reference_adjustment_id + source_basis succeeds
        $offset = $adjust->handle($this->actor, 'adj-offset', [
            'site_id' => $this->site->id,
            'reason_text' => 'Phiếu bù sửa sai phiếu trước',
            'notes' => 'Phát hiện sót 1 thùng 5 kg đã kiểm đếm lại.',
            'reference_adjustment_id' => $doc['document_id'],
            'lines' => [[
                'lot_id' => $this->lots[0]->id, 'condition' => 'SELLABLE',
                'qty_delta' => '5', 'source_basis' => 'Biên bản đếm lại kho ngày 04/12/2026',
                ...$baseline,
            ]],
        ]);
        $this->assertSame($doc['document_id'], $offset['reference_adjustment_id']);
        $this->assertSame('185.000', $balance->fresh()->qty);

        // Another site cannot adjust a lot belonging to $this->site (blocks cross-site smuggling)
        $siteB = Site::factory()->create(['code' => 'ADJ-B']);
        $this->actor->sites()->attach($siteB);
        $openB = app(SaveOpeningBalance::class)->handle($this->actor, 'adj-b-open', [
            'site_id' => $siteB->id, 'code' => 'OP-ADJB', 'opening_at' => '2026-12-01T16:00:00Z',
            'count_confirmed' => true, 'counted_total_qty' => '0', 'lines' => [],
        ]);
        app(PostOpeningBalance::class)->handle($this->actor, 'adj-b-post', ['opening_balance_id' => $openB['document_id'], 'version' => 1]);
        try {
            $adjust->handle($this->actor, 'adj-cross-site', [
                'site_id' => $siteB->id, 'reason_text' => 'Thử mượn lô sạp khác', 'notes' => 'Kiểm tra chặn chuyển lô chéo sạp',
                'lines' => [['lot_id' => $this->lots[0]->id, 'condition' => 'SELLABLE', 'qty_delta' => '5', 'source_basis' => 'Không hợp lệ', 'expected_qty_before' => '0', 'expected_balance_version' => 0]],
            ]);
            $this->fail('Adjusting another site lot must fail.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('lines.0.lot_id', $error->errors());
        }

        // Active COUNTING shift blocks Admin stock adjustment
        Shift::query()->whereKey($this->shift)->update(['status' => 'COUNTING']);
        try {
            $adjust->handle($this->actor, 'adj-while-counting', [
                'site_id' => $this->site->id, 'reason_text' => 'Thử điều chỉnh khi kiểm kê', 'notes' => 'Đang kiểm kê',
                'lines' => [['lot_id' => $this->lots[0]->id, 'condition' => 'SELLABLE', 'qty_delta' => '-1', 'expected_qty_before' => '185', 'expected_balance_version' => $balance->fresh()->version]],
            ]);
            $this->fail('Adjustment during COUNTING shift must fail.');
        } catch (DomainError $error) {
            $this->assertSame('SITE_COUNTING_IN_PROGRESS', $error->errorCode);
        }

        // Query reads full history cleanly
        $listed = app(AdminStockAdjustmentQuery::class)->index($this->actor, [$this->site->id], [], PageParameters::fromArray(['page' => 1, 'per_page' => 20]));
        $this->assertSame(2, $listed['total']);
        $detail = app(AdminStockAdjustmentQuery::class)->show($this->actor, $offset['document_id']);
        $this->assertSame($doc['document_id'], $detail['reference_adjustment_id']);
        $this->artisan('crm:reconcile-inventory')->assertSuccessful();
    }

    public function test_admin_adjustments_require_reviewed_quantity_and_version_and_reject_a_sale_after_review(): void
    {
        $this->stock(['200']);
        $balance = StockBalance::query()->where('lot_id', $this->lots[0]->id)->sole();
        $action = app(PostAdminStockAdjustment::class);
        $payload = [
            'site_id' => $this->site->id,
            'reason_text' => 'Đối chiếu chênh lệch cân',
            'notes' => 'Số cân được xác nhận trên mốc tồn đã đọc',
            'lines' => [[
                'lot_id' => $this->lots[0]->id,
                'target_qty' => '180',
                'expected_qty_before' => $balance->qty,
                'expected_balance_version' => $balance->version,
            ]],
        ];

        foreach (['expected_qty_before', 'expected_balance_version'] as $field) {
            foreach (['missing', 'null'] as $case) {
                $invalid = $payload;
                if ($case === 'missing') {
                    unset($invalid['lines'][0][$field]);
                } else {
                    $invalid['lines'][0][$field] = null;
                }
                try {
                    $action->handle($this->actor, 'adjustment-'.$field.'-'.$case, $invalid);
                    $this->fail('An adjustment without a complete reviewed baseline must be rejected.');
                } catch (ValidationException $error) {
                    $this->assertArrayHasKey('lines.0.'.$field, $error->errors());
                }
            }
        }

        $this->postSale($this->confirmed($this->input('10')), 'sale-after-adjustment-review');
        $this->assertSame('190.000', $balance->fresh()->qty);
        try {
            $action->handle($this->actor, 'adjustment-stale-quantity', $payload);
            $this->fail('A sale since review must invalidate the adjustment baseline.');
        } catch (DomainError $error) {
            $this->assertSame('STOCK_BALANCE_CHANGED', $error->errorCode);
        }

        // Matching the current quantity is insufficient when the reviewed version is stale.
        $staleVersion = $payload;
        $staleVersion['lines'][0]['expected_qty_before'] = '190';
        try {
            $action->handle($this->actor, 'adjustment-stale-version', $staleVersion);
            $this->fail('The reviewed balance version must also match.');
        } catch (DomainError $error) {
            $this->assertSame('STOCK_BALANCE_VERSION_CONFLICT', $error->errorCode);
        }
        $this->assertSame(0, AdminStockAdjustment::query()->count());
        $this->assertSame('190.000', $balance->fresh()->qty);

        $reviewed = $payload;
        $reviewed['lines'][0] = [...$reviewed['lines'][0],
            'target_qty' => '170', 'expected_qty_before' => '190', 'expected_balance_version' => $balance->fresh()->version];
        $posted = $action->handle($this->actor, 'adjustment-reviewed-again', $reviewed);
        $this->assertSame('-20.000', $posted['lines'][0]['qty_delta']);
        $this->assertSame('170.000', $balance->fresh()->qty);
    }

    public function test_lot_sale_price_history_cannot_reveal_another_sites_lot_through_an_authorized_site_filter(): void
    {
        $this->stock(['50']);
        $otherSite = Site::factory()->create();
        $this->actor->sites()->attach($otherSite);
        $opening = app(SaveOpeningBalance::class)->handle($this->actor, 'foreign-price-lot-save', [
            'site_id' => $otherSite->id, 'code' => 'FOREIGN-PRICE-LOT', 'opening_at' => '2026-12-01T16:00:00Z',
            'count_confirmed' => true, 'counted_total_qty' => '5',
            'lines' => [['lot_code' => 'SECRET-LOT-SITE-B', 'product_id' => $this->product->id,
                'condition' => 'SELLABLE', 'qty' => '5', 'origin_received_at' => '2026-11-20T01:00:00Z']],
        ]);
        app(PostOpeningBalance::class)->handle($this->actor, 'foreign-price-lot-post', ['opening_balance_id' => $opening['document_id'], 'version' => 1]);
        $foreignLot = Lot::query()->where('opening_balance_id', $opening['document_id'])->sole();
        $reader = User::factory()->create();
        $reader->roles()->attach(Role::query()->where('code', 'staff')->sole());
        $reader->sites()->attach($this->site);

        $this->actingAs($reader, 'web');
        $this->getJson('/api/office/v1/lots/'.$foreignLot->id.'/sale-prices?site_id='.$this->site->id)
            ->assertForbidden()->assertDontSee('SECRET-LOT-SITE-B');
        $this->getJson('/api/office/v1/lots/'.$this->lots[0]->id.'/sale-prices?site_id='.$this->site->id)
            ->assertOk()->assertJsonPath('data.lot_id', $this->lots[0]->id);

        $this->app['auth']->guard('web')->logout();
        $this->authenticateApiDevice($reader);
        $this->getJson('/api/v1/lots/'.$foreignLot->id.'/sale-prices?site_id='.$this->site->id)
            ->assertForbidden()->assertDontSee('SECRET-LOT-SITE-B');
        $this->getJson('/api/v1/lots/'.$this->lots[0]->id.'/sale-prices?site_id='.$this->site->id)
            ->assertOk()->assertJsonPath('data.lot_id', $this->lots[0]->id);
    }
}
