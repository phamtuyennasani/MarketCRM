<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Services;

use App\Models\CustomerSiteAccount;
use App\Models\ReceivableCutoverBatch;
use App\Models\RequestResult;
use App\Models\ReturnFinancialResolution;
use App\Models\Sale;
use App\Models\SaleCorrection;
use App\Models\SaleReturn;
use App\Models\SaleSettlementSnapshot;
use App\Models\Shift;
use App\Models\SitePaymentSetting;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\Contracts\SaleReturnFinancialBridge;
use App\Modules\Payments\Corrections\Services\EffectiveReceiptState;
use App\Modules\Payments\Refunds\Actions\ReturnResolutionPosting;
use App\Modules\Payments\Refunds\Data\RefundLockIds;
use App\Modules\Payments\Refunds\Notifications\RefundNotifications;
use App\Modules\Payments\Refunds\Support\RefundGuard as Guard;
use App\Modules\Payments\Sources\PaymentSourceProof;
use App\Support\Commands\CanonicalPayload;
use App\Support\Commands\CommandContext;
use App\Support\Errors\DomainError;
use Illuminate\Support\Facades\DB;

final class FullSaleReturnFinancialBridge implements SaleReturnFinancialBridge
{
    public function __construct(private Access $access, private RefundContexts $contexts, private ReadSnapshot $snapshots,
        private EffectiveReceiptState $receipts, private PaymentSourceProof $payments,
        private ReturnFinancialState $returns, private ReturnResolutionPosting $posting, private RefundNotifications $notifications) {}

    public function prepare(User $actor, string $siteId, string $shiftId, string $saleId, string $kind,
        bool $lock = false, string $connection = 'mysql'): ?array
    {
        $shift = Shift::on($connection)->select(['id', 'operating_mode'])->whereKey($shiftId)->where('site_id', $siteId)->first();
        if ($shift?->operating_mode === 'STOCK_ONLY') {
            $setting = SitePaymentSetting::on($connection)->where('site_id', $siteId)->when($lock, fn ($q) => $q->lockForUpdate())->first();
            $batch = $setting?->cutover_batch_id === null ? null : ReceivableCutoverBatch::on($connection)
                ->whereKey($setting->cutover_batch_id)->when($lock, fn ($q) => $q->lockForUpdate())->first();
            if (in_array($batch?->state, ['ACTIVE', 'LEGACY_FROZEN'], true)) {
                throw new DomainError('OPERATING_MODE_UNSUPPORTED', 'Điểm đã chuyển sổ; dùng ca tiền hiện tại để nhận trả.', 409);
            }

            return null;
        }
        if ($shift === null || $shift->operating_mode !== 'STOCK_AND_CASH') {
            return null; // The stock preparation reports the precise missing/unsupported Shift error.
        }
        if (! in_array($kind, ['RETURN', 'VOID'], true)) {
            throw new DomainError('OPERATING_MODE_UNSUPPORTED', 'Sửa giá đơn tiền cần quy trình tài chính riêng.', 409);
        }
        [$site, $current, $cash, $epoch] = $this->contexts->open($actor, $siteId, $shiftId, 'payments.view', $lock, $connection);
        $discover = fn () => $this->discovery($siteId, $saleId, $lock ? 'mysql_report' : $connection);
        $before = $lock ? $this->snapshots->run($discover) : $discover();
        $accounts = $this->contexts->lockDiscoveredAccounts($actor, $before['lock_ids'], $lock, $connection);
        $facts = $lock ? $this->discovery($siteId, $saleId, $connection, true) : $before;
        if (! Guard::same($before, $facts)) {
            throw new DomainError('REFUND_CONTEXT_CHANGED', 'Căn cứ thanh toán hoặc xử lý trả của đơn đã đổi. Xem trước lại.', 409);
        }
        $this->access->authorize($actor, 'payments.view', $siteId);

        return ['schema' => 1, 'site_id' => $site->id, 'shift_id' => $current->id, 'cash_session_id' => $cash->id,
            'activation_epoch_id' => $epoch, 'source' => (new CanonicalPayload)->hash($facts),
            'account_versions' => array_values(array_map(static fn (CustomerSiteAccount $a): array => ['id' => $a->id, 'version' => $a->version], $accounts))];
    }

    public function register(User $actor, Shift $shift, string $kind, string $sourceId, string $reason, CommandContext $command): ?string
    {
        if ($shift->operating_mode !== 'STOCK_AND_CASH') {
            return null;
        }
        Guard::check(in_array($kind, ['RETURN', 'VOID'], true), 'REFUND_SOURCE_KIND');
        $facts = $this->returns->registrationWhilePosting($kind, $sourceId, $command);
        $resolution = $this->posting->register($actor, $facts, $reason, $command);
        $this->notifications->requested($resolution, $command);

        return $resolution->id;
    }

