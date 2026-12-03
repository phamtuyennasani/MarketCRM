<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Checkout;

use App\Models\CashSession;
use App\Models\CustomerSiteAccount;
use App\Models\PaymentReceipt;
use App\Models\ReceiptComponent;
use App\Models\ReceivableCutoverBatch;
use App\Models\SaleSettlementSnapshot;
use App\Models\ShiftCloseSnapshot;
use App\Models\Site;
use App\Models\SitePaymentSetting;
use App\Modules\Inventory\Actions\PostOpeningBalance;
use App\Modules\Inventory\Actions\SaveOpeningBalance;
use App\Modules\Shifts\Actions\OpenShift;
use App\Support\Clock\Clock;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\CashOpeningCommand;

final class SiteIsolationTest extends CheckoutApiTestCase
{
    public function test_cn10_checkout_returns_surplus_at_second_site_without_collecting_debt_at_first_site(): void
    {
        $this->frozen();
        $this->opening('1000000', 'cn10-first-opening');
        $firstSite = $this->site;
        $firstBatch = $this->batch;
        $this->prepareSecondFrozenSite();
        $this->opening('0', 'cn10-second-zero-opening');
        $this->activateFixture();
        $firstCash = $this->activateFirstSiteFixture($firstSite, $firstBatch);
        $this->checkoutCash = $this->openCash(key: 'cn10-second-cash-open');
        $this->shift = $this->checkoutCash->shift_id;
        $this->authenticateApiDevice($this->actor);
        $firstAccount = CustomerSiteAccount::query()->where('customer_id', $this->customer->id)->where('site_id', $firstSite->id)->sole();
        $secondAccount = CustomerSiteAccount::query()->where('customer_id', $this->customer->id)->where('site_id', $this->site->id)->sole();
        $this->assertNotSame($firstAccount->id, $secondAccount->id);
        $this->assertSame('1000000', $firstAccount->balance);
        $this->assertSame('0', $secondAccount->balance);
        $firstSiteBefore = $this->siteRows($firstSite->id);
        $beforePreview = $this->rowHashes(allowHttpUsage: true);
        $input = $this->checkoutInput('700000');
        $preview = $this->postJson('/api/v1/sales/preview', $input)->assertOk()
            ->assertJsonPath('data.total_amount', '400000')->assertJsonPath('data.settlement.account_id', $secondAccount->id)
            ->assertJsonPath('data.settlement.debt_before', '0')->assertJsonPath('data.settlement.debt_after', '0')
            ->assertJsonPath('data.settlement.paid_at_checkout', '400000')->assertJsonPath('data.settlement.debt_collection_amount', '0')
            ->assertJsonPath('data.settlement.change_amount', '300000')->assertJsonPath('data.settlement.retained_amount', '400000');
        $this->assertSame($beforePreview, $this->rowHashes(allowHttpUsage: true));
        $result = $this->postJson('/api/v1/sales', [...$input, 'preview_token' => $preview->json('data.preview_token')],
            ['Idempotency-Key' => 'cn10-second-site-checkout'])->assertOk()
            ->assertJsonPath('site_id', $this->site->id)->assertJsonPath('payment_status_at_checkout', 'PAID')
            ->assertJsonPath('paid_at_checkout', '400000')->assertJsonPath('debt_collection_amount', '0')
            ->assertJsonPath('change_amount', '300000')->assertJsonPath('retained_amount', '400000')->json();
        $this->assertSame($firstSiteBefore, $this->siteRows($firstSite->id));
        $this->assertSame('1000000', $firstAccount->fresh()->balance);
        $this->assertSame('0', $secondAccount->fresh()->balance);
        $this->assertSame('0', $firstCash->fresh()->posted_balance);
        $this->assertSame('400000', $this->checkoutCash->fresh()->posted_balance);
        $this->assertDatabaseCount('customers', 1);
        $this->assertDatabaseCount('customer_site_accounts', 2);
        $this->assertDatabaseCount('opening_receivables', 2);
        $this->assertDatabaseCount('receivable_entries', 2);
        $this->assertSame(0, DB::table('receivable_entries')->whereIn('entry_type', ['SALE_CREDIT', 'DEBT_COLLECTION'])->count());
        $receipt = PaymentReceipt::query()->sole();
        $this->assertSame($this->site->id, $receipt->site_id);
        $this->assertSame($this->customer->id, $receipt->customer_id);
        $this->assertSame($result['document_id'], $receipt->sale_id);
        $this->assertSame('CHECKOUT', $receipt->kind);
        $this->assertSame('300000', $receipt->change_amount);
        $this->assertSame([['kind' => 'CURRENT_SALE', 'amount' => '400000']], ReceiptComponent::query()->get(['kind', 'amount'])->toArray());
        $snapshot = SaleSettlementSnapshot::query()->sole();
        $this->assertSame($secondAccount->id, $snapshot->account_id);
        $this->assertSame('0', $snapshot->debt_before);
        $this->assertSame('0', $snapshot->debt_after);
        $this->assertSame('0', $snapshot->debt_collection_amount);
        $this->getJson('/api/v1/payment-receipts/'.$receipt->id)->assertOk()
            ->assertJsonPath('data.site_id', $this->site->id)->assertJsonPath('data.debt_before', '0')
            ->assertJsonPath('data.debt_after', '0')->assertJsonPath('data.change_amount', '300000');
        foreach (['crm:reconcile-inventory', 'crm:reconcile-cash', 'crm:reconcile-receivables'] as $command) {
            $this->assertSame(0, Artisan::call($command), Artisan::output());
        }
    }

