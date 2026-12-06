<?php

declare(strict_types=1);

namespace Tests\Feature\Core\Office;

use App\Models\BusinessPeriod;
use App\Models\CashCount;
use App\Models\CashEvent;
use App\Models\CashFundMovement;
use App\Models\CashSession;
use App\Models\PaymentReceipt;
use App\Models\Permission;
use App\Models\ReceivableCutoverBatch;
use App\Models\RefundObligation;
use App\Models\RequestResult;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\ShiftCloseSnapshot;
use App\Models\Site;
use App\Models\SitePaymentSetting;
use App\Models\User;
use App\Modules\Inventory\StockCountCommands;
use App\Modules\Payments\Actions\CollectDebt;
use App\Modules\Payments\CashClose\Actions\SaveCashCount;
use App\Modules\Payments\CashClose\Actions\SubmitCashCount;
use App\Modules\Payments\Cutover\Actions\ActivateCutover;
use App\Modules\Payments\Cutover\Actions\FreezeLegacy;
use App\Modules\Payments\Cutover\Actions\PrepareCutover;
use App\Modules\Payments\Refunds\Actions\PostRefundPayout;
use App\Modules\Sales\Actions\PostSale;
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
use Tests\Feature\Payments\CashClose\CashMovementCommandTestCase;

