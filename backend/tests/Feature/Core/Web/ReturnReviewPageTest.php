<?php

declare(strict_types=1);

namespace Tests\Feature\Core\Web;

use App\Models\CashSession;
use App\Models\Customer;
use App\Models\PaymentReceipt;
use App\Models\Permission;
use App\Models\ReceivableCutoverBatch;
use App\Models\RefundObligation;
use App\Models\RequestResult;
use App\Models\ReturnFinancialResolution;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\ShiftCloseSnapshot;
use App\Models\Site;
use App\Models\SitePaymentSetting;
use App\Models\User;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\Cutover\Actions\ActivateCutover;
use App\Modules\Payments\Cutover\Actions\FreezeLegacy;
use App\Modules\Payments\Cutover\Actions\PrepareCutover;
use App\Modules\Payments\Refunds\Actions\PostRefundPayout;
use App\Modules\Payments\Refunds\Actions\RegisterReturnResolution;
use App\Modules\Payments\Refunds\Services\ReturnFinancialState;
use App\Modules\Sales\Actions\PreviewSaleReturn;
use App\Modules\Sales\Actions\ReceiveSaleReturn;
use App\Modules\Sales\Actions\VoidSale;
use App\Modules\Sales\Services\SaleCorrectionState;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use App\Modules\Shifts\Actions\OpenShift;
use App\Support\Clock\Clock;
use App\Support\Decimal\Quantity;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\Process\Process;
use Tests\Feature\Payments\Refunds\RefundsCommandTestCase;

/** ST014 is read-only. All business fixtures use native stock, cutover and money commands. */
final class ReturnReviewPageTest extends RefundsCommandTestCase
{
    private bool $withLegacyReturns = false;

    private ?Sale $legacySale = null;

