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
use App\Modules\Payments\NativeCustomerFinancialInitialization;
use App\Modules\Payments\PaymentInformationService;
use App\Modules\Payments\SiteShiftModePolicy;
use App\Modules\Sales\Resources\SaleResource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Core\StockCounts\StockCountTestCase;

class PaymentsBoundaryTest extends StockCountTestCase
{
    public function test_unified_services_keep_legacy_stock_sale_customer_and_close_money_unknown(): void
    {
        $this->assertTrue(Schema::hasTable('customer_site_accounts'));
        $this->assertInstanceOf(PaymentInformationService::class, app(PaymentInformation::class));
        $this->assertInstanceOf(NativeCustomerFinancialInitialization::class, app(CustomerFinancialInitialization::class));
        $this->assertInstanceOf(SiteShiftModePolicy::class, app(ShiftModePolicy::class));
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
        $this->assertTrue($info['module_available']);
        $this->assertSame('NOT_INITIALIZED', $info['initialization_status']);
        $this->assertSame(0, DB::table('receivable_entries')->count());
        $this->assertSame(0, DB::table('cash_events')->count());
    }
}
