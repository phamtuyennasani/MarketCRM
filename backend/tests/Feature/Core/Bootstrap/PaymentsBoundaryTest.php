<?php

namespace Tests\Feature\Core\Bootstrap;

use App\Models\Customer;
use App\Models\Sale;
use App\Models\Shift;
use App\Modules\Catalog\CatalogKind;
use App\Modules\Catalog\SaveCatalogEntry;
use App\Modules\Payments\Contracts\CustomerFinancialInitialization;
use App\Modules\Payments\Contracts\PaymentInformation;
use App\Modules\Payments\Contracts\ShiftModePolicy;
use App\Modules\Payments\FullPaymentInformation;
use App\Modules\Payments\FullShiftModePolicy;
use App\Modules\Payments\NativeCustomerFinancialInitialization;
use App\Modules\Payments\NullCustomerFinancialInitialization;
use App\Modules\Payments\NullPaymentInformation;
use App\Modules\Payments\StockOnlyShiftModePolicy;
use App\Modules\Sales\Resources\SaleResource;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Core\StockCounts\StockCountTestCase;

class PaymentsBoundaryTest extends StockCountTestCase
{
    public function test_schema_profile_bindings_stock_sale_customer_and_close_keep_legacy_money_unknown(): void
    {
        $full = config('crm.schema_profile') === 'full';
        $this->assertSame($full, Schema::hasTable('customer_site_accounts'));
        $this->assertInstanceOf($full ? FullPaymentInformation::class : NullPaymentInformation::class, app(PaymentInformation::class));
        $this->assertInstanceOf($full ? NativeCustomerFinancialInitialization::class : NullCustomerFinancialInitialization::class, app(CustomerFinancialInitialization::class));
        $this->assertInstanceOf($full ? FullShiftModePolicy::class : StockOnlyShiftModePolicy::class, app(ShiftModePolicy::class));
        $moneyQueries = [];
        DB::listen(static function (QueryExecuted $event) use (&$moneyQueries): void {
            if (preg_match('/\b(customer_site_accounts|customer_financial_provenance|receivable\w*|opening_receivables|site_payment_settings|cash_sources|cash_source_uses|cash_sessions|cash_events)\b/i', $event->sql)) {
                $moneyQueries[] = $event->sql;
            }
        });
        $this->stock();
        $created = app(SaveCatalogEntry::class)->handle($this->actor, CatalogKind::Customers, ['code' => 'LEGACY-BOUNDARY', 'name' => 'Khách trước chuyển sổ',
            'phone' => null, 'address' => null, 'notes' => null, 'type' => 'WHOLESALE', 'is_active' => true], 'boundary-customer', siteId: $this->site->id);
        $sale = $this->postSale();
        $resource = app(SaleResource::class)->make($this->actor, Sale::query()->findOrFail($sale['document_id']));
        $this->assertSame('UNKNOWN_PRE_CUTOVER', $resource['payment_status']);
        $this->assertSame('STOCK_ONLY', Shift::query()->findOrFail($this->shift)->operating_mode);
        $this->closeCount($this->approveCount($this->saveCount($this->beginCount())));
        $this->assertSame('CLOSED', Shift::query()->findOrFail($this->shift)->status);
        $this->assertSame(1, Customer::query()->whereKey($created['document_id'])->count());
        $info = app(PaymentInformation::class)->account($this->actor, $created['document_id'], $this->site->id);
        $this->assertNull($info['balance']);
        if ($full) {
            $this->assertTrue($info['module_available']);
            $this->assertSame('NOT_INITIALIZED', $info['initialization_status']);
            $this->assertSame(0, DB::table('receivable_entries')->count());
            $this->assertSame(0, DB::table('cash_events')->count());
        } else {
            $this->assertFalse($info['module_available']);
            $this->assertSame([], $moneyQueries, 'A core-only business flow must not issue any payments-table SQL.');
            $this->actingAs($this->actor);
            $this->get('/crm/customer-accounts')->assertNotFound();
            $this->getJson('/api/v1/cash-sessions')->assertNotFound();
        }
    }
}
