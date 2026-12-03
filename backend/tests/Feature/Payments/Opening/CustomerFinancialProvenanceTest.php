<?php

namespace Tests\Feature\Payments\Opening;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\CustomerFinancialProvenance;
use App\Models\CustomerSiteAccount;
use App\Models\Permission;
use App\Models\ReceivableCutoverBatch;
use App\Models\ReceivableEntry;
use App\Models\Sale;
use App\Models\Site;
use App\Models\SitePaymentSetting;
use App\Modules\Catalog\CatalogKind;
use App\Modules\Catalog\SaveCatalogEntry;
use App\Modules\Payments\PaymentInformationService;
use App\Modules\Payments\SiteShiftModePolicy;
use App\Modules\Receivables\Actions\PostOpeningReceivable;
use App\Modules\Receivables\Queries\ReconcileReceivablesQuery;
use App\Support\Clock\Clock;
use DateTimeImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Support\Legacy\LegacyPaymentInformation;
use Tests\Unit\Shared\FrozenClock;

class CustomerFinancialProvenanceTest extends OpeningTestCase
{
    public function test_cn26_stock_only_sales_before_and_after_proposed_cutoff_stay_unknown_without_debt_backfill(): void
    {
        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-02T08:00:00Z')));
        $batch = ReceivableCutoverBatch::query()->create(['site_id' => $this->site->id, 'code' => 'PREPARING-GAP', 'state' => 'PREPARING',
            'version' => 1, 'proposed_cutoff_at' => '2026-12-02T09:00:00Z', 'source_note' => 'Mốc dự kiến, sổ cũ còn vận hành', 'created_by' => $this->actor->id]);
        SitePaymentSetting::query()->create(['site_id' => $this->site->id, 'cutover_batch_id' => $batch->id, 'enabled' => false, 'version' => 1]);
        $old = $this->nativeCustomer('BEFORE-PROPOSED');
        $this->stock(['8', '30']);
        $this->postSale($this->confirmed([...$this->input('1', '100'), 'sale_kind' => 'WHOLESALE', 'customer_id' => $old->id]), 'sale-before-proposed');
        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-02T10:00:00Z')));
        $new = $this->nativeCustomer('AFTER-PROPOSED');
        $this->postSale($this->confirmed([...$this->input('1', '100'), 'sale_kind' => 'WHOLESALE', 'customer_id' => $new->id]), 'sale-after-proposed');
        $this->assertSame(2, Sale::count());
        foreach (Sale::query()->get() as $sale) {
            $this->assertSame('UNKNOWN_PRE_CUTOVER', app(PaymentInformationService::class)->saleStatus($sale));
            $this->assertSame('UNKNOWN_PRE_CUTOVER', app(LegacyPaymentInformation::class)->saleStatus($sale));
        }
        $this->assertSame(['NOT_INITIALIZED'], CustomerSiteAccount::query()->pluck('initialization_status')->unique()->values()->all());
        $this->assertSame(0, ReceivableEntry::count());
        $this->assertSame([], app(ReconcileReceivablesQuery::class)->read());
    }

    public function test_active_native_create_observes_epoch_and_atomically_initializes_zero_without_opening_entry(): void
    {
        $this->active();
        $customer = $this->nativeCustomer();
        $proof = CustomerFinancialProvenance::query()->sole();
        $account = CustomerSiteAccount::query()->sole();
        $this->assertSame($customer->id, $proof->customer_id);
        $this->assertSame('ACTIVE', $proof->observed_financial_state);
        $this->assertSame('NATIVE_NEW', $proof->origin);
        $this->assertSame($this->batch->activation_epoch_id, $proof->activation_epoch_id);
        $this->assertSame($proof->id, $account->native_provenance_id);
        $this->assertSame($proof->activation_epoch_id, $account->native_activation_epoch_id);
        $this->assertSame('READY', $account->initialization_status);
        $this->assertSame('NEW_CUSTOMER_ZERO', $account->initialization_origin);
        $this->assertSame('0', $account->last_sequence);
        $this->assertSame('0', $account->balance);
        $this->assertNull($account->opening_receivable_id);
        $this->assertSame(0, ReceivableEntry::count());
        $this->assertSame(1, AuditLog::query()->where('action', 'payments.customer.provenance.recorded')->where('document_id', $account->id)->count());
        $this->assertSame([], app(ReconcileReceivablesQuery::class)->read());
    }

    public function test_preparing_create_does_not_become_ready_after_activation_or_customer_update(): void
    {
        $this->frozen();
        $preparing = ReceivableCutoverBatch::query()->create(['site_id' => $this->site->id, 'code' => 'PREPARING-OTHER', 'state' => 'PREPARING',
            'version' => 1, 'proposed_cutoff_at' => '2026-11-01T00:00:00Z', 'source_note' => 'Chưa xác minh sổ cũ', 'created_by' => $this->actor->id]);
        DB::table('site_payment_settings')->where('site_id', $this->site->id)->update(['cutover_batch_id' => $preparing->id]);
        $customer = $this->nativeCustomer('PREPARING-CUSTOMER');
        $proof = CustomerFinancialProvenance::query()->sole();
        $this->assertSame('PREPARING', $proof->observed_financial_state);
        $this->assertNull($proof->activation_epoch_id);
        DB::table('site_payment_settings')->where('site_id', $this->site->id)->update(['cutover_batch_id' => $this->batch->id]);
        $this->activateFixture();
        app(SaveCatalogEntry::class)->handle($this->actor, CatalogKind::Customers,
            ['code' => $customer->code, 'name' => 'Tên mới', 'type' => 'WHOLESALE', 'version' => $customer->version], 'customer-update', $customer->id, $this->site->id);
        $account = CustomerSiteAccount::query()->sole();
        $this->assertSame('NOT_INITIALIZED', $account->initialization_status);
        $this->assertNull(app(PaymentInformationService::class)->account($this->actor, $customer->id, $this->site->id)['balance']);
        $this->assertSame($proof->getRawOriginal(), $proof->fresh()->getRawOriginal());
        $this->assertSame(0, ReceivableEntry::count());
    }

