<?php

namespace Tests\Feature\Core\Sales;

use App\Models\Customer;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\StockBalance;
use App\Models\User;
use App\Support\Clock\Clock;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\AuthenticatesApiDevice;
use Tests\Unit\Shared\FrozenClock;

class ApiTest extends SalesTestCase
{
    use AuthenticatesApiDevice;

    public function test_preview_returns_friendly_fifo_labels_and_exact_strings_without_reserving_or_posting(): void
    {
        $this->stock();
        $this->authenticateApiDevice($this->actor);
        $response = $this->postJson('/api/v1/sales/preview', $this->input())->assertOk()->assertJsonPath('data.total_qty', '12.000')->assertJsonPath('data.total_amount', '180000')
            ->assertJsonPath('data.groups.0.product.name', $this->product->name)->assertJsonPath('data.groups.0.items.0.lot_code', 'SALE-LOT-1')
            ->assertJsonPath('data.groups.0.items.0.qty', '8.000')->assertJsonPath('data.groups.0.items.1.qty', '4.000');
        $this->assertIsString($response->json('data.preview_token'));
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('sale_items', 0);
        $this->assertSame('38.000', StockBalance::query()->sum('qty'));
        $this->assertStringNotContainsString('unit_cost', $response->getContent());
        $this->assertStringNotContainsString('supplier', $response->getContent());
    }

