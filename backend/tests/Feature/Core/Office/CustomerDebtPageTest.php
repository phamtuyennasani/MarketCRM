<?php

declare(strict_types=1);

namespace Tests\Feature\Core\Office;

use App\Models\BusinessPeriod;
use App\Models\CashSession;
use App\Models\Customer;
use App\Models\CustomerSiteAccount;
use App\Models\OpeningReceivable;
use App\Models\Permission;
use App\Models\ReceivableCutoverBatch;
use App\Models\Role;
use App\Models\Sale;
use App\Models\ShiftCloseSnapshot;
use App\Models\Site;
use App\Models\SitePaymentSetting;
use App\Models\User;
use App\Modules\Catalog\CatalogKind;
use App\Modules\Catalog\SaveCatalogEntry;
use App\Modules\Payments\Actions\CollectDebt;
use App\Modules\Payments\Cutover\Actions\ActivateCutover;
use App\Modules\Payments\Cutover\Actions\FreezeLegacy;
use App\Modules\Payments\Cutover\Actions\PrepareCutover;
use App\Modules\Receivables\Actions\PostReceivableAdjustment;
use App\Modules\Sales\Actions\PreviewSaleReturn;
use App\Modules\Sales\Actions\ReceiveSaleReturn;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use App\Modules\Shifts\Actions\OpenShift;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Payments\Checkout\CheckoutCommandTestCase;