    public function authorizeResult(User $actor, array $result, CommandContext $command): void
    {
        if (! array_key_exists('financial_resolution_id', $result)) {
            $source = match ($command->operation) {
                'sales.return.receive' => SaleReturn::query()->select(['id', 'shift_id'])->whereKey($result['document_id'])->firstOrFail(),
                'sales.void' => SaleCorrection::query()->select(['id', 'shift_id'])->whereKey($result['document_id'])->firstOrFail(),
                default => null,
            };
            if ($source !== null && Shift::query()->whereKey($source->shift_id)->where('operating_mode', 'STOCK_AND_CASH')->exists()) {
                throw new DomainError('RETURN_RESOLUTION_MISSING', 'Chứng từ trả/đảo ca tiền thiếu yêu cầu duyệt tài chính đã liên kết.', 409);
            }

            return;
        }
        $this->access->authorize($actor, 'payments.view', $command->siteId);
        $this->access->authorize($actor, 'sales.view', $command->siteId);
        $resolution = ReturnFinancialResolution::query()->whereKey($result['financial_resolution_id'])->where('site_id', $command->siteId)
            ->where('source_id', $result['document_id'])->firstOrFail();
        $claim = RequestResult::query()->where('operation', $command->operation)->where('request_key', $command->requestKey)
            ->where('actor_user_id', $actor->id)->where('site_id', $command->siteId)->firstOrFail();
        if (DB::transactionLevel() > 0 && $claim->posted_at === null) {
            $this->returns->assertPosting($resolution->id, $command);
        } else {
            $this->snapshots->run(fn () => $this->returns->read($resolution->id));
        }
    }

    /** @return array<string,mixed> */
    private function discovery(string $siteId, string $saleId, string $connection, bool $lock = false): array
    {
        $sale = Sale::on($connection)->whereKey($saleId)->where('site_id', $siteId)->firstOrFail();
        $snapshot = SaleSettlementSnapshot::on($connection)->where('sale_id', $saleId)->where('site_id', $siteId)->first();
        $sourceShift = Shift::on($connection)->whereKey($sale->shift_id)->firstOrFail();
        Guard::check(($sourceShift->operating_mode === 'STOCK_ONLY') === ($snapshot === null), 'RETURN_PAYMENT_BASIS_MISSING');
        if ($snapshot !== null) {
            $this->payments->settlement($snapshot, 'POSTED');
        }
        $receipt = $snapshot?->receipt_id === null ? null : $this->receipts->read($snapshot->receipt_id, $connection, $lock);
        $db = DB::connection($connection);
        $accountIds = array_filter([$snapshot?->account_id,
            ...($snapshot?->receipt_id === null ? [] : $db->table('settlement_correction_account_effects')->where('receipt_id', $snapshot->receipt_id)->pluck('account_id')->all()),
            ...($snapshot?->receipt_id === null ? [] : $db->table('settlement_correction_segments')->where('receipt_id', $snapshot->receipt_id)->pluck('account_id')->all()),
        ]);
        $accounts = CustomerSiteAccount::on($connection)->where('site_id', $siteId)->where(function ($query) use ($sale, $accountIds): void {
            $query->whereIn('id', $accountIds);
            if ($sale->customer_id !== null) {
                $query->orWhere('customer_id', $sale->customer_id);
            }
        })->orderBy('id')->get();
        $ids = RefundLockIds::normalize(['site_id' => $siteId, 'sale_ids' => [$saleId],
            'customer_ids' => array_values(array_unique(array_filter([$sale->customer_id, ...$accounts->pluck('customer_id')->all()]))),
            'account_ids' => $accounts->pluck('id')->all(), 'receipt_ids' => $snapshot?->receipt_id === null ? [] : [$snapshot->receipt_id]]);
        $decisions = [];
        foreach (ReturnFinancialResolution::on($connection)->where('sale_id', $saleId)->where('site_id', $siteId)->orderBy('id')->get() as $resolution) {
            $decision = $this->returns->read($resolution->id, $connection, $lock);
            $ids = RefundLockIds::merge($ids, $decision->lockIds);
            $decisions[] = $decision->fingerprint;
        }

        return ['lock_ids' => $ids, 'snapshot' => $snapshot?->attributesToArray(), 'receipt' => $receipt?->fingerprint, 'resolutions' => $decisions];
    }
}