    private function prepareSecondFrozenSite(): void
    {
        $legacyPeriodId = $this->batch->legacy_business_period_id;
        $this->site = Site::factory()->create(['code' => 'CN10-SECOND', 'name' => 'Điểm thứ hai không có nợ']);
        $this->actor->sites()->attach($this->site);
        $opening = app(SaveOpeningBalance::class)->handle($this->actor, 'cn10-second-stock-save', [
            'site_id' => $this->site->id, 'code' => 'CN10-SECOND-STOCK', 'opening_at' => '2026-12-01T16:00:00Z',
            'count_confirmed' => true, 'counted_total_qty' => '38', 'lines' => [
                ['lot_code' => 'CN10-SECOND-A', 'product_id' => $this->product->id, 'condition' => 'SELLABLE', 'qty' => '8', 'origin_received_at' => '2026-11-20T01:00:00Z'],
                ['lot_code' => 'CN10-SECOND-B', 'product_id' => $this->product->id, 'condition' => 'SELLABLE', 'qty' => '30', 'origin_received_at' => '2026-11-21T01:00:00Z'],
            ],
        ]);
        app(PostOpeningBalance::class)->handle($this->actor, 'cn10-second-stock-post', ['opening_balance_id' => $opening['document_id'], 'version' => 1]);
        $this->shift = app(OpenShift::class)->handle($this->actor, 'cn10-second-legacy-shift', ['site_id' => $this->site->id, 'business_period_id' => $legacyPeriodId])['document_id'];
        $count = $this->saveCount($this->beginCount('cn10-second-count-begin'), key: 'cn10-second-count-save');
        $this->closeCount($this->approveCount($count), 'cn10-second-count-close');
        $snapshot = ShiftCloseSnapshot::query()->where('shift_id', $this->shift)->sole();
        $this->batch = ReceivableCutoverBatch::query()->create([
            'site_id' => $this->site->id, 'code' => 'CN10-SECOND-CUTOVER', 'state' => 'LEGACY_FROZEN', 'version' => 1,
            'final_cutoff_at' => app(Clock::class)->now(), 'legacy_shift_id' => $this->shift,
            'legacy_business_period_id' => $snapshot->business_period_id, 'legacy_close_snapshot_id' => $snapshot->id,
            'legacy_basis_fingerprint' => $snapshot->snapshot_fingerprint, 'source_note' => 'Fixture nợ đầu tại điểm thứ hai đã đối chiếu.',
            'created_by' => $this->actor->id, 'frozen_by' => $this->actor->id, 'frozen_at' => app(Clock::class)->now(),
        ]);
        SitePaymentSetting::query()->create(['site_id' => $this->site->id, 'enabled' => false, 'cutover_batch_id' => $this->batch->id, 'version' => 1]);
    }

    /** Test-only B19 operational metadata; both legacy closes/openings are actual commands. */
    private function activateFirstSiteFixture(Site $site, ReceivableCutoverBatch $batch): CashSession
    {
        DB::transaction(function () use ($site, $batch): void {
            $epoch = (string) Str::uuid();
            $batch->fill(['state' => 'ACTIVE', 'version' => $batch->version + 1, 'activation_epoch_id' => $epoch,
                'activated_by' => $this->actor->id, 'activated_at' => app(Clock::class)->now(), 'effective_business_period_id' => $this->batch->effective_business_period_id])->save();
            SitePaymentSetting::query()->where('site_id', $site->id)->sole()->fill(['enabled' => true, 'version' => 2,
                'activation_epoch_id' => $epoch, 'activated_by' => $this->actor->id, 'activated_at' => app(Clock::class)->now()])->save();
        });
        $result = app(CashOpeningCommand::class)->handle($this->actor, 'cn10-first-cash-open', $site->id,
            $this->batch->effective_business_period_id, ['opening_amount' => '0', 'cash_source_ids' => []]);

        return CashSession::query()->whereKey($result['cash_session_id'])->firstOrFail();
    }

    /** @return array<string,list<string>> */
    private function siteRows(string $siteId): array
    {
        $result = [];
        foreach (['customer_site_accounts', 'receivable_entries', 'opening_receivables', 'payment_receipts', 'sale_settlement_snapshots', 'cash_events', 'cash_sessions', 'sales'] as $table) {
            $rows = DB::table($table)->where('site_id', $siteId)->get()->map(static function ($record): string {
                $row = (array) $record;
                ksort($row, SORT_STRING);

                return json_encode($row, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            })->all();
            sort($rows, SORT_STRING);
            $result[$table] = $rows;
        }

        return $result;
    }
}
