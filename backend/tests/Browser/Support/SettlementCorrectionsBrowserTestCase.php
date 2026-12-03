<?php

namespace Tests\Browser\Support;

use App\Models\BusinessPeriod;
use App\Models\CashSession;
use App\Models\Customer;
use App\Models\PaymentReceipt;
use App\Models\ReceivableCutoverBatch;
use App\Models\ShiftCloseSnapshot;
use App\Models\SitePaymentSetting;
use App\Models\StockCount;
use App\Modules\Inventory\Actions\ApproveStockCount;
use App\Modules\Inventory\Actions\BeginStockCount;
use App\Modules\Inventory\Actions\SaveStockCount;
use App\Modules\Inventory\Actions\SubmitStockCount;
use App\Modules\Payments\Actions\CollectDebt;
use App\Modules\Payments\Actions\PreviewDebtCollection;
use App\Modules\Receivables\Actions\PostOpeningReceivable;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CloseShift;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use App\Support\Clock\Clock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use Tests\Support\CashOpeningCommand;

/** Core close and opening/collection are real commands; B19 activation metadata remains test-only. */
abstract class SettlementCorrectionsBrowserTestCase extends SalesBrowserTestCase
{
    protected Customer $wrongCustomer;

    protected Customer $correctCustomer;

    protected ReceivableCutoverBatch $batch;

    protected CashSession $cash;

    protected PaymentReceipt $receipt;

    protected function ready(Browser $browser, string $dusk): void
    {
        parent::ready($browser, $dusk);
        // A newly navigated page must own the native input target, even when
        // document.hasFocus() was already true before WebDriver cleared input.
        $this->activateBrowser($browser);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('full', config('crm.schema_profile'));
        $this->assertTrue(config('payments.enabled'));
        $this->wrongCustomer = Customer::factory()->create(['code' => 'WEB-B15-WRONG', 'name' => 'Khách đã thu nhầm']);
        $this->correctCustomer = Customer::factory()->create(['code' => 'WEB-B15-CORRECT', 'name' => 'Khách đúng cần phân bổ']);
        $this->prepareCorrectionCash();
        $input = ['site_id' => $this->site->id, 'expected_shift_id' => $this->shiftId, 'customer_id' => $this->wrongCustomer->id, 'amount_tendered' => '300000'];
        $token = app(PreviewDebtCollection::class)->handle($this->actor, $input)['preview_token'];
        $result = app(CollectDebt::class)->handle($this->actor, 'web-b15-original-collection', [...$input, 'preview_token' => $token]);
        $this->receipt = PaymentReceipt::query()->findOrFail($result['receipt_id']);
    }

