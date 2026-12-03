<?php

namespace Tests\Feature\Payments\Cutover;

use App\Models\CashEvent;
use App\Models\CustomerSiteAccount;
use App\Models\RequestResult;
use App\Models\Shift;
use App\Models\ShiftCloseCostLot;
use App\Models\ShiftCloseSnapshot;
use App\Models\SitePaymentSetting;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\Cutover\Actions\ActivateCutover;
use App\Modules\Payments\Cutover\Actions\FreezeLegacy;
use App\Modules\Payments\Cutover\Services\CutoverState;
use App\Modules\Shifts\Actions\OpenShift;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

final class SourceIntegrityTest extends CutoverCommandTestCase
{
    public function test_freeze_rejects_open_legacy_without_claim_or_setting_transition(): void
    {
        $this->stock();
        $this->prepareCutover();
        $this->domain('CUTOVER_LEGACY_SHIFT_OPEN', fn () => app(FreezeLegacy::class)->handle($this->actor, 'freeze-open', [
            'site_id' => $this->site->id, 'cutover_batch_id' => $this->batch->id, 'expected_batch_version' => 1,
            'expected_setting_version' => 1, 'legacy_shift_id' => $this->shift, 'legacy_close_snapshot_id' => $this->shift,
            'expected_basis_fingerprint' => str_repeat('a', 64)]));
        $this->assertSame('PREPARING', $this->batch->fresh()->state);
        $this->assertSame('OPEN', Shift::query()->findOrFail($this->shift)->status);
        $this->assertFalse(RequestResult::query()->where('request_key', 'freeze-open')->exists());
        $this->postSale(); // PREPARING preserves real warehouse writes.
        $this->closeLegacy();
        $this->assertSame('LEGACY_FROZEN', $this->freezeCutover()['state']);
    }

    public function test_activation_requires_active_later_unused_period_and_does_not_initialize_unknown_customers(): void
    {
        $this->stock();
        $this->prepareCutover();
        $this->closeLegacy();
        $this->freezeCutover();
        $legacyPeriod = Shift::query()->findOrFail($this->shift)->business_period_id;
        $this->domain('CUTOVER_EFFECTIVE_PERIOD_INVALID', fn () => app(ActivateCutover::class)->handle($this->actor, 'activate-old', $this->activateInput($legacyPeriod)));
        $this->opening('0');
        $unknown = $this->nativeCustomer('UNKNOWN-BEFORE-ACTIVATION');
        $period = $this->nextCutoverPeriod();
        $this->activateCutover($period);
        $this->assertSame('0', CustomerSiteAccount::query()->where('customer_id', $this->customer->id)->sole()->balance);
        $this->assertFalse(CustomerSiteAccount::query()->where('customer_id', $unknown->id)->where('initialization_status', 'READY')->exists());
        config(['payments.enabled' => true]);
        $native = $this->nativeCustomer('NATIVE-AFTER-ACTIVATION');
        $this->assertSame('READY', CustomerSiteAccount::query()->where('customer_id', $native->id)->sole()->initialization_status);
        $this->assertSame('0', CustomerSiteAccount::query()->where('customer_id', $native->id)->sole()->balance);
        $this->assertSame(0, CashEvent::query()->count());
        $this->assertFalse(RequestResult::query()->where('request_key', 'activate-old')->exists());
    }