/** Native public financial commands build fixtures; the CRM exposes only its three management writers. */
final class CashReviewPageTest extends CashMovementCommandTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->withoutVite();
        $this->customer->update(['name' => 'Khách sỉ riêng tư ST007', 'code' => 'ST007-CUSTOMER']);
    }

    public function test_native_period_kpis_and_typed_receipts_preserve_mixed_checkout_grain_and_current_queue(): void
    {
        $this->moneyFixture();
        $count = $this->submittedCount('1340000');
        $this->actingAs($this->actor, 'web');
        $before = $this->rowDigests();
        $data = $this->data();
        $this->assertSame('EFFECTIVE_RECEIPTS_AND_RETURN_PAYOUTS', $data['basis']);
        $this->assertTrue($data['period']['available']);
        $this->assertSame(['900000', '500000', '50000', '150000'], [$data['summary']['current_sale']['amount'],
            $data['summary']['debt_collected']['amount'], $data['summary']['refund_paid']['amount'], $data['summary']['refund_paid']['remaining_amount']]);
        $this->assertSame(2, $data['summary']['debt_collected']['receipt_count']);
        $this->assertSame([4, 3, 2], [$data['receipts']['pagination']['total'], $data['receipts']['pagination']['per_page'], $data['receipts']['pagination']['last_page']]);
        $allRows = [...$data['receipts']['rows'], ...$this->data(['page' => 2])['receipts']['rows']];
        $this->assertCount(4, array_unique(array_column($allRows, 'id')));
        $mixed = array_values(array_filter($allRows, fn ($row) => $row['signed_amount'] === '700000'));
        $this->assertCount(1, $mixed);
        $this->assertSame(['current_sale' => '400000', 'debt_collection' => '300000', 'historical_refund' => '0'], $mixed[0]['components']);
        $this->assertNull($mixed[0]['refund_details']);
        $refund = array_values(array_filter($allRows, fn ($row) => $row['kind'] === 'refund'));
        $this->assertSame(['-50000'], array_column($refund, 'signed_amount'));
        $this->assertSame(3, $refund[0]['source_version']);
        $this->assertSame(['payout_number' => 1, 'obligation_amount' => '200000', 'paid_amount' => '50000'], $refund[0]['refund_details']);
        foreach (['sale' => 2, 'debt' => 1, 'refund' => 1] as $kind => $total) {
            $filtered = $this->data(['kind' => $kind]);
            $this->assertSame($total, $filtered['receipts']['pagination']['total']);
            $this->assertSame([$kind], array_values(array_unique(array_column($filtered['receipts']['rows'], 'kind'))));
            $this->assertSame($data['summary'], $filtered['summary']);
        }
        $this->assertSame([1, 0], [$data['queue']['counts']['total'], $data['queue']['remittances']['total']]);
        $this->assertSame([$count->id, '1350000', '1340000', '-10000'], [$data['queue']['counts']['oldest']['id'],
            $data['queue']['counts']['oldest']['expected_amount'], $data['queue']['counts']['oldest']['counted_amount'], $data['queue']['counts']['oldest']['difference_amount']]);
        $this->assertTrue($data['queue']['counts']['oldest']['permissions']['approve']);
        $this->assertSame([], $data['queue']['counts']['oldest']['denominations']);
        $this->assertSame($count->reason, $data['queue']['counts']['oldest']['explanation']);
        $this->assertSame($count->submitted_at->utc()->format('Y-m-d\TH:i:s.u\Z'), $data['queue']['counts']['oldest']['submitted_at']);
        $this->assertSame(1, $data['summary']['pending']['count']);
        $this->get('/crm/payment-receipts')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('Crm/CashReview', false)->etc());
        $this->assertSame($before, $this->rowDigests());
        foreach (['_export_rows', '_access_scope', 'payload_hash', 'current_manifest', 'posted_balance'] as $private) {
            $this->assertStringNotContainsString('"'.$private.'"', json_encode($data, JSON_THROW_ON_ERROR));
        }
        // Calendar recovery metadata is deliberately unavailable; never fall back to historical receipts.
        BusinessPeriod::query()->where('status', 'ACTIVE')->update(['status' => 'CLOSED']);
        $missing = $this->data();
        $this->assertFalse($missing['period']['available']);
        $this->assertFalse($missing['receipts']['available']);
        $this->assertSame([], $missing['receipts']['rows']);
        $this->assertNull($missing['summary']['current_sale']['amount']);
        $this->assertNull($missing['summary']['debt_collected']['amount']);
        $this->assertNull($missing['summary']['refund_paid']['amount']);
        $this->assertSame('150000', $missing['summary']['refund_paid']['remaining_amount']);
        $this->assertSame($count->id, $missing['queue']['counts']['oldest']['id']);
        $unrelated = BusinessPeriod::factory()->create(['status' => 'ACTIVE', 'code' => 'ST007-OUTSIDE', 'start_date' => '2026-12-10', 'end_date' => '2026-12-11']);
        $outside = $this->data();
        $this->assertNull($outside['period']['id']);
        $this->assertStringNotContainsString($unrelated->id, json_encode($outside, JSON_THROW_ON_ERROR));
    }

    public function test_sections_use_independent_read_grants_and_remittance_queue_contains_only_the_current_recipient(): void
    {
        $this->prepareCheckout();
        $this->collect('500000');
        $recipient = $this->reader(['cash.remit']);
        $movement = $this->createMovement($recipient, '200000');
        $this->get('/crm/payment-receipts')->assertRedirect('/login');
        $this->actingAs($this->actor, 'web');
        $this->assertSame(0, $this->data()['queue']['remittances']['total']);
        $this->actingAs($recipient, 'web');
        $own = $this->data();
        $this->assertSame(1, $own['queue']['remittances']['total']);
        $this->assertSame($movement->id, $own['queue']['remittances']['oldest']['id']);
        $this->assertTrue($own['queue']['remittances']['oldest']['permissions']['confirm']);
        $this->assertFalse($own['queue']['counts']['available']);
        $this->assertFalse($own['receipts']['available']);
        $this->assertNull($own['summary']['pending']['count']);
        $this->assertNull($own['summary']['pending']['remittance_count']);
        $this->actingAs($this->reader(['cash.remit']), 'web');
        $other = $this->data();
        $this->assertSame(0, $other['queue']['remittances']['total']);
        $this->assertNull($other['queue']['remittances']['oldest']);
        $this->assertStringNotContainsString($movement->id, json_encode($other, JSON_THROW_ON_ERROR));
        $this->actingAs($this->reader(['payments.view']), 'web');
        $payments = $this->data();
        $this->assertSame('500000', $payments['summary']['debt_collected']['amount']);
        $this->assertFalse($payments['queue']['counts']['available']);
        $this->assertFalse($payments['queue']['remittances']['available']);
        $this->assertFalse($payments['receipts']['rows'][0]['customer_available']);
        $this->assertFalse($payments['receipts']['rows'][0]['sale_available']);
        $this->assertNull($payments['receipts']['rows'][0]['customer']);
        $this->assertNull($payments['receipts']['rows'][0]['sale']);
        $this->assertNull($payments['receipts']['rows'][0]['return_id']);
        $serialized = json_encode($payments, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString($this->customer->name, $serialized);
        $this->assertStringNotContainsString($this->customer->id, $serialized);
        $this->assertNoCashAggregate($payments);
        $this->actingAs($this->reader(['cash.view']), 'web');
        $cash = $this->data();
        $this->assertTrue($cash['queue']['counts']['available']);
        $this->assertFalse($cash['receipts']['available']);
        foreach ([['cash.count.approve'], ['payments.view']] as $permissions) {
            $this->actingAs($this->reader($permissions, $permissions === ['payments.view'] ? [] : null), 'web')->getJson('/crm/payment-receipts/data')->assertForbidden();
        }
        $twoSiteRecipient = $this->reader(['cash.remit'], [$this->site, Site::factory()->create(['is_active' => true])]);
        $this->actingAs($twoSiteRecipient, 'web')->getJson('/crm/payment-receipts/data')->assertForbidden();
        $this->actingAs($this->actor, 'web');
        foreach (['kind=SALE', 'kind=unknown', 'page=0', 'page=1.5', 'site_id=bad', 'search=x', 'period_id=x', 'per_page=3'] as $query) {
            $this->getJson('/crm/payment-receipts/data?'.$query)->assertUnprocessable();
        }
        $hidden = Site::factory()->create(['name' => 'Sạp 100%_ ngoài quyền']);
        $this->getJson('/crm/payment-receipts/data?site_id='.$hidden->id)->assertNotFound();
        $this->getJson('/crm/payment-receipts/sites?search='.rawurlencode($hidden->name).'&per_page=20')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/crm/payment-receipts/sites?per_page=21')->assertUnprocessable();
        $this->getJson('/crm/payment-receipts/sites?per_page=20')->assertOk()->assertJsonPath('data.0.id', $this->site->id);
    }

    public function test_read_snapshot_is_coherent_and_fresh_grant_recheck_and_native_proof_reject_stale_or_corrupt_reads(): void
    {
        $this->prepareCheckout();
        $this->collect('500000');
        $collection = $this->confirmCollection($this->collectionInput('10000'));
        $changed = false;
        DB::listen(function (QueryExecuted $event) use ($collection, &$changed): void {
            if (! $changed && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `payment_receipts`')) {
                $changed = true;
                app(CollectDebt::class)->handle($this->actor, 'st007-snapshot-collection', $collection);
            }
        });
        $this->actingAs($this->actor, 'web');
        $old = $this->data();
        $this->assertTrue($changed);
        $this->assertSame('500000', $old['summary']['debt_collected']['amount']);
        $this->assertSame(1, $old['receipts']['pagination']['total']);
        $new = $this->data();
        $this->assertSame('510000', $new['summary']['debt_collected']['amount']);
        $this->assertSame(2, $new['receipts']['pagination']['total']);
        $this->assertNotSame($old['source_fingerprint'], $new['source_fingerprint']);
        $reader = $this->reader(['cash.view', 'payments.view']);
        $role = $reader->roles()->sole();
        $revoked = false;
        DB::listen(function (QueryExecuted $event) use ($role, &$revoked): void {
            if (! $revoked && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `payment_receipts`')) {
                $revoked = true;
                $role->permissions()->detach(Permission::query()->where('code', 'payments.view')->value('id'));
            }
        });
        $this->actingAs($reader, 'web')->getJson('/crm/payment-receipts/data')->assertForbidden();
        $this->assertTrue($revoked);
        $this->assertFalse($this->data()['receipts']['available']);
        // Deliberately corrupt command provenance, without bypassing financial amount constraints.
        RequestResult::query()->whereKey(PaymentReceipt::query()->orderBy('id')->firstOrFail()->request_result_id)->update(['result_reference' => 'wrong-receipt-reference']);
        $this->actingAs($this->actor, 'web')->getJson('/crm/payment-receipts/data')->assertConflict()->assertJsonPath('code', 'CASH_REVIEW_SOURCE_INCONSISTENT');
        $this->actingAs($reader, 'web');
        $this->assertFalse($this->data()['receipts']['available']);
    }

    public function test_office_return_requires_both_grants_reason_and_current_version_and_replays_one_immutable_result(): void
    {
        $count = $this->countFixture();
        $url = '/api/office/v1/cash-counts/'.$count->id.'/return';
        $body = ['expected_version' => 3, 'reason' => 'Thiếu tiền, đề nghị kiểm đếm lại cùng người bàn giao.'];
        foreach ([['cash.count.approve'], ['cash.view']] as $permissions) {
            $this->actingAs($this->reader($permissions), 'web')->postJson($url, $body, ['Idempotency-Key' => 'count-return-denied'])->assertForbidden();
        }
        $this->actingAs($this->actor, 'web');
        foreach ([['expected_version' => 3, 'reason' => '   '], ['expected_version' => '3', 'reason' => 'Kiểm lại'], [...$body, 'counted_amount' => '500000']] as $invalid) {
            $this->postJson($url, $invalid, ['Idempotency-Key' => 'count-return-invalid'])->assertUnprocessable();
        }
        $this->postJson($url, [...$body, 'expected_version' => 2], ['Idempotency-Key' => 'count-return-stale'])->assertConflict();
        $before = $this->rowDigests(['cash_events', 'cash_sessions', 'receivable_entries']);
        $cutoff = $count->cutoff_fingerprint;
        $result = $this->postJson($url, $body, ['Idempotency-Key' => 'count-return-valid'])->assertOk()->json();
        $this->assertSame(['DRAFT', 4], [$result['status'], $result['version']]);
        $this->assertSame(['DRAFT', '500000', '490000', '-10000', $cutoff], [$count->fresh()->status, $count->fresh()->expected_amount,
            $count->fresh()->counted_amount, $count->fresh()->difference_amount, $count->fresh()->cutoff_fingerprint]);
        $this->assertSame('COUNTING', Shift::query()->findOrFail($this->shift)->status);
        $this->assertSame('COUNTING', $this->checkoutSession->fresh()->state);
        $this->assertRefundResult($result, $this->postJson($url, $body, ['Idempotency-Key' => 'count-return-valid'])->assertOk()->json());
        $this->postJson($url, [...$body, 'reason' => 'Nội dung khác'], ['Idempotency-Key' => 'count-return-valid'])->assertConflict()->assertJsonPath('code', 'REQUEST_KEY_CONFLICT');
        $this->assertSame(1, RequestResult::query()->where('operation', 'cash.counts.return')->count());
        $this->assertSame($before, $this->rowDigests(['cash_events', 'cash_sessions', 'receivable_entries']));
    }

    public function test_office_approval_checks_native_cutoff_and_version_without_closing_or_balancing_the_cash_session(): void
    {
        $count = $this->countFixture();
        $url = '/api/office/v1/cash-counts/'.$count->id.'/approve';
        $this->actingAs($this->actor, 'web');
        $this->postJson($url, ['expected_version' => 2], ['Idempotency-Key' => 'count-approve-stale'])->assertConflict();
        $cutoff = $count->cutoff_fingerprint;
        DB::table('cash_counts')->where('id', $count->id)->update(['cutoff_fingerprint' => str_repeat('b', 64)]);
        $this->postJson($url, ['expected_version' => 3], ['Idempotency-Key' => 'count-approve-corrupt'])->assertConflict();
        $this->assertSame('SUBMITTED', $count->fresh()->status);
        DB::table('cash_counts')->where('id', $count->id)->update(['cutoff_fingerprint' => $cutoff]);
        $before = $this->rowDigests(['cash_events', 'cash_sessions', 'receivable_entries']);
        $result = $this->postJson($url, ['expected_version' => 3], ['Idempotency-Key' => 'count-approve-valid'])->assertOk()->json();
        $this->assertSame(['APPROVED', 4], [$result['status'], $result['version']]);
        $this->assertSame(['APPROVED', 'COUNTING', '500000'], [$count->fresh()->status, $this->checkoutSession->fresh()->state, $this->checkoutSession->fresh()->posted_balance]);
        $this->assertSame($before, $this->rowDigests(['cash_events', 'cash_sessions', 'receivable_entries']));
        $this->assertRefundResult($result, $this->postJson($url, ['expected_version' => 3], ['Idempotency-Key' => 'count-approve-valid'])->assertOk()->json());
        $this->postJson($url, ['expected_version' => 4], ['Idempotency-Key' => 'count-approve-valid'])->assertConflict()->assertJsonPath('code', 'REQUEST_KEY_CONFLICT');
        $this->assertSame(1, RequestResult::query()->where('operation', 'cash.counts.approve')->count());
        $this->assertSame(0, $this->data()['queue']['counts']['total']);
    }

    public function test_office_remittance_confirmation_binds_recipient_and_preview_and_posts_only_actual_money_once(): void
    {
        $this->prepareCheckout();
        $this->collect('500000');
        $recipient = $this->reader(['cash.remit']);
        $movement = $this->createMovement($recipient, '200000');
        $body = $this->officeConfirmation($movement, '150000', true);
        $base = '/api/office/v1/cash-fund-movements/'.$movement->id;
        $this->actingAs($this->actor, 'web')->postJson($base.'/confirm-preview', $body)->assertForbidden()->assertJsonPath('code', 'CASH_MOVEMENT_RECIPIENT_MISMATCH');
        $this->actingAs($recipient, 'web');
        $preview = $this->postJson($base.'/confirm-preview', $body)->assertOk()->json('data');
        $this->assertNoCashAggregate($preview);
        foreach (['expected_cash_version', 'cash_version', 'account_id', 'source_manifest'] as $private) {
            $this->assertArrayNotHasKey($private, $preview);
        }
        $input = [...$body, 'preview_token' => $preview['preview_token']];
        $events = CashEvent::query()->count();
        $result = $this->postJson($base.'/confirm', $input, ['Idempotency-Key' => 'remit-confirm-valid'])->assertOk()->json();
        $this->assertSame(['POSTED', 2, '150000'], [$result['status'], $result['version'], $result['actual_amount']]);
        $this->assertSame('350000', $this->checkoutSession->fresh()->posted_balance);
        $this->assertSame($events + 1, CashEvent::query()->count());
        $event = CashEvent::query()->findOrFail($result['cash_event_id']);
        $this->assertSame(['MID_SHIFT_REMITTANCE', '-150000', $recipient->id], [$event->event_type, $event->signed_amount, $event->actor_id]);
        $before = $this->rowDigests();
        $this->assertRefundResult($result, $this->postJson($base.'/confirm', $input, ['Idempotency-Key' => 'remit-confirm-valid'])->assertOk()->json());
        $this->assertSame($before, $this->rowDigests());
        $this->postJson($base.'/confirm', [...$input, 'actual_amount' => '140000'], ['Idempotency-Key' => 'remit-confirm-valid'])->assertConflict()->assertJsonPath('code', 'REQUEST_KEY_CONFLICT');
        $this->postJson($base.'/confirm', $input, ['Idempotency-Key' => 'remit-confirm-stale'])->assertConflict();
        $this->assertSame(1, RequestResult::query()->where('operation', 'cash.fund-movements.confirm')->count());
        $this->assertSame(0, $this->data()['queue']['remittances']['total']);
    }

    public function test_count_recovery_returns_original_return_and_approval_after_close_but_rechecks_current_read_access(): void
    {
        $count = $this->countFixture();
        $this->actingAs($this->actor, 'web');
        $returned = $this->postJson('/api/office/v1/cash-counts/'.$count->id.'/return', ['expected_version' => 3, 'reason' => 'Kiểm đếm lại chênh lệch.'], ['Idempotency-Key' => 'recover-return'])->assertOk()->json();
        app(SaveCashCount::class)->handle($this->actor, 'recover-resave', ['cash_count_id' => $count->id, 'expected_version' => 4, 'counted_amount' => '500000', 'reason' => 'Đã đối chiếu tiền thực tế.']);
        app(SubmitCashCount::class)->handle($this->actor, 'recover-resubmit', ['cash_count_id' => $count->id, 'expected_version' => 5]);
        $approved = $this->postJson('/api/office/v1/cash-counts/'.$count->id.'/approve', ['expected_version' => 6], ['Idempotency-Key' => 'recover-approve'])->assertOk()->json();
        $this->closeApprovedCount($count->fresh());
        $this->assertSame(['POSTED', 'CLOSED'], [$count->fresh()->status, $this->checkoutSession->fresh()->state]);
        $this->assertRefundResult($returned, $this->getJson($this->recovery('cash.counts.return', 'recover-return'))->assertOk()->json());
        $this->assertRefundResult($approved, $this->getJson($this->recovery('cash.counts.approve', 'recover-approve'))->assertOk()->json());
        $role = $this->actor->roles()->firstOrFail();
        $role->permissions()->detach(Permission::query()->where('code', 'cash.count.approve')->value('id'));
        $this->getJson($this->recovery('cash.counts.approve', 'recover-approve'))->assertOk()->assertJsonPath('status', 'APPROVED')->assertJsonPath('version', 7);
        $this->pending($this->actor, 'cash.counts.approve', 'recover-count-pending');
        $this->getJson($this->recovery('cash.counts.approve', 'recover-count-pending'))->assertStatus(202);
        $this->getJson($this->recovery('cash.counts.approve', 'not-created'))->assertNotFound();
        $this->getJson($this->recovery('cash.counts.return', 'recover-approve'))->assertNotFound();
        $otherSite = Site::factory()->create();
        $this->actor->sites()->attach($otherSite);
        $this->getJson(str_replace($this->site->id, $otherSite->id, $this->recovery('cash.counts.approve', 'recover-approve')))->assertNotFound();
        $claim = RequestResult::query()->where('operation', 'cash.counts.approve')->where('request_key', 'recover-approve')->sole();
        $claim->update(['result_reference' => (string) Str::uuid()]);
        $this->getJson($this->recovery('cash.counts.approve', 'recover-approve'))->assertNotFound();
        $claim->update(['result_reference' => $count->id]);
        $this->actingAs($this->reader(['cash.view']), 'web')->getJson($this->recovery('cash.counts.approve', 'recover-approve'))->assertNotFound();
        $this->actingAs($this->actor, 'web');
        $revoked = false;
        DB::listen(function (QueryExecuted $event) use ($role, &$revoked): void {
            if (! $revoked && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `cash_counts`')) {
                $revoked = true;
                $role->permissions()->detach(Permission::query()->where('code', 'cash.view')->value('id'));
            }
        });
        $this->getJson($this->recovery('cash.counts.approve', 'recover-approve'))->assertForbidden();
        $this->assertTrue($revoked);
        $this->getJson($this->recovery('cash.counts.approve', 'recover-count-pending'))->assertForbidden();
    }

    public function test_remittance_recovery_binds_actor_site_and_source_and_distinguishes_pending_from_completed_party_read_access(): void
    {
        $this->prepareCheckout();
        $this->collect('500000');
        $recipient = $this->reader(['cash.remit']);
        $movement = $this->createMovement($recipient, '100000');
        $this->actingAs($recipient, 'web');
        $body = $this->officeConfirmation($movement, '100000');
        $base = '/api/office/v1/cash-fund-movements/'.$movement->id;
        $token = $this->postJson($base.'/confirm-preview', $body)->assertOk()->json('data.preview_token');
        $result = $this->postJson($base.'/confirm', [...$body, 'preview_token' => $token], ['Idempotency-Key' => 'recover-remit'])->assertOk()->json();
        $count = $this->beginCashCount();
        $this->closeCashCount($count);
        $this->assertSame('CLOSED', $this->checkoutSession->fresh()->state);
        $this->assertRefundResult($result, $this->getJson($this->recovery('cash.fund-movements.confirm', 'recover-remit'))->assertOk()->json());
        $this->pending($recipient, 'cash.fund-movements.confirm', 'recover-remit-pending');
        // Native FinancialResultLookup allows cash.view OR cash.remit for the actor's pending key.
        $this->getJson($this->recovery('cash.fund-movements.confirm', 'recover-remit-pending'))->assertStatus(202);
        $role = $recipient->roles()->sole();
        $role->permissions()->attach(Permission::query()->where('code', 'cash.view')->value('id'));
        $this->getJson($this->recovery('cash.fund-movements.confirm', 'recover-remit-pending'))->assertStatus(202);
        $this->getJson($this->recovery('cash.fund-movements.confirm', 'missing-remit'))->assertNotFound();
        $this->getJson($this->recovery('cash.counts.approve', 'recover-remit'))->assertNotFound();
        $otherSite = Site::factory()->create();
        $recipient->sites()->attach($otherSite);
        $this->getJson(str_replace($this->site->id, $otherSite->id, $this->recovery('cash.fund-movements.confirm', 'recover-remit')))->assertNotFound();
        $this->actingAs($this->actor, 'web')->getJson($this->recovery('cash.fund-movements.confirm', 'recover-remit'))->assertNotFound();
        $this->actingAs($recipient, 'web');
        $claim = RequestResult::query()->where('operation', 'cash.fund-movements.confirm')->where('request_key', 'recover-remit')->sole();
        $claim->update(['result_reference' => (string) Str::uuid()]);
        $this->getJson($this->recovery('cash.fund-movements.confirm', 'recover-remit'))->assertNotFound();
        $claim->update(['result_reference' => $movement->id]);
        $revoked = false;
        DB::listen(function (QueryExecuted $event) use ($role, &$revoked): void {
            if (! $revoked && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `cash_fund_movements`')) {
                $revoked = true;
                $role->permissions()->detach(Permission::query()->whereIn('code', ['cash.view', 'cash.remit'])->pluck('id'));
            }
        });
        $this->getJson($this->recovery('cash.fund-movements.confirm', 'recover-remit'))->assertForbidden();
        $this->assertTrue($revoked);
        $this->getJson($this->recovery('cash.fund-movements.confirm', 'recover-remit-pending'))->assertForbidden();
    }

    public function test_csv_exports_full_filtered_snapshot_from_page_two_with_safe_cells_masks_and_stale_or_revoked_rejection(): void
    {
        $this->moneyFixture();
        $this->site->update(['name' => '=SUM(1,2)']);
        $this->actingAs($this->actor, 'web');
        $data = $this->data(['page' => 2]);
        $this->assertCount(1, $data['receipts']['rows']);
        $query = ['page' => 2, 'expected_source_fingerprint' => $data['source_fingerprint']];
        $before = $this->rowDigests();
        $response = $this->get('/crm/payment-receipts/export?'.http_build_query($query))->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8')->assertHeader('Cache-Control', 'no-store, private');
        $csv = $response->getContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString("\r\n", $csv);
        $rows = $this->csvRows($csv);
        $this->assertCount(4, $rows);
        $this->assertSame(["'=SUM(1,2)"], array_values(array_unique(array_column($rows, 5))));
        $amounts = array_column($rows, 6);
        sort($amounts);
        $this->assertSame(["'-50000", '200000', '500000', '700000'], $amounts);
        $this->assertSame($before, $this->rowDigests());
        $refund = $this->data(['kind' => 'refund']);
        $filtered = $this->get('/crm/payment-receipts/export?'.http_build_query(['kind' => 'refund', 'expected_source_fingerprint' => $refund['source_fingerprint']]))->assertOk()->getContent();
        $this->assertCount(1, $this->csvRows($filtered));
        $reader = $this->reader(['payments.view']);
        $this->actingAs($reader, 'web');
        $masked = $this->data();
        $maskedCsv = $this->get('/crm/payment-receipts/export?'.http_build_query(['expected_source_fingerprint' => $masked['source_fingerprint']]))->assertOk()->getContent();
        $this->assertCount(4, $this->csvRows($maskedCsv));
        foreach ([$this->customer->id, $this->customer->name, '"_export_rows"', '"_access_scope"'] as $private) {
            $this->assertStringNotContainsString($private, $maskedCsv);
        }
        $this->getJson('/crm/payment-receipts/export')->assertUnprocessable();
        $this->getJson('/crm/payment-receipts/export?expected_source_fingerprint=bad')->assertUnprocessable();
        $this->actingAs($this->actor, 'web');
        $this->collect('10000', 'csv-source-change');
        $this->getJson('/crm/payment-receipts/export?'.http_build_query($query))->assertConflict()->assertJsonPath('code', 'CASH_REVIEW_SOURCE_CHANGED');
        $reader->roles()->sole()->permissions()->detach();
        $this->actingAs($reader, 'web')->getJson('/crm/payment-receipts/export?'.http_build_query(['expected_source_fingerprint' => $masked['source_fingerprint']]))->assertForbidden();
    }

    private function moneyFixture(): void
    {
        $this->prepareCheckout();
        $retail = app(PostSale::class)->handle($this->actor, 'st007-retail', $this->confirmCheckout($this->checkoutInput('750000', 'RETAIL', '5', '100000')));
        app(PostSale::class)->handle($this->actor, 'st007-mixed', $this->confirmCheckout($this->checkoutInput('700000', 'WHOLESALE', '4', '100000')));
        $this->collect('200000', 'st007-standalone');
        $sale = Sale::query()->findOrFail($retail['document_id']);
        $input = ['site_id' => $this->site->id, 'expected_shift_id' => $this->shift, 'reason' => 'Khách giao trả hai kg đã mua.',
            'recipient_reference' => 'Khách lẻ cầm phiếu ST007', 'lines' => [['sale_item_id' => $sale->items()->orderBy('line_no')->firstOrFail()->id, 'qty' => '2.000', 'disposition' => 'SELLABLE']]];
        $preview = app(PreviewSaleReturn::class)->handle($this->actor, $sale->id, $input);
        $returned = app(ReceiveSaleReturn::class)->handle($this->actor, $sale->id, 'st007-return', [...$input, 'preview_token' => $preview['preview_token']]);
        $obligation = RefundObligation::query()->where('source_id', $returned['financial_resolution_id'])->sole();
        $intent = $this->createIntent($obligation, '50000', 'st007-payout-intent');
        app(PostRefundPayout::class)->handle($this->actor, 'st007-payout', $this->confirmationInput($intent, '50000'));
    }

    private function countFixture(): CashCount
    {
        $this->prepareCheckout();
        $this->collect('500000');

        return $this->submittedCount('490000');
    }

    private function submittedCount(string $actual): CashCount
    {
        $count = $this->beginCashCount();
        app(SaveCashCount::class)->handle($this->actor, 'st007-count-save', ['cash_count_id' => $count->id, 'expected_version' => 1,
            'counted_amount' => $actual, 'reason' => 'Kiểm đếm tiền thực tế và ghi rõ chênh lệch.']);
        app(SubmitCashCount::class)->handle($this->actor, 'st007-count-submit', ['cash_count_id' => $count->id, 'expected_version' => 2]);

        return $count->fresh();
    }

    private function closeApprovedCount(CashCount $count): void
    {
        $stock = $this->approveStockCount($count);
        app(StockCountCommands::class)->close($this->actor, $count->shift_id, 'st007-close-approved', ['version' => Shift::query()->findOrFail($count->shift_id)->version,
            'stock_count_id' => $stock->id, 'stock_count_version' => $stock->version, 'cash_count_id' => $count->id, 'cash_count_version' => $count->version]);
    }

    /** Public B19 cutover plus public shift opening; no internal financial-mode fixture shortcut. */
    protected function frozen(): void
    {
        $this->stock(['8', '30']);
        $prepared = app(PrepareCutover::class)->handle($this->actor, 'st007-cutover-prepare', ['site_id' => $this->site->id,
            'code' => 'ST007-CUTOVER', 'proposed_cutoff_at' => '2026-12-02T09:00:00.000001Z', 'source_note' => 'Đối chiếu số dư cũ trước chuyển sổ']);
        $this->batch = ReceivableCutoverBatch::query()->findOrFail($prepared['document_id']);
        $this->closeCount($this->approveCount($this->saveCount($this->beginCount())));
        $snapshot = ShiftCloseSnapshot::query()->where('shift_id', $this->shift)->sole();
        app(FreezeLegacy::class)->handle($this->actor, 'st007-cutover-freeze', ['site_id' => $this->site->id,
            'cutover_batch_id' => $this->batch->id, 'expected_batch_version' => $this->batch->version,
            'expected_setting_version' => SitePaymentSetting::query()->whereKey($this->site->id)->sole()->version,
            'legacy_shift_id' => $snapshot->shift_id, 'legacy_close_snapshot_id' => $snapshot->id, 'expected_basis_fingerprint' => $snapshot->snapshot_fingerprint]);
        $this->batch->refresh();
    }

    protected function activateFixture(): void
    {
        $period = app(CreateBusinessPeriod::class)->handle($this->actor, 'st007-financial-period', ['start_date' => '2026-12-03', 'end_date' => '2026-12-04']);
        app(ActivateBusinessPeriod::class)->handle($this->actor, 'st007-financial-activate', ['business_period_id' => $period['document_id'], 'version' => 1]);
        app(ActivateCutover::class)->handle($this->actor, 'st007-cutover-activate', ['site_id' => $this->site->id,
            'cutover_batch_id' => $this->batch->id, 'expected_batch_version' => $this->batch->version,
            'expected_setting_version' => SitePaymentSetting::query()->whereKey($this->site->id)->sole()->version,
            'effective_business_period_id' => $period['document_id'], 'expected_basis_fingerprint' => $this->batch->legacy_basis_fingerprint]);
        $this->batch->refresh();
        config(['payments.enabled' => true]);
    }

    protected function openCash(string $amount = '0', array $sourceIds = [], string $key = 'cash-open-one'): CashSession
    {
        $opened = app(OpenShift::class)->handle($this->actor, $key, ['site_id' => $this->site->id,
            'business_period_id' => $this->batch->effective_business_period_id, 'opening' => ['opening_amount' => $amount, 'cash_source_ids' => $sourceIds]]);

        return CashSession::query()->findOrFail($opened['cash_session']['cash_session_id']);
    }

    /** @param list<string> $permissions @param list<Site>|null $sites */
    private function reader(array $permissions, ?array $sites = null): User
    {
        $role = Role::factory()->create();
        $role->permissions()->sync(Permission::query()->whereIn('code', $permissions)->pluck('id'));
        $actor = User::factory()->create();
        $actor->roles()->attach($role);
        $actor->sites()->attach(array_map(fn (Site $site) => $site->id, $sites ?? [$this->site]));

        return $actor;
    }

    /** @return array<string,mixed> */
    private function data(array $filters = []): array
    {
        return $this->getJson('/crm/payment-receipts/data?'.http_build_query($filters))->assertOk()->json();
    }

    /** @return array<string,mixed> */
    private function officeConfirmation(CashFundMovement $movement, string $actual, bool $partial = false): array
    {
        $body = $this->movementConfirmation($movement, $actual, $partial);
        unset($body['movement_id']);

        return $body;
    }

    private function recovery(string $operation, string $key): string
    {
        return '/api/office/v1/request-results?'.http_build_query(['operation' => $operation, 'site_id' => $this->site->id, 'request_key' => $key]);
    }

    private function pending(User $actor, string $operation, string $key): void
    {
        RequestResult::query()->create(['actor_user_id' => $actor->id, 'site_id' => $this->site->id, 'operation' => $operation,
            'request_key' => $key, 'payload_hash' => str_repeat('a', 64)]);
    }

    /** @return list<list<string|null>> */
    private function csvRows(string $csv): array
    {
        $parsed = array_map(fn ($line) => str_getcsv($line, ',', '"', ''), explode("\r\n", substr($csv, 3)));
        $header = array_search('Mã phiếu', array_column($parsed, 0), true);
        $this->assertIsInt($header);
        $this->assertSame(['Mã phiếu', 'Thời điểm', 'Loại phiếu', 'Nội dung', 'Người lập', 'Sạp', 'Số tiền'], $parsed[$header]);

        return array_values(array_filter(array_slice($parsed, $header + 1), fn ($row) => count($row) === 7));
    }
}