    /** @var list<array<string,mixed>> */
    private array $legacyReturns = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(app(Clock::class)->now());
        Queue::fake();
        $this->withoutVite();
        $this->site->forceFill(['code' => 'ST014-A', 'name' => 'Sạp Cà rốt 100% Khu_A'])->save();
        $this->product->forceFill(['code' => 'ST014-P', 'name' => 'Cà rốt'])->save();
        $this->customer->forceFill(['code' => 'ZZ-ST014', 'name' => '=ST014 khách riêng'])->save();
    }

    public function test_union_read_admission_keeps_physical_and_financial_visibility_independent_and_site_scoped(): void
    {
        $fixture = $this->debtFirstFixture();
        $this->get('/crm/returns')->assertRedirect('/login');
        $this->getJson($this->dataUrl())->assertUnauthorized();
        $sales = $this->viewer(['sales.view']);
        $this->actingAs($sales, 'web');
        $before = $this->rowDigests();
        $this->get('/crm/returns')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('Crm/ReturnReview')->has('initialFilters'));
        $physical = $this->detail($fixture['resolution']->source_id);
        $this->assertTrue($physical['sales_available']);
        $this->assertFalse($physical['financial_available']);
        $this->assertNull($physical['financial']);
        $this->assertNull($physical['policy']);
        $this->assertSame('200000', $physical['return_value']);
        $this->assertNotEmpty($physical['lines']);
        $this->assertNotNull($physical['source']);
        $this->assertSame($before, $this->rowDigests());

        $this->actingAs($this->viewer(['payments.view']), 'web');
        $before = $this->rowDigests();
        $money = $this->detail($fixture['resolution']->id);
        $this->assertTrue($money['financial_available']);
        $this->assertFalse($money['sales_available']);
        $this->assertNull($money['source']);
        $this->assertNull($money['sale']);
        $this->assertNull($money['original_sale']);
        $this->assertNull($money['quantities']);
        $this->assertSame([], $money['lines']);
        $this->assertNull($money['customer']);
        $this->assertNull($money['financial']['D']);
        $this->assertNull($money['financial']['debt_after']);
        $this->assertSame(['200000', '150000', '50000'], [$money['financial']['R'], $money['financial']['C'], $money['financial']['F']]);
        $serialized = json_encode($money, JSON_THROW_ON_ERROR);
        foreach ([$this->customer->id, $this->customer->name, $fixture['sale']->id, $fixture['resolution']->source_id, $this->product->id] as $private) {
            $this->assertStringNotContainsString($private, $serialized);
        }
        $this->assertSame($before, $this->rowDigests());
        $other = Site::factory()->create(['name' => 'Sạp ngoài nguồn']);
        $this->actingAs($this->viewer(['sales.view', 'payments.view'], [$other]), 'web');
        $this->getJson($this->dataUrl())->assertOk()->assertJsonPath('records.pagination.total', 0);
        $this->getJson($this->dataUrl(['selected_id' => $fixture['resolution']->id]))->assertNotFound();
        $this->getJson($this->dataUrl(['site_id' => $this->site->id]))->assertNotFound();
        $this->actingAs($this->viewer(['customers.view']), 'web')->get('/crm/returns')->assertForbidden();
    }

    public function test_debt_first_history_stays_frozen_while_actual_payout_and_reservation_progress_independently(): void
    {
        $fixture = $this->debtFirstFixture();
        $resolution = $fixture['resolution'];
        $obligation = RefundObligation::query()->findOrFail($resolution->refund_obligation_id);
        $cashBefore = $this->checkoutSession->fresh()->posted_balance;
        $this->assertSame('250000', $cashBefore);
        $this->assertDatabaseCount('refund_payouts', 0);
        $intent = $this->createIntent($obligation, '30000', 'st014-intent', 'PRIVATE-ST014-DELIVERY');
        $this->actingAs($this->actor, 'web');
        $reserved = $this->detail($resolution->id);
        $this->assertSame(['0', '50000'], [$reserved['financial']['paid'], $reserved['financial']['remaining']]);
        $this->assertSame(['30000', '20000'], [$reserved['obligation']['reserved_amount'], $reserved['obligation']['available_amount']]);
        $this->assertSame([], $reserved['payouts']);
        $this->assertSame($cashBefore, $this->checkoutSession->fresh()->posted_balance);
        app(PostRefundPayout::class)->handle($this->actor, 'st014-payout', $this->confirmationInput($intent, '20000', true));
        $this->assertSame('230000', $this->checkoutSession->fresh()->posted_balance);
        $this->createIntent($obligation->fresh(), '10000', 'st014-reserved-only', 'NOT-PAID-ST014');
        $this->checkout('0', 'st014-later-credit');
        $this->collect('50000', 'st014-later-collection');
        $second = $this->postReturn($fixture['sale'], '2', 'st014-later-return');
        $this->assertSame('270000', $this->account()->balance);
        $this->actor->forceFill(['is_active' => false])->save();
        $this->actingAs($this->viewer(['sales.view', 'payments.view', 'customers.view', 'cash.view']), 'web');
        $before = $this->rowDigests();
        $history = $this->detail($resolution->id);
        $this->assertSame(['200000', '150000', '150000', '50000', '0', '20000', '30000'], array_map(fn ($key) => $history['financial'][$key], ['R', 'D', 'C', 'F', 'debt_after', 'paid', 'remaining']));
        $this->assertSame('PARTIALLY_PAID', $history['financial']['effective_status']);
        $this->assertSame(['10000', '20000'], [$history['obligation']['reserved_amount'], $history['obligation']['available_amount']]);
        $this->assertCount(1, $history['payouts']);
        $this->assertSame('20000', $history['payouts'][0]['amount']);
        $this->assertSame('5.000', $history['quantities']['source_received_qty']);
        $this->assertSame('5.000', $history['quantities']['sale_received_qty']);
        $this->assertNotEmpty($history['quantities']['basis']);
        $this->assertCount(2, $history['original_sale']['items']);
        $this->assertSame('PENDING_REVIEW', SaleReturn::query()->findOrFail($resolution->source_id)->financial_status);
        $zero = $this->detail($second['financial_resolution_id']);
        $this->assertSame(['80000', '80000', '0', '0', '0'], array_map(fn ($key) => $zero['financial'][$key], ['R', 'C', 'F', 'paid', 'remaining']));
        $this->assertNull($zero['obligation']);
        $this->assertSame($before, $this->rowDigests());
    }

    public function test_groups_distinguish_original_stock_only_legacy_debt_first_void_and_unrelated_receipt_corrections(): void
    {
        $fixture = $this->mixedFixture();
        $this->actingAs($this->actor, 'web');
        $all = $this->historyData();
        $this->assertSame(['all' => 5, 'legacy' => 2, 'void' => 1], $all['tabs']);
        $this->assertSame(5, $all['records']['pagination']['total']);
        $this->assertSame(3, $all['records']['pagination']['per_page']);
        $registered = $this->detail($fixture['legacy']->id);
        $this->assertSame('LEGACY_MANUAL_SPLIT', $registered['policy']);
        $this->assertSame('PENDING_REVIEW', $registered['financial']['effective_status']);
        foreach (['C', 'F', 'paid', 'remaining'] as $unknown) {
            $this->assertNull($registered['financial'][$unknown]);
        }
        $stockOnly = $this->detail($this->legacyReturns[1]['document_id']);
        $this->assertNull($stockOnly['financial']);
        $this->assertNotEmpty($stockOnly['lines']);
        $newCashOldSale = $this->detail($fixture['old_sale_df']->id);
        $this->assertSame('DEBT_FIRST', $newCashOldSale['policy']);
        $this->getJson($this->dataUrl(['group' => 'legacy', 'selected_id' => $fixture['old_sale_df']->id]))->assertNotFound();
        $void = $this->historyData(['group' => 'void']);
        $this->assertSame(1, $void['records']['pagination']['total']);
        $this->assertSame($fixture['void']->id, $void['detail']['id']);
        $this->assertSame('VOID', $void['detail']['kind']);
        $this->assertSame($fixture['void']->sale_id, $void['detail']['original_sale']['id']);
        $this->assertNotEmpty($void['detail']['original_sale']['items']);
        $this->assertSame($fixture['void']->id, $all['void_queue']['id']);
        $this->assertDatabaseCount('refund_payouts', 0);
        $this->assertSame(1, RefundObligation::query()->where('source_type', 'CORRECTION')->count());

        $this->actingAs($this->viewer(['sales.view']), 'web');
        $physical = $this->historyData();
        $this->assertSame(['all' => 5, 'legacy' => 2, 'void' => 0], $physical['tabs']);
        $this->assertNull($physical['void_queue']);
        $this->actingAs($this->viewer(['payments.view']), 'web');
        $financial = $this->historyData();
        $this->assertSame(['all' => 4, 'legacy' => 1, 'void' => 1], $financial['tabs']);
        $this->assertSame(4, $financial['records']['pagination']['total']);
    }

    public function test_customer_and_cash_grants_preserve_native_positive_visibility_without_a_sales_permission(): void
    {
        $fixture = $this->debtFirstFixture();
        $obligation = RefundObligation::query()->findOrFail($fixture['resolution']->refund_obligation_id);
        $intent = $this->createIntent($obligation, '30000', 'st014-permission-intent', 'PRIVATE-ST014-DELIVERY');
        app(PostRefundPayout::class)->handle($this->actor, 'st014-permission-payout', $this->confirmationInput($intent, '20000', true));
        $this->actingAs($this->viewer(['payments.view', 'customers.view']), 'web');
        $customer = $this->detail($fixture['resolution']->id);
        $this->assertFalse($customer['sales_available']);
        $this->assertTrue($customer['customer_available']);
        $this->assertSame($this->customer->id, $customer['customer']['id']);
        $this->assertSame($this->customer->name, $customer['customer']['name']);
        $this->assertSame(['150000', '0'], [$customer['financial']['D'], $customer['financial']['debt_after']]);
        $this->assertSame('PRIVATE-ST014-DELIVERY', $customer['payouts'][0]['delivery_reference']);
        $this->assertNull($customer['payouts'][0]['cash_context']);
        $this->assertNull($customer['sale']);
        $this->assertSame([], $customer['lines']);
        $this->actingAs($this->viewer(['payments.view', 'cash.view']), 'web');
        $cash = $this->detail($fixture['resolution']->id);
        $this->assertFalse($cash['sales_available']);
        $this->assertTrue($cash['cash_available']);
        $this->assertSame($this->checkoutSession->id, $cash['payouts'][0]['cash_context']['cash_session_id']);
        $this->assertSame($this->shift, $cash['payouts'][0]['cash_context']['shift_id']);
        $this->assertNotEmpty($cash['payouts'][0]['cash_context']['cash_event_id']);
        $this->assertNull($cash['customer']);
        $this->assertNull($cash['financial']['D']);
        $this->assertNull($cash['payouts'][0]['delivery_reference']);
        $this->actingAs($this->viewer(['payments.view', 'customers.manage']), 'web');
        $manageOnly = $this->detail($fixture['resolution']->id);
        $this->assertFalse($manageOnly['customer_available']);
        $this->assertNull($manageOnly['customer']);
        $this->assertNull($manageOnly['financial']['D']);
        $this->assertNull($manageOnly['customer_ledger_url']);
    }

    public function test_filters_and_selection_are_server_driven_and_customer_profile_links_preserve_exact_record_and_site_scope(): void
    {
        $fixture = $this->debtFirstFixture();
        foreach (['AA-01', 'AA-02', 'AA-03'] as $code) {
            Customer::factory()->create(['code' => $code, 'type' => 'WHOLESALE']);
        }
        $this->actingAs($this->actor, 'web');
        $case = $this->detail($fixture['resolution']->id);
        $this->assertIsString($case['customer_ledger_url']);
        $this->assertSame('/crm/customers/'.$this->customer->id, parse_url($case['customer_ledger_url'], PHP_URL_PATH));
        parse_str((string) parse_url($case['customer_ledger_url'], PHP_URL_QUERY), $params);
        $this->assertSame($this->site->id, $params['site_id']);
        $this->get($case['customer_ledger_url'])->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Crm/CustomerProfile')->where('initialFilters.customer_id', $this->customer->id)
            ->where('initialFilters.site_id', $this->site->id));
        $params['customer_id'] = $this->customer->id;
        $this->getJson('/crm/customers/profile-data?'.http_build_query($params))->assertOk()
            ->assertJsonPath('customer.id', $this->customer->id)->assertJsonPath('customer.type', 'WHOLESALE');
        $this->getJson('/crm/customers/data?'.http_build_query($params))->assertOk()->assertJsonPath('customers.pagination.page', 2)
            ->assertJsonPath('selected_customer_id', $this->customer->id)->assertJsonPath('profile.customer.id', $this->customer->id);
        $this->getJson('/crm/customers/data?'.http_build_query([...$params, 'search' => 'AA-01']))->assertNotFound();
        $this->actingAs($this->viewer(['payments.view']), 'web')->get($case['customer_ledger_url'])->assertForbidden();
        $this->actingAs($this->actor, 'web');
        foreach ([['group' => 'correction'], ['page' => 0], ['selected_id' => 'bad'], ['condition' => 'HOLD']] as $invalid) {
            $this->getJson($this->dataUrl($invalid))->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_ERROR');
        }
        foreach (['%', '_', 'Cà rốt'] as $search) {
            $this->getJson('/crm/returns/sites?'.http_build_query(['search' => $search, 'page' => 1, 'per_page' => 20]))
                ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $this->site->id);
        }
        $this->getJson('/crm/returns/sites?per_page=21')->assertUnprocessable();
        $this->customer->forceFill(['type' => 'RETAIL'])->save();
        $retail = $this->detail($fixture['resolution']->id);
        $this->assertSame($case['customer_ledger_url'], $retail['customer_ledger_url']);
        $this->getJson('/crm/customers/profile-data?'.http_build_query($params))->assertOk()
            ->assertJsonPath('customer.id', $this->customer->id)->assertJsonPath('customer.type', 'RETAIL');
    }

    public function test_current_payout_uses_one_snapshot_and_all_section_grants_are_rechecked_on_primary_before_response(): void
    {
        $fixture = $this->debtFirstFixture();
        $obligation = RefundObligation::query()->findOrFail($fixture['resolution']->refund_obligation_id);
        $intent = $this->createIntent($obligation, '50000', 'st014-concurrent-intent', 'ST014-CONCURRENT');
        $this->actingAs($this->actor, 'web');
        $paid = false;
        DB::listen(function (QueryExecuted $event) use ($intent, &$paid): void {
            if (! $paid && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `return_financial_resolutions`')) {
                $paid = true;
                $this->postPayoutInSeparateProcess($this->confirmationInput($intent, '10000', true));
            }
        });
        $frozen = $this->detail($fixture['resolution']->id);
        $this->assertTrue($paid);
        $this->assertSame(['0', '50000'], [$frozen['financial']['paid'], $frozen['financial']['remaining']]);
        $current = $this->detail($fixture['resolution']->id);
        $this->assertSame(['10000', '40000'], [$current['financial']['paid'], $current['financial']['remaining']]);
        $reader = $this->viewer(['sales.view', 'payments.view', 'customers.view']);
        $role = $reader->roles()->sole();
        $paymentPermission = Permission::query()->where('code', 'payments.view')->value('id');
        $customerPermission = Permission::query()->where('code', 'customers.view')->value('id');
        $this->actingAs($reader, 'web');
        $revoked = false;
        DB::listen(function (QueryExecuted $event) use ($role, $paymentPermission, &$revoked): void {
            if (! $revoked && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `refund_payouts`')) {
                $revoked = true;
                $role->permissions()->detach($paymentPermission);
            }
        });
        $this->getJson($this->dataUrl())->assertForbidden();
        $this->assertTrue($revoked);
        $role->permissions()->attach($paymentPermission);
        $customerRevoked = false;
        DB::listen(function (QueryExecuted $event) use ($role, $customerPermission, &$customerRevoked): void {
            if (! $customerRevoked && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `customers`')) {
                $customerRevoked = true;
                $role->permissions()->detach($customerPermission);
            }
        });
        $this->getJson($this->dataUrl())->assertForbidden();
        $this->assertTrue($customerRevoked);
    }

    public function test_corrupt_native_stock_or_actual_payout_proof_fails_closed_without_exposing_private_financial_graphs(): void
    {
        $fixture = $this->debtFirstFixture();
        $this->actingAs($this->actor, 'web');
        $claim = RequestResult::query()->where('operation', 'sales.return.receive')->where('request_key', 'st014-return')->sole();
        $payload = $claim->result_payload;
        $claim->forceFill(['result_payload' => [...$payload, 'financial_resolution_id' => fake()->uuid()]])->save();
        $this->getJson($this->dataUrl())->assertConflict()->assertJsonPath('code', 'RETURN_REVIEW_SOURCE_INCONSISTENT');
        $claim->forceFill(['result_payload' => $payload])->save();
        $obligation = RefundObligation::query()->findOrFail($fixture['resolution']->refund_obligation_id);
        $intent = $this->createIntent($obligation, '30000', 'st014-corrupt-intent', 'ST014-PROOF');
        app(PostRefundPayout::class)->handle($this->actor, 'st014-corrupt-payout', $this->confirmationInput($intent, '20000', true));
        $payoutClaim = RequestResult::query()->where('operation', PostRefundPayout::OPERATION)->where('request_key', 'st014-corrupt-payout')->sole();
        $payoutPayload = $payoutClaim->result_payload;
        $payoutClaim->forceFill(['result_payload' => [...$payoutPayload, 'amount' => '19999']])->save();
        $this->getJson($this->dataUrl())->assertConflict()->assertJsonPath('code', 'RETURN_REVIEW_SOURCE_INCONSISTENT');
        $this->actingAs($this->viewer(['sales.view']), 'web');
        $physical = $this->detail($fixture['resolution']->source_id);
        $this->assertNull($physical['financial']);
        $this->assertSame([], $physical['payouts']);
        $this->assertNotEmpty($physical['lines']);
        $payoutClaim->forceFill(['result_payload' => $payoutPayload])->save();
        $this->actingAs($this->actor, 'web')->getJson($this->dataUrl())->assertOk();
    }

    public function test_csv_exports_typed_cases_lines_and_actual_payouts_without_repeating_financial_totals_and_rejects_stale_sources(): void
    {
        $fixture = $this->mixedFixture();
        $obligation = RefundObligation::query()->findOrFail($fixture['resolution']->refund_obligation_id);
        $intent = $this->createIntent($obligation, '30000', 'st014-csv-intent', 'PRIVATE-ST014-CSV');
        app(PostRefundPayout::class)->handle($this->actor, 'st014-csv-payout', $this->confirmationInput($intent, '20000', true));
        $this->actingAs($this->actor, 'web');
        $data = $this->historyData(['page' => 2]);
        $first = $this->historyData();
        $this->assertSame($first['source_fingerprint'], $data['source_fingerprint']);
        $this->assertCount(2, $data['records']['rows']);
        $before = $this->rowDigests();
        $response = $this->get('/crm/returns/export?'.http_build_query(['page' => 2, 'expected_source_fingerprint' => $data['source_fingerprint']]))->assertOk();
        $body = $response->getContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $body);
        $this->assertStringContainsString("\r\n", $body);
        $rows = $this->csvRows(substr($body, 3));
        $header = array_values(array_filter($rows, fn (array $row): bool => ($row[0] ?? null) === 'Loại dòng'));
        $this->assertCount(1, $header);
        $this->assertCount(33, $header[0]);
        $cases = array_values(array_filter($rows, fn (array $row): bool => ($row[0] ?? null) === 'CASE'));
        $lines = array_values(array_filter($rows, fn (array $row): bool => ($row[0] ?? null) === 'LINE'));
        $payouts = array_values(array_filter($rows, fn (array $row): bool => ($row[0] ?? null) === 'PAYOUT'));
        $this->assertCount(5, $cases);
        $this->assertCount(6, $lines);
        $this->assertCount(1, $payouts);
        foreach ([...$cases, ...$lines, ...$payouts] as $row) {
            $this->assertCount(33, $row);
        }
        foreach ([...$lines, ...$payouts] as $row) {
            $this->assertSame(array_fill(0, 8, ''), array_slice($row, 10, 8));
        }
        foreach ($cases as $row) {
            $this->assertSame(array_fill(0, 14, ''), array_slice($row, 18, 14));
        }
        $this->assertSame('20000', $payouts[0][29]);
        $this->assertStringContainsString("'=ST014 khách riêng", $body);
        foreach (['_export_cases', '_access_scope', 'source_manifest', 'payload_hash'] as $private) {
            $this->assertStringNotContainsString($private, $body);
        }
        $this->assertSame($before, $this->rowDigests());
        $next = $this->createIntent($obligation->fresh(), '10000', 'st014-csv-next-intent', 'NEXT-ST014');
        app(PostRefundPayout::class)->handle($this->actor, 'st014-csv-next-payout', $this->confirmationInput($next, '10000'));
        $this->getJson('/crm/returns/export?'.http_build_query(['expected_source_fingerprint' => $data['source_fingerprint']]))
            ->assertConflict()->assertJsonPath('code', 'RETURN_REVIEW_SOURCE_CHANGED');
    }

    /** @return array{sale:Sale,resolution:ReturnFinancialResolution} */
    private function debtFirstFixture(): array
    {
        $this->prepareCheckout('0');
        $sale = Sale::query()->findOrFail($this->checkout('250000', 'st014-sale')['document_id']);
        $returned = $this->postReturn($sale, '5', 'st014-return');
        $resolution = ReturnFinancialResolution::query()->findOrFail($returned['financial_resolution_id']);

        return compact('sale', 'resolution');
    }

    /** @return array{sale:Sale,resolution:ReturnFinancialResolution,legacy:ReturnFinancialResolution,old_sale_df:ReturnFinancialResolution,void:ReturnFinancialResolution} */
    private function mixedFixture(): array
    {
        $this->withLegacyReturns = true;
        $fixture = $this->debtFirstFixture();
        $facts = app(ReadSnapshot::class)->run(fn () => app(ReturnFinancialState::class)->registration('RETURN', $this->legacyReturns[0]['document_id']));
        $registered = app(RegisterReturnResolution::class)->handle($this->actor, 'st014-register-legacy', ['schema' => 1,
            'source_kind' => 'RETURN', 'source_id' => $this->legacyReturns[0]['document_id'], 'expected_source_version' => $facts->body['source_version'],
            'expected_source_fingerprint' => $facts->body['source_fingerprint'], 'expected_shift_id' => $this->shift, 'reason' => 'Đăng ký hồ sơ đã nhận trước chuyển sổ, không tự chia lại tài chính.']);
        $legacy = ReturnFinancialResolution::query()->findOrFail($registered['document_id']);
        $oldSaleResult = $this->postReturn($this->legacySale, '1', 'st014-old-sale-new-cash');
        $oldSaleDf = ReturnFinancialResolution::query()->findOrFail($oldSaleResult['financial_resolution_id']);
        $voidSale = Sale::query()->findOrFail($this->checkout('400000', 'st014-void-sale')['document_id']);
        $voidResult = app(VoidSale::class)->handle($this->actor, $voidSale->id, 'st014-void', ['site_id' => $this->site->id,
            'expected_shift_id' => $this->shift, 'reason' => 'Đơn nhập nhầm, xác nhận hàng chưa giao.', 'confirmed_not_delivered' => true,
            'source_fingerprint' => app(SaleCorrectionState::class)->read($voidSale)['source_fingerprint']]);
        $void = ReturnFinancialResolution::query()->findOrFail($voidResult['financial_resolution_id']);
        $correctionSale = $this->checkout('400000', 'st014-correction-sale');
        $receipt = PaymentReceipt::query()->findOrFail($correctionSale['receipt_id']);
        $correction = $this->createCorrection($this->correctionAmountInput($receipt, '500000'), 'st014-receipt-correction');
        $this->approveCorrection($correction, 'st014-receipt-correction-approved');

        return [...$fixture, 'legacy' => $legacy, 'old_sale_df' => $oldSaleDf, 'void' => $void];
    }

    /** @return array<string,mixed> */
    private function postReturn(Sale $sale, string $quantity, string $key, string $disposition = 'HOLD'): array
    {
        $remaining = Quantity::of($quantity);
        $lines = [];
        foreach ($sale->items()->orderBy('line_no')->get() as $item) {
            $already = (string) DB::table('sale_return_lines')->where('sale_item_id', $item->id)->sum('qty');
            $available = Quantity::of($item->qty)->minus(Quantity::of($already));
            if ($available->isZero()) {
                continue;
            }
            $take = $available->compareTo($remaining) <= 0 ? $available : $remaining;
            $lines[] = ['sale_item_id' => $item->id, 'qty' => $take->toString(), 'disposition' => $disposition];
            $remaining = $remaining->minus($take);
            if ($remaining->isZero()) {
                break;
            }
        }
        $this->assertTrue($remaining->isZero(), 'Native fixture must not request beyond real source items.');
        $input = ['site_id' => $this->site->id, 'expected_shift_id' => $this->shift, 'reason' => 'Khách trả hàng có đối chiếu đúng đơn và sạp.', 'lines' => $lines];
        $preview = app(PreviewSaleReturn::class)->handle($this->actor, $sale->id, $input);

        return app(ReceiveSaleReturn::class)->handle($this->actor, $sale->id, $key, [...$input, 'preview_token' => $preview['preview_token']]);
    }

    protected function frozen(): void
    {
        $this->stock(['8', '30']);
        if ($this->withLegacyReturns) {
            $input = [...$this->input('10', '40000'), 'sale_kind' => 'WHOLESALE', 'customer_id' => $this->customer->id];
            $this->legacySale = Sale::query()->findOrFail($this->postSale($this->confirmed($input), 'st014-legacy-sale')['document_id']);
            $this->legacyReturns[] = $this->postReturn($this->legacySale, '2', 'st014-legacy-return-one', 'SELLABLE');
            $this->legacyReturns[] = $this->postReturn($this->legacySale, '1', 'st014-legacy-return-two', 'SELLABLE');
        }
        $prepared = app(PrepareCutover::class)->handle($this->actor, 'st014-cutover-prepare', ['site_id' => $this->site->id,
            'code' => 'ST014-CUTOVER', 'proposed_cutoff_at' => '2026-12-02T09:00:00.000001Z', 'source_note' => 'Đối chiếu đầy đủ kho và số đầu trước quản lý tiền.']);
        $this->batch = ReceivableCutoverBatch::query()->findOrFail($prepared['document_id']);
        $this->closeCount($this->approveCount($this->saveCount($this->beginCount())));
        $snapshot = ShiftCloseSnapshot::query()->where('shift_id', $this->shift)->sole();
        app(FreezeLegacy::class)->handle($this->actor, 'st014-cutover-freeze', ['site_id' => $this->site->id,
            'cutover_batch_id' => $this->batch->id, 'expected_batch_version' => $this->batch->version,
            'expected_setting_version' => SitePaymentSetting::query()->whereKey($this->site->id)->sole()->version,
            'legacy_shift_id' => $snapshot->shift_id, 'legacy_close_snapshot_id' => $snapshot->id, 'expected_basis_fingerprint' => $snapshot->snapshot_fingerprint]);
        $this->batch->refresh();
    }

    protected function activateFixture(): void
    {
        $period = app(CreateBusinessPeriod::class)->handle($this->actor, 'st014-financial-period', ['start_date' => '2026-12-03', 'end_date' => '2026-12-04']);
        app(ActivateBusinessPeriod::class)->handle($this->actor, 'st014-financial-active', ['business_period_id' => $period['document_id'], 'version' => 1]);
        app(ActivateCutover::class)->handle($this->actor, 'st014-cutover-activate', ['site_id' => $this->site->id,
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
            'business_period_id' => $this->batch->effective_business_period_id, 'opening' => ['opening_amount' => $amount, 'cash_source_ids' => $sourceIds]]);

        return CashSession::query()->findOrFail($opened['cash_session']['cash_session_id']);
    }

    /** @param list<string> $permissions @param list<Site>|null $sites */
    private function viewer(array $permissions, ?array $sites = null): User
    {
        $role = Role::factory()->create();
        $role->permissions()->sync(Permission::query()->whereIn('code', $permissions)->pluck('id'));
        $user = User::factory()->create();
        $user->roles()->attach($role);
        $user->sites()->attach(array_map(fn (Site $site) => $site->id, $sites ?? [$this->site]));

        return $user;
    }

    /** @param array<string,mixed> $filters */
    private function dataUrl(array $filters = []): string
    {
        return '/crm/returns/data?'.http_build_query($filters);
    }

    /** @param array<string,mixed> $filters @return array<string,mixed> */
    private function historyData(array $filters = []): array
    {
        return $this->getJson($this->dataUrl($filters))->assertOk()->json();
    }

    /** @return array<string,mixed> */
    private function detail(string $id): array
    {
        return $this->historyData(['selected_id' => $id])['detail'];
    }

    /** @return list<array<int,string|null>> */
    private function csvRows(string $contents): array
    {
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $contents);
        rewind($stream);
        $rows = [];
        while (($row = fgetcsv($stream, escape: '')) !== false) {
            $rows[] = $row;
        }
        fclose($stream);

        return $rows;
    }

    /** @param array<string,mixed> $input */
    private function postPayoutInSeparateProcess(array $input): void
    {
        // The native writer opens its own report snapshot. A separate process
        // proves a concurrent committed payout without nesting the reader's PDO.
        $worker = <<<'PHP'
putenv('APP_ENV=testing'); $_ENV['APP_ENV']=$_SERVER['APP_ENV']='testing';
require $argv[1].'/vendor/autoload.php';
$app=require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!$app->environment('testing')) { throw new RuntimeException('Unsafe worker environment.'); }
Illuminate\Support\Facades\Queue::fake();
foreach (['mysql','mysql_report'] as $connection) {
    $db=Illuminate\Support\Facades\DB::connection($connection);
    $app->make(App\Support\Database\TestDatabaseGuard::class)->assertSafe($connection);
    if ($db->getDatabaseName()!=='marketcrm_test' || $db->selectOne('SELECT DATABASE() AS name')->name!=='marketcrm_test') {
        throw new RuntimeException('Unsafe worker database.');
    }
}
$now=new DateTimeImmutable($argv[4]);
$app->instance(App\Support\Clock\Clock::class,new Tests\Unit\Shared\FrozenClock($now));
Carbon\Carbon::setTestNow($now); Carbon\CarbonImmutable::setTestNow($now);
$actor=App\Models\User::query()->findOrFail($argv[2]);
app(App\Modules\Payments\Refunds\Actions\PostRefundPayout::class)->handle($actor,'st014-during-read',json_decode(base64_decode($argv[3],true),true,flags:JSON_THROW_ON_ERROR));
echo 'PAYOUT_COMMITTED';
PHP;
        $process = new Process([PHP_BINARY, '-r', $worker, '--', base_path(), $this->actor->id,
            base64_encode(json_encode($input, JSON_THROW_ON_ERROR)), app(Clock::class)->now()->format('Y-m-d\TH:i:s.uP')],
            base_path(), ['APP_ENV' => 'testing'], timeout: 120);
        $process->mustRun();
        $this->assertSame('PAYOUT_COMMITTED', $process->getOutput());
    }
}
