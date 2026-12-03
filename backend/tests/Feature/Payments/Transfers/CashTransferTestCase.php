<?php

namespace Tests\Feature\Payments\Transfers;

use App\Models\ReceivableCutoverBatch;
use App\Models\Role;
use App\Models\ShiftCloseSnapshot;
use App\Models\SitePaymentSetting;
use App\Models\User;
use App\Modules\Cash\Actions\ConfirmCashSource;
use App\Modules\Payments\Cutover\Actions\ActivateCutover;
use App\Modules\Payments\Cutover\Actions\FreezeLegacy;
use App\Modules\Payments\Cutover\Actions\PrepareCutover;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use App\Modules\Shifts\Actions\OpenShift;
use App\Support\Clock\Clock;
use App\Support\Commands\CanonicalPayload;
use DateTimeImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Core\TransferCompensations\TransferCompensationTestCase;
use Tests\Unit\Shared\FrozenClock;

/** Both CASH endpoints are admitted by real B19 cutover and public shifts.open. */
abstract class CashTransferTestCase extends TransferCompensationTestCase
{
    protected bool $sourceCash = true;

    protected bool $destinationCash = true;

    /** @param list<string> $quantities */
    protected function transferStock(array $quantities = ['20']): void
    {
        config(['payments.enabled' => false]);
        parent::transferStock($quantities);
        $sourceSite = $this->site;
        $sites = [$sourceSite, $this->destination];
        $shifts = [$this->shift, $this->destinationShift];
        $cashModes = [$this->sourceCash, $this->destinationCash];
        $batches = [];
        foreach ($sites as $index => $site) {
            $this->site = $site;
            $this->shift = $shifts[$index];
            $count = $this->approveCount($this->saveCount($this->beginCount('cash-transfer-begin-'.$index), key: 'cash-transfer-save-'.$index));
            $this->closeCount($count, 'cash-transfer-close-'.$index);
            if (! $cashModes[$index]) {
                continue;
            }
            $prepared = app(PrepareCutover::class)->handle($this->actor, 'cash-transfer-prepare-'.$index,
                ['site_id' => $site->id, 'code' => 'CASH-TRANSFER-'.$index, 'source_note' => 'Đã đối chiếu sổ cũ, mở ca tiền để kiểm tra kho.']);
            $snapshot = ShiftCloseSnapshot::query()->where('shift_id', $this->shift)->sole();
            app(FreezeLegacy::class)->handle($this->actor, 'cash-transfer-freeze-'.$index, [
                'site_id' => $site->id, 'cutover_batch_id' => $prepared['document_id'], 'expected_batch_version' => 1,
                'expected_setting_version' => SitePaymentSetting::query()->whereKey($site->id)->sole()->version,
                'legacy_shift_id' => $this->shift, 'legacy_close_snapshot_id' => $snapshot->id,
                'expected_basis_fingerprint' => $snapshot->snapshot_fingerprint,
            ]);
            $batches[$index] = ReceivableCutoverBatch::query()->whereKey($prepared['document_id'])->sole();
        }
        $period = app(CreateBusinessPeriod::class)->handle($this->actor, 'cash-transfer-next-period', ['start_date' => '2026-12-03', 'end_date' => '2026-12-04']);
        app(ActivateBusinessPeriod::class)->handle($this->actor, 'cash-transfer-activate-period', ['business_period_id' => $period['document_id'], 'version' => 1]);
        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-03T10:00:00.123456Z')));
        foreach ($batches as $index => $batch) {
            app(ActivateCutover::class)->handle($this->actor, 'cash-transfer-activate-'.$index, [
                'site_id' => $sites[$index]->id, 'cutover_batch_id' => $batch->id, 'expected_batch_version' => $batch->version,
                'expected_setting_version' => SitePaymentSetting::query()->whereKey($sites[$index]->id)->sole()->version,
                'effective_business_period_id' => $period['document_id'], 'expected_basis_fingerprint' => $batch->legacy_basis_fingerprint,
            ]);
        }
        config(['payments.enabled' => true]);
        $giver = User::factory()->create();
        $giver->roles()->attach(Role::query()->where('code', 'manager')->sole());
        $giver->sites()->attach(array_map(fn ($site): string => $site->id, $sites));
        foreach ($sites as $index => $site) {
            $amount = $index === 0 ? '100000' : '200000';
            $source = $cashModes[$index] ? app(ConfirmCashSource::class)->handle($this->actor, 'cash-transfer-source-'.$index, [
                'site_id' => $site->id, 'code' => 'CASH-TRANSFER-SOURCE-'.$index, 'confirmed_amount' => $amount,
                'giver_id' => $giver->id, 'receiver_id' => $this->actor->id, 'evidence_note' => 'Người nhận đã đếm đủ quỹ thật trước mở ca.',
            ]) : null;
            $opened = app(OpenShift::class)->handle($this->actor, 'cash-transfer-public-open-'.$index,
                ['site_id' => $site->id, 'business_period_id' => $period['document_id'],
                    ...($source !== null ? ['opening' => ['opening_amount' => $amount, 'cash_source_ids' => [$source['document_id']]]] : [])]);
            $this->assertSame($cashModes[$index] ? 'STOCK_AND_CASH' : 'STOCK_ONLY', $opened['operating_mode']);
            $this->assertSame(1, $opened['version']);
            if ($cashModes[$index]) {
                $this->assertSame($amount, $opened['cash_session']['posted_balance']);
                $this->assertSame('1', $opened['cash_session']['last_sequence']);
            }
            $shifts[$index] = $opened['document_id'];
        }
        $this->site = $sourceSite;
        $this->shift = $shifts[0];
        $this->destinationShift = $shifts[1];
    }

    protected function financialDigest(): string
    {
        $rows = [];
        foreach (['cash_sessions', 'cash_events', 'cash_sources', 'cash_source_uses', 'customer_site_accounts', 'receivable_entries',
            'payment_receipts', 'sale_settlement_snapshots', 'refund_obligations', 'refund_payout_intents', 'refund_payouts'] as $table) {
            $rows[$table] = DB::table($table)->orderBy('id')->get()->map(fn ($row): array => (array) $row)->all();
        }

        return app(CanonicalPayload::class)->hash($rows);
    }

    protected function assertAllReconcile(): void
    {
        foreach (['crm:reconcile-inventory', 'crm:reconcile-receivables', 'crm:reconcile-cash', 'crm:reconcile-settlement-corrections', 'crm:reconcile-refunds'] as $command) {
            $this->assertSame(0, Artisan::call($command), $command.' '.Artisan::output());
        }
        $this->assertSame(0, DB::transactionLevel());
        $this->assertSame(1, (int) DB::selectOne('SELECT @@SESSION.foreign_key_checks AS value')->value);
    }
}