    protected function prepareCorrectionCash(): void
    {
        $result = app(BeginStockCount::class)->handle($this->actor, 'web-b15-count-begin', ['site_id' => $this->site->id, 'expected_shift_id' => $this->shiftId, 'version' => 1]);
        $count = StockCount::query()->whereKey($result['document_id'])->firstOrFail();
        $lines = $count->lines()->orderBy('line_no')->get()->map(fn ($line) => ['id' => $line->id, 'actual_qty' => $line->book_qty, 'new_waste_qty' => '0'])->all();
        app(SaveStockCount::class)->handle($this->actor, $count->id, 'web-b15-count-save', ['version' => $count->version, 'lines' => $lines]);
        $count->refresh();
        app(SubmitStockCount::class)->handle($this->actor, $count->id, 'web-b15-count-submit', ['version' => $count->version]);
        $count->refresh();
        app(ApproveStockCount::class)->handle($this->actor, $count->id, 'web-b15-count-approve', ['version' => $count->version]);
        $count->refresh();
        app(CloseShift::class)->handle($this->actor, $this->shiftId, 'web-b15-count-close', ['version' => 2, 'stock_count_id' => $count->id, 'stock_count_version' => $count->version]);
        $snapshot = ShiftCloseSnapshot::query()->where('shift_id', $this->shiftId)->sole();
        $this->batch = ReceivableCutoverBatch::query()->create(['site_id' => $this->site->id, 'code' => 'WEB-B15-CUTOVER', 'state' => 'LEGACY_FROZEN',
            'version' => 1, 'final_cutoff_at' => app(Clock::class)->now(), 'legacy_shift_id' => $this->shiftId,
            'legacy_business_period_id' => $snapshot->business_period_id, 'legacy_close_snapshot_id' => $snapshot->id,
            'legacy_basis_fingerprint' => $snapshot->snapshot_fingerprint, 'source_note' => 'Fixture sổ cũ đã đối chiếu; không phải thao tác kích hoạt công khai.',
            'created_by' => $this->actor->id, 'frozen_by' => $this->actor->id, 'frozen_at' => app(Clock::class)->now()]);
        SitePaymentSetting::query()->create(['site_id' => $this->site->id, 'enabled' => false, 'cutover_batch_id' => $this->batch->id, 'version' => 1]);
        app(PostOpeningReceivable::class)->handle($this->actor, 'web-b15-opening-debt', ['customer_id' => $this->wrongCustomer->id, 'site_id' => $this->site->id, 'version' => 0,
            'cutover_batch_id' => $this->batch->id, 'batch_version' => 1, 'cutoff_at' => $this->batch->final_cutoff_at->format('Y-m-d\TH:i:s.u\Z'),
            'legacy_basis_fingerprint' => $this->batch->legacy_basis_fingerprint, 'opening_amount' => '1000000', 'code' => 'WEB-B15-OPENING', 'source_note' => 'Đã đối chiếu nợ sổ cũ tại mốc khóa.']);
        app(PostOpeningReceivable::class)->handle($this->actor, 'web-b15-opening-correct', ['customer_id' => $this->correctCustomer->id, 'site_id' => $this->site->id, 'version' => 0,
            'cutover_batch_id' => $this->batch->id, 'batch_version' => 1, 'cutoff_at' => $this->batch->final_cutoff_at->format('Y-m-d\TH:i:s.u\Z'),
            'legacy_basis_fingerprint' => $this->batch->legacy_basis_fingerprint,
            'opening_amount' => str_contains($this->name(), 'cn32') ? '100000' : '1000000',
            'code' => 'WEB-B15-OPENING-CORRECT', 'source_note' => 'Đối chiếu nợ khách đúng trước mốc kích hoạt.',
        ]);
        $old = BusinessPeriod::query()->findOrFail($this->batch->legacy_business_period_id);
        $next = $old->start_date->addDay();
        $period = app(CreateBusinessPeriod::class)->handle($this->actor, 'web-b15-next-period', ['start_date' => $next->format('Y-m-d'), 'end_date' => $next->addDay()->format('Y-m-d')]);
        app(ActivateBusinessPeriod::class)->handle($this->actor, 'web-b15-next-period-active', ['business_period_id' => $period['document_id'], 'version' => 1]);
        DB::transaction(function () use ($period): void {
            $epoch = (string) Str::uuid();
            $this->batch->fill(['state' => 'ACTIVE', 'version' => 2, 'activation_epoch_id' => $epoch, 'activated_by' => $this->actor->id,
                'activated_at' => app(Clock::class)->now(), 'effective_business_period_id' => $period['document_id']])->save();
            SitePaymentSetting::query()->where('site_id', $this->site->id)->firstOrFail()->fill(['enabled' => true,
                'activation_epoch_id' => $epoch, 'activated_by' => $this->actor->id, 'activated_at' => app(Clock::class)->now(), 'version' => 2])->save();
        });
        $opened = app(CashOpeningCommand::class)->handle($this->actor, 'web-b15-cash-open', $this->site->id,
            $this->batch->effective_business_period_id, ['opening_amount' => '0', 'cash_source_ids' => []]);
        $this->cash = CashSession::query()->whereKey($opened['cash_session_id'])->firstOrFail();
        $this->shiftId = $this->cash->shift_id;
    }
}
