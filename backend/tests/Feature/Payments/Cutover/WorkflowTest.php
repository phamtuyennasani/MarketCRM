<?php

namespace Tests\Feature\Payments\Cutover;

use App\Models\CashSession;
use App\Models\CustomerSiteAccount;
use App\Models\RequestResult;
use App\Models\SitePaymentSetting;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\Cutover\Actions\ActivateCutover;
use App\Modules\Payments\Cutover\Actions\PrepareCutover;
use App\Modules\Payments\Cutover\Services\CutoverState;
use App\Modules\Shifts\Actions\OpenShift;
use Illuminate\Support\Facades\DB;

final class WorkflowTest extends CutoverCommandTestCase
{
    public function test_actual_prepare_stock_close_freeze_explicit_opening_activate_and_public_cash_open(): void
    {
        $prepared = $this->prepareCutover();
        $this->assertSame('PREPARING', $prepared['state']);
        $this->stock();
        $snapshot = $this->closeLegacy();
        $frozen = $this->freezeCutover();
        $this->assertSame('LEGACY_FROZEN', $frozen['state']);
        $this->assertSame($snapshot->snapshot_fingerprint, $frozen['legacy_basis_fingerprint']);
        $this->opening('125000');
        $periodId = $this->nextCutoverPeriod();
        $activationInput = $this->activateInput($periodId);
        $active = $this->activateCutover($periodId);
        $this->assertTrue(SitePaymentSetting::query()->whereKey($this->site->id)->sole()->enabled);
        $this->assertSame('125000', CustomerSiteAccount::query()->where('customer_id', $this->customer->id)->sole()->balance);
        $this->assertSame($active['activation_epoch_id'], $this->batch->activation_epoch_id);
        config(['payments.enabled' => true]);
        $input = ['site_id' => $this->site->id, 'business_period_id' => $periodId, 'opening' => ['opening_amount' => '0', 'cash_source_ids' => []]];
        $opened = app(OpenShift::class)->handle($this->actor, 'cutover-public-open', $input);
        $this->assertSame('STOCK_AND_CASH', $opened['operating_mode']);
        $this->assertSame('0', $opened['cash_session']['posted_balance']);
        $this->assertSame(1, $opened['cash_session']['version']);
        $this->assertSame(1, CashSession::query()->count());
        $this->assertCommandResultSame($opened, app(OpenShift::class)->handle($this->actor, 'cutover-public-open', $input));
        $this->assertCommandResultSame($active, app(ActivateCutover::class)->handle($this->actor, 'cutover-activate', $activationInput));
        $this->assertCommandResultSame($prepared, app(PrepareCutover::class)->handle($this->actor, 'cutover-prepare', ['site_id' => $this->site->id,
            'code' => 'CUTOVER-PUBLIC', 'proposed_cutoff_at' => '2026-12-02T16:00:00.000001+07:00', 'source_note' => 'Đã kiểm tra sổ đối chiếu thực tế.']));
        $proof = app(ReadSnapshot::class)->run(fn () => app(CutoverState::class)->read($this->batch->id));
        $this->assertCount(3, $proof['claims']);
        $this->assertSame(3, RequestResult::query()->where('operation', 'like', 'payments.cutover.%')->count());
        $this->assertSame(0, DB::transactionLevel());
    }
}
