<?php

namespace Tests\Feature\Core\SaleReturns;

use App\Models\Customer;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleCorrection;
use App\Models\SaleReturn;
use App\Models\User;
use App\Modules\Inventory\Resources\RevenueSnapshotResource;
use Tests\Support\AuthenticatesApiDevice;

class ApiTest extends SaleReturnTestCase
{
    use AuthenticatesApiDevice;

    public function test_preview_and_post_return_keep_original_sale_and_expose_safe_read_documents(): void
    {
        $this->stock();
        $sale = $this->sale();
        $original = $sale->getAttributes();
        $this->authenticateApiDevice($this->actor);
        $input = $this->returnInput($sale);
        $preview = $this->postJson('/api/v1/sales/'.$sale->id.'/returns/preview', $input)->assertOk()
            ->assertJsonPath('data.lines.0.product.name', $this->product->name)->assertJsonPath('data.lines.0.lot_code', 'SALE-LOT-1')
            ->assertJsonPath('data.totals.total_qty', '2.000')->assertJsonPath('data.totals.total_effective_amount', '20')->json('data');
        $this->assertDatabaseCount('sale_returns', 0);
        $posted = $this->postJson('/api/v1/sales/'.$sale->id.'/returns', [...$input, 'preview_token' => $preview['preview_token']], ['Idempotency-Key' => 'return-api'])
            ->assertOk()->assertJsonPath('operation', 'sales.return.receive')->assertJsonPath('financial_status', 'PENDING_REVIEW')->json();
        $this->getJson('/api/v1/returns/'.$posted['document_id'])->assertOk()->assertJsonPath('data.source_sale.id', $sale->id)
            ->assertJsonPath('data.lines.0.qty', '2.000')->assertJsonMissingPath('data.source_fingerprint')->assertJsonMissingPath('data.lines.0.lot.unit_cost');
        $this->getJson('/api/v1/returns?site_id='.$this->site->id.'&sale_id='.$sale->id)->assertOk()->assertJsonPath('pagination.total', 1);
        $this->getJson('/api/v1/sales/'.$sale->id)->assertOk()->assertJsonPath('data.status', 'POSTED')->assertJsonPath('data.display_status', 'PARTIALLY_RETURNED')
            ->assertJsonPath('data.total_amount', '100')->assertJsonPath('data.returned_qty', '2.000')->assertJsonPath('data.remaining_qty', '8.000')->assertJsonPath('data.remaining_amount', '80');
        $this->assertSame($original, $sale->fresh()->getAttributes());
    }