    public function test_header_and_body_replay_return_one_sale_after_shift_close_preview_expiry_and_write_revoke(): void
    {
        $this->stock();
        $input = $this->confirmed();
        $this->authenticateApiDevice($this->actor);
        $first = $this->postJson('/api/v1/sales', $input, ['Idempotency-Key' => 'api-sale-once'])->assertOk()->assertJsonPath('operation', 'sales.post')
            ->assertJsonPath('site_id', $this->site->id)->assertJsonPath('total_amount', '180000')->json();
        Shift::query()->findOrFail($this->shift)->update(['status' => 'CLOSED', 'closed_by' => $this->actor->id, 'closed_at' => app(Clock::class)->now()->modify('+1 hour')->format('Y-m-d H:i:s.u')]);
        $this->actor->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'sales.create')->sole());
        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-02T10:10:00.123456Z')));
        $this->postJson('/api/v1/sales', [...$input, 'request_key' => 'api-sale-once'])->assertOk()->assertExactJson($first);
        $this->getJson('/api/v1/request-results?operation=sales.post&request_key=api-sale-once&site_id='.$this->site->id)->assertOk()->assertJsonPath('document_id', $first['document_id']);
        $this->assertDatabaseCount('sales', 1);
        $this->assertDatabaseCount('sale_items', 2);
        $this->assertSame('26.000', StockBalance::query()->sum('qty'));
    }

    public function test_same_key_changed_payload_conflicts_and_header_body_mismatch_is_validation(): void
    {
        $this->stock();
        $input = $this->confirmed();
        $this->authenticateApiDevice($this->actor);
        $this->postJson('/api/v1/sales', $input, ['Idempotency-Key' => 'sale-key'])->assertOk();
        $changed = $input;
        $changed['groups'][0]['total_qty'] = '13';
        $this->postJson('/api/v1/sales', $changed, ['Idempotency-Key' => 'sale-key'])->assertConflict()->assertJsonPath('code', 'REQUEST_KEY_CONFLICT');
        $this->postJson('/api/v1/sales', [...$input, 'request_key' => 'body-different'], ['Idempotency-Key' => 'sale-key'])->assertUnprocessable()->assertJsonValidationErrors('request_key', 'details.errors');
        $this->assertDatabaseCount('sales', 1);
    }

    public function test_stale_fifo_returns_stock_changed_without_automatically_posting_the_new_allocation(): void
    {
        $this->stock();
        $old = $this->confirmed();
        $this->postSale($this->confirmed($this->input('1')), 'other-sale');
        $this->authenticateApiDevice($this->actor);
        $this->postJson('/api/v1/sales', [...$old, 'request_key' => 'stale-sale'])->assertConflict()->assertJsonPath('code', 'STOCK_CHANGED');
        $this->assertDatabaseCount('sales', 1);
        $this->assertSame('37.000', StockBalance::query()->sum('qty'));
        $this->postJson('/api/v1/sales/preview', $this->input())->assertOk()->assertJsonPath('data.groups.0.items.0.qty', '7.000')->assertJsonPath('data.groups.0.items.1.qty', '5.000');
        $this->assertDatabaseCount('sales', 1);
    }

    public function test_sale_projection_hides_customer_identifiers_without_customer_read_and_never_exposes_cost_or_supplier(): void
    {
        $this->stock();
        $customer = Customer::factory()->create(['name' => 'Khách sỉ cần bảo vệ', 'type' => 'WHOLESALE']);
        $sale = $this->postSale($this->confirmed([...$this->input(), 'sale_kind' => 'WHOLESALE', 'customer_id' => $customer->id]));
        $reader = $this->reader(['sales.view']);
        $this->authenticateApiDevice($reader);
        $response = $this->getJson('/api/v1/sales/'.$sale['document_id'])->assertOk()->assertJsonMissingPath('data.customer_id')->assertJsonMissingPath('data.customer')
            ->assertJsonPath('data.sale_kind', 'WHOLESALE')->assertJsonPath('data.groups.0.confirmed_amount', '180000')->assertJsonPath('data.groups.0.items.0.line_amount', '120000');
        foreach ([$customer->id, $customer->name, 'supplier_id', 'unit_cost', 'preview_fingerprint', 'preview_token'] as $secret) {
            $this->assertStringNotContainsString($secret, $response->getContent());
        }
        $this->getJson('/api/v1/sales?site_id='.$this->site->id.'&customer_id='.$customer->id)->assertForbidden();
        $this->getJson('/api/v1/sales?site_id='.$this->site->id)->assertOk()->assertJsonMissingPath('data.0.customer_id')->assertJsonPath('pagination.total', 1);
    }

    public function test_read_and_write_require_current_site_assignment_and_real_device(): void
    {
        $this->stock();
        $input = $this->confirmed();
        $sale = $this->postSale($input, 'read-revoked');
        $foreign = Sale::factory()->create();
        $this->authenticateApiDevice($this->actor);
        $this->getJson('/api/v1/sales/'.$foreign->id)->assertForbidden();
        $this->getJson('/api/v1/sales?site_id='.$foreign->site_id)->assertForbidden();
        $this->actor->sites()->detach();
        $this->getJson('/api/v1/sales/'.$sale['document_id'])->assertForbidden();
        $this->postJson('/api/v1/sales', [...$input, 'request_key' => 'read-revoked'])->assertForbidden();
        $this->assertDatabaseCount('sales', 2);
    }

    public function test_wholesale_missing_customer_decimal_float_and_invalid_calendar_return_422_without_sale(): void
    {
        $this->stock();
        $this->authenticateApiDevice($this->actor);
        $this->postJson('/api/v1/sales/preview', [...$this->input(), 'sale_kind' => 'WHOLESALE'])->assertUnprocessable()->assertJsonValidationErrors('customer_id', 'details.errors');
        $input = $this->input();
        $input['groups'][0]['total_qty'] = 1.25;
        $this->postJson('/api/v1/sales/preview', $input)->assertUnprocessable()->assertJsonValidationErrors('groups.0.total_qty', 'details.errors');
        $this->getJson('/api/v1/sales?site_id='.$this->site->id.'&from_at=2026-02-30T10:00:00Z')->assertUnprocessable()->assertJsonValidationErrors('from_at', 'details.errors');
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_unknown_site_uuid_is_validation_for_preview_and_post_without_claim_audit_or_ledger_writes(): void
    {
        $this->stock();
        $this->authenticateApiDevice($this->actor);
        $unknownSite = (string) Str::uuid();
        $this->assertDatabaseMissing('sites', ['id' => $unknownSite]);
        $tables = ['request_results', 'audit_logs', 'sales', 'sale_groups', 'sale_items', 'stock_events', 'stock_movements', 'stock_balances', 'lots'];
        $before = [];
        foreach ($tables as $table) {
            $before[$table] = DB::table($table)->count();
        }
        $input = [...$this->input(), 'site_id' => $unknownSite];
        $this->postJson('/api/v1/sales/preview', $input)->assertUnprocessable()->assertJsonValidationErrors('site_id', 'details.errors');
        $this->postJson('/api/v1/sales', [...$input, 'preview_token' => 'not-a-preview-token'], ['Idempotency-Key' => 'sale-unknown-site'])
            ->assertUnprocessable()->assertJsonValidationErrors('site_id', 'details.errors');
        foreach ($before as $table => $count) {
            $this->assertDatabaseCount($table, $count);
        }
        $this->assertSame('38.000', StockBalance::query()->sum('qty'));
    }

    public function test_sales_list_filters_period_shift_kind_and_local_offset_with_stable_snapshot(): void
    {
        $this->stock();
        $sale = $this->postSale();
        $this->authenticateApiDevice($this->actor);
        $this->getJson('/api/v1/sales?'.http_build_query(['site_id' => $this->site->id, 'business_period_id' => $sale['business_period_id'],
            'shift_id' => $this->shift, 'sale_kind' => 'RETAIL', 'from_at' => '2026-12-02T17:00:00+07:00']))->assertOk()
            ->assertJsonPath('pagination.total', 1)->assertJsonPath('data.0.total_amount', '180000')->assertJsonPath('filters.from_at', '2026-12-02T10:00:00.000000Z');
        $this->getJson('/api/v1/sales?site_id='.$this->site->id.'&sale_kind=WHOLESALE')->assertOk()->assertJsonPath('pagination.total', 0);
        $this->assertDatabaseCount('sales', 1);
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