    public function test_frozen_create_requires_explicit_opening_even_for_zero(): void
    {
        $this->frozen();
        $customer = $this->nativeCustomer('FROZEN-CUSTOMER');
        $this->assertSame('NOT_INITIALIZED', CustomerSiteAccount::query()->sole()->initialization_status);
        $result = app(PostOpeningReceivable::class)->handle($this->actor, 'frozen-zero', $this->openingInput('0', $customer));
        $this->assertSame('0', $result['balance']);
        $this->assertSame('1', $result['last_sequence']);
        $this->assertSame('LEGACY_OPENING', CustomerSiteAccount::query()->sole()->initialization_origin);
        $this->assertSame(1, ReceivableEntry::count());
        $this->assertSame([], app(ReconcileReceivablesQuery::class)->read());
    }

    public function test_global_create_and_unobserved_other_site_never_inherit_active_zero(): void
    {
        $this->active();
        $global = $this->nativeCustomer('GLOBAL-CUSTOMER', global: true);
        $this->assertSame(0, CustomerFinancialProvenance::query()->where('customer_id', $global->id)->count());
        $this->assertSame(0, CustomerSiteAccount::query()->where('customer_id', $global->id)->count());
        $native = $this->nativeCustomer('NATIVE-AT-A');
        $other = Site::factory()->create();
        $this->actor->sites()->attach($other);
        $this->assertNull(app(PaymentInformationService::class)->account($this->actor, $native->id, $other->id)['balance']);
        $this->assertSame(1, CustomerSiteAccount::query()->where('customer_id', $native->id)->count());
        $this->assertSame(0, ReceivableEntry::count());
    }

    public function test_active_metadata_with_unreleased_runtime_does_not_create_ready_zero(): void
    {
        $this->active();
        config(['payments.enabled' => false]);
        $this->nativeCustomer();
        $this->assertSame('NOT_INITIALIZED', CustomerSiteAccount::query()->sole()->initialization_status);
        $proof = CustomerFinancialProvenance::query()->sole();
        $this->assertSame('NONE', $proof->observed_financial_state);
        $this->assertNull($proof->cutover_batch_id);
        $this->assertNull($proof->activation_epoch_id);
        $this->assertSame(0, ReceivableEntry::count());
        $this->domain('PAYMENTS_NOT_ENABLED', fn () => DB::transaction(fn () => app(SiteShiftModePolicy::class)->modeForLockedSite($this->site)));
    }

    public function test_native_creation_fault_rolls_back_customer_proof_account_and_request_together(): void
    {
        $this->active();
        $fail = true;
        CustomerSiteAccount::creating(function () use (&$fail): void {
            if ($fail) {
                throw new RuntimeException('Injected native account fault');
            }
        });
        try {
            $this->nativeCustomer('FAULT-NATIVE');
            $this->fail('Expected native account fault');
        } catch (RuntimeException $error) {
            $this->assertSame('Injected native account fault', $error->getMessage());
            $this->assertSame(0, Customer::query()->where('code', 'FAULT-NATIVE')->count());
            $this->assertSame(0, CustomerFinancialProvenance::count());
            $this->assertSame(0, CustomerSiteAccount::count());
        } finally {
            $fail = false;
        }
        $this->nativeCustomer('FAULT-NATIVE');
        $this->assertSame(1, CustomerFinancialProvenance::count());
        $this->assertSame(1, CustomerSiteAccount::count());
        // A second real connection commits revocation precisely after the creation
        // command obtains Site, so the post-wait authorization must see it.
        config(['database.connections.acl_revoker' => DB::connection()->getConfig()]);
        $revoker = DB::connection('acl_revoker');
        $roleId = $this->actor->roles()->sole()->id;
        $permissionIds = Permission::query()->whereIn('code', ['customers.manage', 'customers.create'])->pluck('id')->all();
        $watch = true;
        DB::listen(function (QueryExecuted $query) use (&$watch, $revoker, $roleId, $permissionIds): void {
            if ($watch && str_contains(strtolower($query->sql), '`sites`') && str_contains(strtolower($query->sql), 'for update')) {
                $watch = false;
                $revoker->table('role_permission')->where('role_id', $roleId)->whereIn('permission_id', $permissionIds)->delete();
            }
        });
        try {
            $this->nativeCustomer('REVOKED-AFTER-SITE-WAIT');
            $this->fail('Expected post-lock current creation authorization');
        } catch (AuthorizationException) {
            $this->assertFalse($watch);
            $this->assertSame(0, Customer::query()->where('code', 'REVOKED-AFTER-SITE-WAIT')->count());
            $this->assertSame(1, CustomerFinancialProvenance::count());
            $this->assertSame(1, CustomerSiteAccount::count());
        } finally {
            $watch = false;
            DB::disconnect('acl_revoker');
        }
    }

    public function test_full_shift_mode_blocks_frozen_then_selects_cash_only_for_released_active_epoch(): void
    {
        $this->frozen();
        $this->domain('PAYMENTS_LEGACY_FROZEN', fn () => DB::transaction(fn () => app(SiteShiftModePolicy::class)->modeForLockedSite($this->site)));
        $this->activateFixture();
        $this->assertSame('STOCK_AND_CASH', DB::transaction(fn () => app(SiteShiftModePolicy::class)->modeForLockedSite($this->site)));
    }
}