    public function test_return_header_body_replay_and_lookup_use_current_read_after_write_permission_is_removed(): void
    {
        $this->stock();
        $sale = $this->sale();
        $input = $this->confirmedReturn($sale, $this->returnInput($sale));
        $this->authenticateApiDevice($this->actor);
        $first = $this->postJson('/api/v1/sales/'.$sale->id.'/returns', $input, ['Idempotency-Key' => 'return-once'])->assertOk()->json();
        $this->actor->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'sales.return')->sole());
        $this->postJson('/api/v1/sales/'.$sale->id.'/returns', [...$input, 'request_key' => 'return-once'])->assertOk()->assertExactJson($first);
        $this->getJson('/api/v1/request-results?operation=sales.return.receive&request_key=return-once&site_id='.$this->site->id)->assertOk()->assertJsonPath('document_id', $first['document_id']);
        $this->postJson('/api/v1/sales/'.$sale->id.'/returns', [...$input, 'request_key' => 'return-new'])->assertForbidden();
        $this->actor->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'sales.view')->sole());
        $this->postJson('/api/v1/sales/'.$sale->id.'/returns', [...$input, 'request_key' => 'return-once'])->assertForbidden();
        $this->assertDatabaseCount('sale_returns', 1);
    }

    public function test_price_preview_requires_explicit_confirmation_to_post_and_read_shows_basis_separately(): void
    {
        $this->stock();
        $sale = $this->sale();
        $input = $this->priceInput($sale, '12');
        $this->authenticateApiDevice($this->actor);
        $preview = $this->postJson('/api/v1/sales/'.$sale->id.'/price-corrections/preview', $input)->assertOk()
            ->assertJsonPath('data.totals.affected_qty', '10.000')->assertJsonPath('data.totals.total_revenue_delta', '20')->json('data');
        $this->postJson('/api/v1/sales/'.$sale->id.'/price-corrections', [...$input, 'preview_token' => $preview['preview_token']], ['Idempotency-Key' => 'price-no-confirm'])
            ->assertUnprocessable()->assertJsonValidationErrors('confirmed_price_change', 'details.errors');
        $posted = $this->postJson('/api/v1/sales/'.$sale->id.'/price-corrections', [...$input, 'preview_token' => $preview['preview_token'], 'confirmed_price_change' => true], ['Idempotency-Key' => 'price-api'])
            ->assertOk()->assertJsonPath('operation', 'sales.price-correction.post')->assertJsonPath('total_revenue_delta', '20')->json();
        $this->getJson('/api/v1/sale-corrections/'.$posted['document_id'])->assertOk()->assertJsonPath('data.type', 'PRICE')
            ->assertJsonPath('data.lines.0.new_unit_price', '12.0000')->assertJsonPath('data.lines.0.basis_version', 1);
        $this->getJson('/api/v1/sale-corrections?site_id='.$this->site->id.'&type=PRICE')->assertOk()->assertJsonPath('pagination.total', 1);
        $this->getJson('/api/v1/sales/'.$sale->id)->assertOk()->assertJsonPath('data.total_amount', '100')->assertJsonPath('data.remaining_amount', '120')
            ->assertJsonPath('data.groups.0.unit_price', '10.0000')->assertJsonPath('data.groups.0.items.0.current_unit_price', '12.0000');
    }

    public function test_void_uses_explicit_not_delivered_confirmation_and_derived_state_does_not_mutate_sale(): void
    {
        $this->stock();
        $sale = $this->sale();
        $original = $sale->getAttributes();
        $this->authenticateApiDevice($this->actor);
        $input = $this->voidInput($sale);
        $this->postJson('/api/v1/sales/'.$sale->id.'/void', [...$input, 'confirmed_not_delivered' => false], ['Idempotency-Key' => 'void-no'])
            ->assertUnprocessable()->assertJsonValidationErrors('confirmed_not_delivered', 'details.errors');
        $result = $this->postJson('/api/v1/sales/'.$sale->id.'/void', $input, ['Idempotency-Key' => 'void-api'])->assertOk()
            ->assertJsonPath('operation', 'sales.void')->assertJsonPath('total_revenue_delta', '-100')->json();
        $this->getJson('/api/v1/sales/'.$sale->id)->assertOk()->assertJsonPath('data.status', 'POSTED')->assertJsonPath('data.version', 1)
            ->assertJsonPath('data.display_status', 'VOIDED')->assertJsonPath('data.remaining_qty', '0.000')->assertJsonPath('data.remaining_amount', '0');
        $this->getJson('/api/v1/sale-corrections/'.$result['document_id'])->assertOk()->assertJsonPath('data.type', 'VOID')->assertJsonPath('data.confirmed_not_delivered', true);
        $this->assertSame($original, $sale->fresh()->getAttributes());
    }

    public function test_read_requires_sales_site_assignment_and_hides_customer_cost_and_supplier_fields(): void
    {
        $this->stock();
        $customer = Customer::factory()->create(['type' => 'WHOLESALE', 'name' => 'Tên khách riêng tư']);
        $sale = Sale::query()->whereKey($this->postSale($this->confirmed([...$this->input('10', '10'), 'sale_kind' => 'WHOLESALE', 'customer_id' => $customer->id]))['document_id'])->firstOrFail();
        $return = $this->receive($sale);
        $correction = $this->reprice($sale, '11');
        $reader = User::factory()->create();
        $role = Role::factory()->create();
        $role->permissions()->sync(Permission::query()->where('code', 'sales.view')->pluck('id'));
        $reader->roles()->attach($role);
        $reader->sites()->attach($this->site);
        $this->authenticateApiDevice($reader);
        foreach (['returns/'.$return['document_id'], 'sale-corrections/'.$correction['document_id']] as $path) {
            $response = $this->getJson('/api/v1/'.$path)->assertOk()->assertJsonMissingPath('data.source_sale.customer_id')->assertJsonMissingPath('data.source_sale.customer');
            foreach ([$customer->id, $customer->name, 'unit_cost', 'supplier_id', 'source_manifest', 'private_path'] as $hidden) {
                $response->assertDontSee($hidden, false);
            }
        }
        $reader->sites()->detach($this->site);
        $this->getJson('/api/v1/returns/'.$return['document_id'])->assertForbidden();
        $this->getJson('/api/v1/sale-corrections/'.$correction['document_id'])->assertForbidden();
    }

    public function test_strict_keys_payload_types_and_conflicts_cannot_create_extra_returns(): void
    {
        $this->stock();
        $sale = $this->sale();
        $input = $this->confirmedReturn($sale, $this->returnInput($sale));
        $this->authenticateApiDevice($this->actor);
        $path = '/api/v1/sales/'.$sale->id.'/returns';
        $this->postJson($path, [...$input, 'request_key' => 'different'], ['Idempotency-Key' => 'strict-return'])->assertUnprocessable()->assertJsonValidationErrors('request_key', 'details.errors');
        $bad = $input;
        $bad['lines'][0]['qty'] = 2.5;
        $this->postJson($path, $bad, ['Idempotency-Key' => 'float-return'])->assertUnprocessable();
        $this->postJson($path, [...$input, 'total_effective_amount' => '999'], ['Idempotency-Key' => 'forged-total'])->assertUnprocessable();
        $this->postJson($path, $input, ['Idempotency-Key' => 'strict-return'])->assertOk();
        $this->postJson($path, [...$input, 'reason' => 'Đã đổi nội dung'], ['Idempotency-Key' => 'strict-return'])->assertConflict()->assertJsonPath('code', 'REQUEST_KEY_CONFLICT');
        $this->assertDatabaseCount('sale_returns', 1);
    }

    public function test_historical_inactive_site_stays_readable_without_opening_new_transactions(): void
    {
        $this->stock();
        $sale = $this->sale();
        $return = $this->receive($sale);
        $this->site->update(['is_active' => false]);
        $this->authenticateApiDevice($this->actor);
        $this->getJson('/api/v1/returns/'.$return['document_id'])->assertOk();
        $this->getJson('/api/v1/sales/'.$sale->id)->assertOk()->assertJsonPath('data.permissions.return', false)->assertJsonPath('data.permissions.void', false);
        $this->postJson('/api/v1/sales/'.$sale->id.'/returns/preview', $this->returnInput($sale))->assertConflict()->assertJsonPath('code', 'STOCK_SITE_NOT_READY');
    }

    public function test_filter_invalid_date_or_type_does_not_broaden_site_scope(): void
    {
        $this->stock();
        $sale = $this->sale();
        $this->receive($sale);
        $this->authenticateApiDevice($this->actor);
        $this->getJson('/api/v1/returns')->assertUnprocessable()->assertJsonValidationErrors('site_id', 'details.errors');
        $this->getJson('/api/v1/sale-corrections?site_id='.$this->site->id.'&type=RETURN')->assertUnprocessable();
        $this->getJson('/api/v1/returns?site_id='.$this->site->id.'&from_at=2026-02-30T00:00:00Z')->assertUnprocessable();
        $this->getJson('/api/v1/returns?site_id='.$this->site->id.'&search=%25')->assertOk()->assertJsonPath('pagination.total', 0);
        $this->assertSame(1, SaleReturn::query()->count());
        $this->assertSame(0, SaleCorrection::query()->count());
    }

    public function test_oversized_mixed_fragments_return_business_conflict_without_overflow_or_writes(): void
    {
        $this->stock();
        $sale = $this->sale();
        $id = $sale->items()->orderBy('line_no')->firstOrFail()->id;
        $this->authenticateApiDevice($this->actor);
        $input = $this->returnInput($sale, [['sale_item_id' => $id, 'qty' => '999999999999999.999', 'disposition' => 'SELLABLE'],
            ['sale_item_id' => $id, 'qty' => '999999999999999.999', 'disposition' => 'HOLD']]);
        $this->postJson('/api/v1/sales/'.$sale->id.'/returns/preview', $input)->assertConflict()->assertJsonPath('code', 'RETURN_QTY_EXCEEDED');
        $this->assertDatabaseCount('sale_returns', 0);
    }

    public function test_count_revenue_projection_is_frozen_whitelisted_and_requires_current_sales_read(): void
    {
        $this->stock();
        $sale = $this->sale();
        $this->receive($sale);
        $this->reprice($sale, '12');
        $count = $this->beginCount();
        $this->authenticateApiDevice($this->actor);
        $this->getJson('/api/v1/stock-counts/'.$count->id)->assertOk()->assertJsonPath('data.revenue_totals.raw_sales_amount', '100')
            ->assertJsonPath('data.revenue_totals.return_effective_amount', '20')->assertJsonPath('data.revenue_totals.price_correction_delta', '16')
            ->assertJsonPath('data.revenue_totals.net_sales_amount', '96')->assertJsonMissingPath('data.source_manifest')->assertJsonMissingPath('data.revenue_source_manifest');
        $this->actor->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'sales.view')->sole());
        $this->getJson('/api/v1/stock-counts/'.$count->id)->assertOk()->assertJsonMissingPath('data.revenue_totals')->assertJsonMissingPath('data.cutoff_sales_amount');
        $legacy = ['sales_count' => 1, 'recorded_waste_qty' => '0.000'];
        $this->assertNull(RevenueSnapshotResource::make($legacy));
        $this->assertSame(['sales_count' => 1, 'recorded_waste_qty' => '0.000'], $legacy);
        $this->assertSame(['net_sales_amount' => '-5'], RevenueSnapshotResource::make(['revenue_totals' => ['net_sales_amount' => '-5', 'revenue_source_manifest' => ['secret']]]));
    }
}