    public function test_latest_period_witness_rejects_an_older_close_even_when_every_timestamp_is_identical(): void
    {
        $this->stock();
        $this->prepareCutover();
        $old = $this->closeLegacy();
        $oldInput = $this->freezeInput($old);
        $period = $this->nextCutoverPeriod();
        $this->shift = app(OpenShift::class)->handle($this->actor, 'legacy-next-open', ['site_id' => $this->site->id, 'business_period_id' => $period])['document_id'];
        $count = $this->approveCount($this->saveCount($this->beginCount('legacy-next-count'), key: 'legacy-next-save'));
        $this->closeCount($count, 'legacy-next-close');
        $new = ShiftCloseSnapshot::query()->where('shift_id', $this->shift)->sole();
        $this->assertTrue($old->closed_at->equalTo($new->closed_at));
        $this->domain('CUTOVER_LEGACY_BASIS_CHANGED', fn () => app(FreezeLegacy::class)->handle($this->actor, 'freeze-old-same-clock', $oldInput));
        $this->assertSame($new->snapshot_fingerprint, $this->freezeCutover()['legacy_basis_fingerprint']);
        $this->assertFalse(RequestResult::query()->where('request_key', 'freeze-old-same-clock')->exists());
    }

    public static function corruptions(): iterable
    {
        yield 'frozen book JSON' => ['BOOK', 'CUTOVER_LEGACY_SNAPSHOT_FINGERPRINT'];
        yield 'frozen cost child' => ['COST', 'CUTOVER_LEGACY_SNAPSHOT_FINGERPRINT'];
        yield 'close result allowlist' => ['CLAIM', 'CUTOVER_LEGACY_CLOSE_CLAIM'];
        yield 'close command hash' => ['HASH', 'CUTOVER_LEGACY_CLOSE_CLAIM'];
    }

    #[DataProvider('corruptions')]
    public function test_freeze_proves_snapshot_children_and_completed_close_claim(string $kind, string $error): void
    {
        $this->stock();
        $this->prepareCutover();
        $snapshot = $this->closeLegacy();
        $input = $this->freezeInput($snapshot);
        if ($kind === 'BOOK') {
            $rows = $snapshot->book_rows;
            $rows[0]['lot_code'] = 'ALTERED-FROZEN-LABEL';
            DB::table('shift_close_snapshots')->where('id', $snapshot->id)->update(['book_rows' => json_encode($rows, JSON_THROW_ON_ERROR)]);
        } elseif ($kind === 'COST') {
            DB::table('shift_close_cost_lots')->where('id', ShiftCloseCostLot::query()->where('shift_close_snapshot_id', $snapshot->id)->firstOrFail()->id)->delete();
        } else {
            $claim = RequestResult::query()->where('operation', 'shifts.close')->where('result_reference', $snapshot->id)->sole();
            if ($kind === 'HASH') {
                DB::table('request_results')->where('id', $claim->id)->update(['payload_hash' => str_repeat('f', 64)]);
            } else {
                DB::table('request_results')->where('id', $claim->id)->update(['result_payload' => json_encode([...$claim->result_payload, 'cash_balance' => '999'], JSON_THROW_ON_ERROR)]);
            }
        }
        $this->domain($error, fn () => app(FreezeLegacy::class)->handle($this->actor, 'freeze-tampered', $input));
        $this->assertSame('PREPARING', $this->batch->fresh()->state);
        $this->assertSame(1, SitePaymentSetting::query()->whereKey($this->site->id)->sole()->version);
        $this->assertFalse(RequestResult::query()->where('request_key', 'freeze-tampered')->exists());
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_historical_prepare_and_freeze_claim_payloads_are_proven_after_activation(): void
    {
        $this->stock();
        $this->prepareCutover();
        $this->closeLegacy();
        $this->freezeCutover();
        $this->activateCutover($this->nextCutoverPeriod());
        $claim = RequestResult::query()->where('operation', 'payments.cutover.prepare')->sole();
        DB::table('request_results')->where('id', $claim->id)->update(['result_payload' => json_encode([...$claim->result_payload, 'state' => 'ACTIVE'], JSON_THROW_ON_ERROR)]);
        $this->domain('CUTOVER_CLAIM_PROOF', fn () => app(ReadSnapshot::class)->run(fn () => app(CutoverState::class)->read($this->batch->id)));
        $this->assertSame('ACTIVE', $this->batch->fresh()->state);
    }
}