/** Financial writers build native fixtures only; ST006 exposes customer/debt reads and CSV. */
final class CustomerDebtPageTest extends CheckoutCommandTestCase
{
    private const AMOUNTS = ['opening_amount', 'purchase_amount', 'paid_at_sale_amount', 'collection_amount', 'return_adjustment_amount', 'current_debt'];

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->withoutVite();
        $this->customer->update(['code' => 'CUS-01', 'name' => 'Chị Lan', 'phone' => '+84901111111', 'type' => 'WHOLESALE',
            'address' => 'Địa chỉ không thuộc màn tổng hợp', 'notes' => 'Ghi chú riêng không thuộc màn tổng hợp']);
    }

    public function test_shared_wholesale_metadata_has_independent_admission_and_financial_facts_require_both_permissions(): void
    {
        Customer::factory()->create(['code' => 'CUS-02', 'type' => 'WHOLESALE', 'is_active' => false]);
        Customer::factory()->create(['code' => 'CUS-RETAIL', 'name' => 'Khách lẻ không thuộc danh sách', 'type' => 'RETAIL']);
        $this->get('/crm/customers')->assertRedirect('/login');
        $this->actingAs($this->reader(['customers.manage'], []), 'web');
        $manager = $this->data();
        $this->assertTrue($manager['capabilities']['manage']);
        $this->assertFalse($manager['scope']['financial']);
        $this->assertSame([], $manager['scope']['site_ids']);
        $this->assertSame(2, $manager['customers']['pagination']['total']);
        $this->assertSame($this->customer->id, $manager['selected_customer_id']);
        foreach (['current_debt', 'deferred_purchases', 'repayment_and_returns'] as $key) {
            $this->assertFalse($manager['summary'][$key]['available']);
            $this->assertNull($manager['summary'][$key]['amount']);
        }
        $this->assertSame(['available' => false, 'count' => null], array_intersect_key($manager['summary']['credit_warnings'], array_flip(['available', 'count'])));
        foreach ($manager['customers']['rows'] as $row) {
            $this->assertFalse($row['debt_available']);
            $this->assertNull($row['current_debt']);
            $this->assertNull($row['credit_limit']);
            $this->assertNull($row['credit_usage_pct']);
            $this->assertSame([], $row['site_labels']);
        }
        $this->assertSame(array_fill(0, 6, null), array_map(fn ($key) => $manager['profile']['total'][$key], self::AMOUNTS));
        $serialized = json_encode($manager, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        foreach (['Địa chỉ không thuộc màn tổng hợp', 'Ghi chú riêng không thuộc màn tổng hợp', 'Khách lẻ không thuộc danh sách', '"_export_rows"', '"_access_scope"', '"address"', '"notes"'] as $private) {
            $this->assertStringNotContainsString($private, $serialized);
        }
        $this->get('/crm/customers')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('Crm/CustomerDebt', false)->etc());
        foreach ([['customers.view'], ['customers.manage', 'payments.view']] as $permissions) {
            $this->actingAs($this->reader($permissions), 'web');
            $read = $this->data();
            $this->assertFalse($read['scope']['financial']);
            $this->assertNull($read['summary']['current_debt']['amount']);
            $this->assertSame(2, $read['customers']['pagination']['total']);
            $this->assertSame([], $read['customers']['rows'][0]['site_labels']);
        }
        $this->actingAs($this->reader(['payments.view']), 'web');
        $this->getJson('/crm/customers/data')->assertForbidden();
        $this->actingAs($this->reader(['customers.view'], []), 'web');
        $this->getJson('/crm/customers/data')->assertForbidden();
    }

    public function test_native_ledger_sources_reconcile_signed_profile_amounts_and_distinguish_known_zero_from_unknown_sites(): void
    {
        $zero = $this->financialFixture();
        $this->actingAs($this->actor, 'web');
        $before = $this->rowDigests();
        $data = $this->data(['customer_id' => $this->customer->id]);
        $this->assertSame('PROVEN_RECEIVABLE_PREFIX_AT_AS_OF', $data['basis']);
        $this->assertTrue($data['scope']['financial']);
        $this->assertTrue($data['period']['available']);
        $this->assertSame(['1000000', '600000', '450000', '-600000', '-10000', '540000'], array_map(fn ($key) => $data['profile']['total'][$key], self::AMOUNTS));
        $this->assertSame('540000', $data['summary']['current_debt']['amount']);
        $this->assertSame(['150000', 1], [$data['summary']['deferred_purchases']['amount'], $data['summary']['deferred_purchases']['purchase_count']]);
        $this->assertSame(['640000', '600000', '40000'], [$data['summary']['repayment_and_returns']['amount'],
            $data['summary']['repayment_and_returns']['collection_amount'], $data['summary']['repayment_and_returns']['return_offset_amount']]);
        $zeroRow = collect($data['customers']['rows'])->where('id', $zero->id)->sole();
        $this->assertTrue($zeroRow['debt_available']);
        $this->assertSame('0', $zeroRow['current_debt']);
        $this->assertNull($zeroRow['credit_limit']);
        $this->assertNull($zeroRow['credit_usage_pct']);
        $this->assertNull($data['summary']['credit_warnings']['count']);
        $this->assertSame($before, $this->rowDigests());

        $unknown = $this->globalCustomer('CUS-03', 'Khách chưa đối chiếu');
        $unknownCount = CustomerSiteAccount::query()->where('customer_id', $unknown->id)->count();
        $partial = $this->data(['customer_id' => $this->customer->id]);
        $this->assertFalse($partial['summary']['current_debt']['available']);
        $this->assertNull($partial['summary']['current_debt']['amount']);
        $this->assertSame('540000', $partial['profile']['total']['current_debt']);
        $unknownRow = collect($partial['customers']['rows'])->where('id', $unknown->id)->sole();
        $this->assertFalse($unknownRow['debt_available']);
        $this->assertNull($unknownRow['current_debt']);
        $this->assertSame($unknownCount, CustomerSiteAccount::query()->where('customer_id', $unknown->id)->count());

        $other = Site::factory()->create(['name' => 'Sạp chưa có tài khoản của khách']);
        $this->actor->sites()->attach($other);
        $multi = $this->data(['customer_id' => $this->customer->id]);
        $this->assertSame(3, $multi['customers']['pagination']['total']); // customer grain, never customer × site.
        $this->assertCount(2, $multi['profile']['rows']);
        $this->assertNull($multi['profile']['total']['current_debt']);
        $sites = collect($multi['profile']['rows'])->keyBy('site_id');
        $this->assertSame('540000', $sites[$this->site->id]['current_debt']);
        $this->assertNull($sites[$other->id]['current_debt']);
        $this->assertNull($sites[$other->id]['account_id']);
        $this->assertFalse($sites[$other->id]['available']);
        $this->assertSame('540000', $this->data(['site_id' => $this->site->id, 'customer_id' => $this->customer->id])['profile']['total']['current_debt']);
    }

    public function test_literal_customer_search_three_row_pagination_and_current_page_selection_keep_whole_catalog_kpis(): void
    {
        $this->otherCustomers();
        $this->actingAs($this->actor, 'web');
        $all = $this->data();
        $this->assertSame(['page' => 1, 'last_page' => 2, 'total' => 6, 'per_page' => 3], $all['customers']['pagination']);
        $this->assertSame(['CUS-01', 'CUS-02', 'CUS-03'], array_column($all['customers']['rows'], 'code'));
        $second = $this->data(['page' => 2, 'customer_id' => $this->customer->id]);
        $this->assertSame(1, $second['customers']['pagination']['page']);
        $this->assertSame(['CUS-01', 'CUS-02', 'CUS-03'], array_column($second['customers']['rows'], 'code'));
        $this->assertSame($this->customer->id, $second['selected_customer_id']);
        $this->assertSame($second['selected_customer_id'], $second['profile']['customer']['id']);
        $this->assertSame($all['source_fingerprint'], $second['source_fingerprint']);
        $selected = $this->data(['customer_id' => $all['customers']['rows'][1]['id']]);
        $this->assertSame($all['customers']['rows'][1]['id'], $selected['selected_customer_id']);
        $this->assertSame($all['source_fingerprint'], $selected['source_fingerprint']);
        foreach ([['search' => '%'], ['search' => '_'], ['search' => '912345'], ['search' => 'Khách 1'], ['search' => 'khong-co-ket-qua']] as $filters) {
            $this->assertSame($all['summary'], $this->data($filters)['summary']);
        }
        $this->assertSame(['CUS-03'], array_column($this->data(['search' => '%'])['customers']['rows'], 'code'));
        $this->assertSame(['CUS-04'], array_column($this->data(['search' => '_'])['customers']['rows'], 'code'));
        $this->assertSame(['CUS-02'], array_column($this->data(['search' => '912345'])['customers']['rows'], 'code'));
        $this->assertSame(['CUS-05'], array_column($this->data(['search' => 'Khách 1'])['customers']['rows'], 'code'));
        $empty = $this->data(['search' => 'khong-co-ket-qua']);
        $this->assertSame([], $empty['customers']['rows']);
        $this->assertNull($empty['selected_customer_id']);
        $this->assertNull($empty['profile']['customer']);
        $this->assertSame([], $empty['profile']['rows']);
        foreach (['page=0', 'page=1.5', 'customer_id=bad', 'site_id=bad', 'search%5B%5D=bad', 'active=1'] as $query) {
            $this->getJson('/crm/customers/data?'.$query)->assertUnprocessable();
        }
        $hidden = Site::factory()->create(['name' => 'Sạp ngoài phân quyền']);
        $this->getJson('/crm/customers/data?site_id='.$hidden->id)->assertNotFound();
        $this->getJson('/crm/customers/sites?search='.rawurlencode($hidden->name).'&per_page=20')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/crm/customers/sites?per_page=21')->assertUnprocessable();
        $options = $this->getJson('/crm/customers/sites')->assertOk()->json('data');
        $this->assertSame([$this->site->id], array_column($options, 'id'));
        $this->getJson('/crm/customers/data?customer_id='.(string) Str::uuid())->assertNotFound();
    }

    public function test_snapshot_keeps_native_collection_coherent_and_missing_or_unrelated_periods_mask_flows_without_erasing_debt(): void
    {
        $this->financialFixture();
        $collection = $this->confirmCollection($this->collectionInput('10000'));
        $changed = false;
        DB::listen(function (QueryExecuted $event) use ($collection, &$changed): void {
            if (! $changed && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `customers`')) {
                $changed = true;
                app(CollectDebt::class)->handle($this->actor, 'customer-snapshot-collection', $collection);
            }
        });
        $this->actingAs($this->actor, 'web');
        $old = $this->data(['customer_id' => $this->customer->id]);
        $this->assertTrue($changed);
        $this->assertSame('540000', $old['summary']['current_debt']['amount']);
        $this->assertSame('540000', $old['profile']['total']['current_debt']);
        $new = $this->data(['customer_id' => $this->customer->id]);
        $this->assertSame('530000', $new['summary']['current_debt']['amount']);
        $this->assertSame('-610000', $new['profile']['total']['collection_amount']);
        $this->assertNotSame($old['source_fingerprint'], $new['source_fingerprint']);

        // Controlled calendar metadata corruption exercises recovery reads, never financial writers.
        $active = BusinessPeriod::query()->where('status', 'ACTIVE')->sole();
        $active->update(['status' => 'CLOSED']);
        $none = $this->data(['customer_id' => $this->customer->id]);
        $this->assertFalse($none['period']['available']);
        $this->assertSame('530000', $none['summary']['current_debt']['amount']);
        $this->assertTrue($none['profile']['total']['available']);
        $this->assertFalse($none['profile']['total']['flows_available']);
        $this->assertNull($none['summary']['deferred_purchases']['amount']);
        $this->assertNull($none['summary']['repayment_and_returns']['amount']);
        foreach (array_slice(self::AMOUNTS, 0, 5) as $field) {
            $this->assertNull($none['profile']['total'][$field]);
        }
        // The schema's unique generated active_slot forbids two ACTIVE rows; do not bypass it.
        $unrelated = BusinessPeriod::factory()->create(['status' => 'ACTIVE', 'code' => 'UNRELATED-PERIOD',
            'label' => 'Kỳ riêng không thuộc sạp đang chọn', 'start_date' => '2026-12-10', 'end_date' => '2026-12-11']);
        $outside = $this->data(['customer_id' => $this->customer->id]);
        $this->assertFalse($outside['period']['available']);
        $this->assertNull($outside['period']['id']);
        $this->assertNull($outside['period']['label']);
        $this->assertSame('530000', $outside['profile']['total']['current_debt']);
        $this->assertFalse($outside['profile']['total']['flows_available']);
        $this->assertStringNotContainsString($unrelated->id, json_encode($outside, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString($unrelated->label, json_encode($outside, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    public function test_live_financial_grants_and_identity_are_rechecked_and_corrupt_native_sources_fail_without_leaking_to_metadata_readers(): void
    {
        $this->financialFixture();
        $reader = $this->reader(['customers.view', 'payments.view']);
        $role = $reader->roles()->sole();
        $revoked = false;
        DB::listen(function (QueryExecuted $event) use ($role, &$revoked): void {
            if (! $revoked && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `customers`')) {
                $revoked = true;
                $role->permissions()->detach(Permission::query()->where('code', 'payments.view')->value('id'));
            }
        });
        $this->actingAs($reader, 'web');
        $response = $this->getJson('/crm/customers/data')->assertForbidden();
        $this->assertTrue($revoked);
        $this->assertStringNotContainsString('540000', $response->getContent());
        $masked = $this->data();
        $this->assertFalse($masked['scope']['financial']);
        $this->assertNull($masked['summary']['current_debt']['amount']);
        $this->assertSame([], $masked['customers']['rows'][0]['site_labels']);
        $reader->sites()->detach();
        $this->getJson('/crm/customers/data')->assertForbidden();
        $manager = $this->reader(['customers.manage'], []);
        $disabled = false;
        DB::listen(function (QueryExecuted $event) use ($manager, &$disabled): void {
            if (! $disabled && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `customers`')) {
                $disabled = true;
                DB::table('users')->where('id', $manager->id)->update(['is_active' => false]);
            }
        });
        $this->actingAs($manager, 'web')->getJson('/crm/customers/data')->assertForbidden();
        $this->assertTrue($disabled);

        OpeningReceivable::query()->where('customer_id', $this->customer->id)->update(['opening_amount' => '999999']);
        $this->actingAs($this->actor, 'web')->getJson('/crm/customers/data')->assertConflict()->assertJsonPath('code', 'CUSTOMER_DEBT_SOURCE_INCONSISTENT');
        $this->actingAs($this->reader(['customers.manage'], []), 'web');
        $this->assertNull($this->data()['summary']['current_debt']['amount']);
    }

    public function test_csv_exports_the_full_filtered_catalog_with_unknown_masks_safe_cells_stale_rejection_and_no_business_writes(): void
    {
        $this->financialFixture();
        $this->otherCustomers();
        $this->actingAs($this->actor, 'web');
        $data = $this->data(['page' => 2]);
        $this->assertCount(3, $data['customers']['rows']);
        $query = [...$data['filters'], 'expected_source_fingerprint' => $data['source_fingerprint']];
        $before = $this->rowDigests();
        $response = $this->get('/crm/customers/export?'.http_build_query($query))->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')->assertHeader('X-Content-Type-Options', 'nosniff');
        $csv = $response->getContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString($data['source_fingerprint'], $csv);
        $this->assertStringContainsString("'=SUM(1,2)", $csv);
        $rows = $this->csvRows($csv);
        $this->assertSame(['CUS-01', 'CUS-02', 'CUS-03', 'CUS-04', 'CUS-05', 'CUS-06'], array_column($rows, 0));
        $this->assertSame(['540000', '0', 'Không đủ dữ liệu hoặc quyền'], [$rows[0][4], $rows[1][4], $rows[2][4]]);
        $this->assertSame('Chưa có nguồn hạn mức tín dụng', $rows[0][5]);
        $this->assertSame($before, $this->rowDigests());
        $filtered = $this->data(['search' => '%']);
        $only = $this->get('/crm/customers/export?'.http_build_query([...$filtered['filters'], 'expected_source_fingerprint' => $filtered['source_fingerprint']]))->assertOk()->getContent();
        $this->assertSame(['CUS-03'], array_column($this->csvRows($only), 0));
        $reader = $this->reader(['customers.view']);
        $this->actingAs($reader, 'web');
        $metadata = $this->data();
        $maskedQuery = [...$metadata['filters'], 'expected_source_fingerprint' => $metadata['source_fingerprint']];
        $maskedCsv = $this->get('/crm/customers/export?'.http_build_query($maskedQuery))->assertOk()->getContent();
        $this->assertStringNotContainsString('540000', $maskedCsv);
        $this->assertTrue(collect($this->csvRows($maskedCsv))->every(fn ($row) => $row[3] === '' && $row[4] === 'Không đủ dữ liệu hoặc quyền'));
        $reader->sites()->detach();
        $this->getJson('/crm/customers/export?'.http_build_query($maskedQuery))->assertForbidden();
        $this->actingAs($this->actor, 'web');
        $this->collect('1', 'customer-csv-source-changed');
        $this->getJson('/crm/customers/export?'.http_build_query($query))->assertConflict()->assertJsonPath('code', 'CUSTOMER_DEBT_SOURCE_CHANGED');
        $this->getJson('/crm/customers/export')->assertUnprocessable();
        $this->getJson('/crm/customers/export?expected_source_fingerprint=bad')->assertUnprocessable();
    }

    /** @return Customer A proven new-customer zero at the observed active site. */
    private function financialFixture(): Customer
    {
        $this->prepareCheckout('1000000');
        $sale = Sale::query()->findOrFail($this->checkout('250000', 'customer-credit-sale')['document_id']);
        $this->postSale($this->confirmCheckout($this->checkoutInput('600000', 'WHOLESALE', '5', '40000')), 'customer-checkout-collection');
        $this->collect('200000', 'customer-standalone-collection');
        $item = $sale->items()->orderBy('line_no')->firstOrFail();
        $return = ['site_id' => $this->site->id, 'expected_shift_id' => $this->shift, 'reason' => 'Khách trả một kg hàng đã mua',
            'lines' => [['sale_item_id' => $item->id, 'qty' => '1', 'disposition' => 'SELLABLE']]];
        $preview = app(PreviewSaleReturn::class)->handle($this->actor, $sale->id, $return);
        app(ReceiveSaleReturn::class)->handle($this->actor, $sale->id, 'customer-return-offset', [...$return, 'preview_token' => $preview['preview_token']]);
        $account = $this->account();
        app(PostReceivableAdjustment::class)->handle($this->actor, 'customer-signed-adjustment', ['site_id' => $this->site->id,
            'account_id' => $account->id, 'version' => $account->version, 'expected_shift_id' => $this->shift,
            'code' => 'CUSTOMER-ADJUSTMENT', 'signed_amount' => '30000', 'reason' => 'Điều chỉnh đã được đối chiếu', 'source_reference' => 'Biên bản điều chỉnh công nợ']);
        $saved = app(SaveCatalogEntry::class)->handle($this->actor, CatalogKind::Customers,
            ['code' => 'CUS-02', 'name' => 'Khách mới số dư đã xác minh bằng không', 'phone' => '+84912345678', 'type' => 'WHOLESALE'],
            'customer-native-zero', siteId: $this->site->id);

        return Customer::query()->findOrFail($saved['document_id']);
    }

    /** Public native cutover commands replace OpeningTestCase's metadata-only setup. */
    protected function frozen(): void
    {
        $this->stock(['8', '30']);
        $prepared = app(PrepareCutover::class)->handle($this->actor, 'customer-cutover-prepare', ['site_id' => $this->site->id,
            'code' => 'CUSTOMER-CUTOVER', 'proposed_cutoff_at' => '2026-12-02T09:00:00.000001Z', 'source_note' => 'Đối chiếu số dư cũ trước chuyển sổ']);
        $this->batch = ReceivableCutoverBatch::query()->findOrFail($prepared['document_id']);
        $this->closeCount($this->approveCount($this->saveCount($this->beginCount())));
        $snapshot = ShiftCloseSnapshot::query()->where('shift_id', $this->shift)->sole();
        app(FreezeLegacy::class)->handle($this->actor, 'customer-cutover-freeze', ['site_id' => $this->site->id,
            'cutover_batch_id' => $this->batch->id, 'expected_batch_version' => $this->batch->version,
            'expected_setting_version' => SitePaymentSetting::query()->whereKey($this->site->id)->sole()->version,
            'legacy_shift_id' => $snapshot->shift_id, 'legacy_close_snapshot_id' => $snapshot->id, 'expected_basis_fingerprint' => $snapshot->snapshot_fingerprint]);
        $this->batch->refresh();
    }

    protected function activateFixture(): void
    {
        $period = app(CreateBusinessPeriod::class)->handle($this->actor, 'customer-financial-period', ['start_date' => '2026-12-03', 'end_date' => '2026-12-04']);
        app(ActivateBusinessPeriod::class)->handle($this->actor, 'customer-financial-activate', ['business_period_id' => $period['document_id'], 'version' => 1]);
        app(ActivateCutover::class)->handle($this->actor, 'customer-cutover-activate', ['site_id' => $this->site->id,
            'cutover_batch_id' => $this->batch->id, 'expected_batch_version' => $this->batch->version,
            'expected_setting_version' => SitePaymentSetting::query()->whereKey($this->site->id)->sole()->version,
            'effective_business_period_id' => $period['document_id'], 'expected_basis_fingerprint' => $this->batch->legacy_basis_fingerprint]);
        $this->batch->refresh();
        config(['payments.enabled' => true]);
    }

    /** @param list<string> $sourceIds */
    protected function openCash(string $amount = '0', array $sourceIds = [], string $key = 'cash-open-one'): CashSession
    {
        $opened = app(OpenShift::class)->handle($this->actor, $key, ['site_id' => $this->site->id,
            'business_period_id' => $this->batch->effective_business_period_id,
            'opening' => ['opening_amount' => $amount, 'cash_source_ids' => $sourceIds]]);

        return CashSession::query()->findOrFail($opened['cash_session']['cash_session_id']);
    }

    private function otherCustomers(): void
    {
        if (! Customer::query()->where('code', 'CUS-02')->exists()) {
            $this->globalCustomer('CUS-02', 'Khách theo số điện thoại', '+84912345678');
        }
        foreach ([3 => '100% Lan', 4 => 'Lan_đỏ', 5 => 'LanXđỏ · Khách 1', 6 => '=SUM(1,2)'] as $number => $name) {
            $this->globalCustomer('CUS-0'.$number, $name);
        }
        Customer::factory()->create(['code' => 'CUS-RETAIL', 'name' => 'Khách lẻ không thuộc tổng hợp', 'type' => 'RETAIL']);
    }

    private function globalCustomer(string $code, string $name, ?string $phone = null): Customer
    {
        $saved = app(SaveCatalogEntry::class)->handle($this->actor, CatalogKind::Customers,
            ['code' => $code, 'name' => $name, 'phone' => $phone, 'type' => 'WHOLESALE'], 'customer-global-'.$code);

        return Customer::query()->findOrFail($saved['document_id']);
    }

    /** @param list<string> $permissions
     * @param  list<Site>|null  $sites
     */
    private function reader(array $permissions, ?array $sites = null): User
    {
        $role = Role::factory()->create();
        $role->permissions()->sync(Permission::query()->whereIn('code', $permissions)->pluck('id'));
        $reader = User::factory()->create();
        $reader->roles()->attach($role);
        $reader->sites()->attach(array_map(fn (Site $site) => $site->id, $sites ?? [$this->site]));

        return $reader;
    }

    /** @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    private function data(array $filters = []): array
    {
        return $this->getJson('/crm/customers/data?'.http_build_query($filters))->assertOk()->json();
    }

    /** @return list<list<string|null>> */
    private function csvRows(string $csv): array
    {
        $parsed = array_map(fn ($line) => str_getcsv($line, ',', '"', ''), explode("\r\n", substr($csv, 3)));
        $header = array_search('Mã khách', array_column($parsed, 0), true);
        $this->assertIsInt($header);
        $this->assertSame(['Mã khách', 'Khách sỉ', 'SĐT', 'Sạp trong phạm vi', 'Số dư hiện tại', 'Hạn mức', 'Trạng thái tài chính'], $parsed[$header]);

        return array_values(array_filter(array_slice($parsed, $header + 1), fn ($row) => count($row) === 7));
    }
}
