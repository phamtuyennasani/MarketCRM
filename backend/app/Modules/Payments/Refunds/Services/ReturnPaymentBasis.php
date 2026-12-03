<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Services;

use App\Models\SaleSettlementSnapshot;
use App\Modules\Payments\Corrections\Services\ReceiptCreationState;
use App\Modules\Payments\Refunds\Data\RefundLockIds;
use App\Modules\Payments\Refunds\Data\ReturnRegistrationFacts;
use App\Modules\Payments\Refunds\Queries\RefundRows;
use App\Modules\Payments\Refunds\Support\RefundGuard as Guard;
use App\Modules\Payments\Sources\PaymentSourceProof;
use App\Support\Commands\CanonicalPayload;

/** Checkout provenance is immutable; effective receipt money is selected from a proven historical revision. */
final class ReturnPaymentBasis
{
    public function __construct(private RefundRows $rows, private ReceiptCreationState $receipts,
        private PaymentSourceProof $payments, private CanonicalPayload $payloads) {}

    public function registration(ReturnRegistrationFacts $stock, string $connection = 'mysql_report', bool $lock = false): ReturnRegistrationFacts
    {
        $state = $this->read($stock->body['sale_id'], $connection, $lock);
        $basis = $state['payment_basis'];

        return new ReturnRegistrationFacts([...$stock->body, 'payment_basis' => [
            'basis_kind' => $basis['mode'] === 'KNOWN_PAYMENT' ? 'KNOWN_PAYMENT' : 'LEGACY',
            'sale_settlement_snapshot_id' => $basis['sale_settlement_snapshot_id'],
            'payment_receipt_id' => $basis['payment_receipt_id'], 'account_id' => $basis['account_id']]],
            RefundLockIds::merge($stock->lockIds, $state['lock_ids']));
    }

    /** @return array{payment_basis:array<string,mixed>,account:array<string,mixed>|null,lock_ids:array<string,mixed>} */
    public function read(string $saleId, string $connection = 'mysql_report', bool $lock = false, ?int $sourceVersion = null): array
    {
        $sale = $this->rows->row('sales', $saleId, $connection, $lock);
        $shift = $this->rows->row('shifts', $sale['shift_id'], $connection, $lock);
        $snapshots = $this->rows->read('sale_settlement_snapshots', $connection, ['sale_id' => $saleId], lock: $lock);
        Guard::check(count($snapshots) <= 1 && (($shift['operating_mode'] === 'STOCK_ONLY') === ($snapshots === [])), 'RETURN_PAYMENT_BASIS_MISSING');
        $accounts = $sale['customer_id'] === null ? [] : $this->rows->read('customer_site_accounts', $connection,
            ['site_id' => $sale['site_id'], 'customer_id' => $sale['customer_id']], lock: $lock);
        Guard::check(count($accounts) <= 1, 'RETURN_ACCOUNT_SCOPE');
        $account = $accounts[0] ?? null;
        $ids = RefundLockIds::normalize(['site_id' => $sale['site_id'], 'sale_ids' => [$saleId],
            'customer_ids' => $sale['customer_id'] === null ? [] : [$sale['customer_id']], 'account_ids' => $account === null ? [] : [$account['id']]]);
        if ($snapshots === []) {
            Guard::check($shift['operating_mode'] === 'STOCK_ONLY' && $sourceVersion === null, 'RETURN_PAYMENT_BASIS_MISSING');

            return ['payment_basis' => ['mode' => 'LEGACY', 'basis_kind' => 'LEGACY', 'effective_source_version' => null,
                'sale_settlement_snapshot_id' => null, 'payment_receipt_id' => null, 'account_id' => null,
                'effective_paid_amount' => null, 'effective_credit_amount' => null, 'old_debt_collection_amount' => null,
                'source_fingerprint' => $this->payloads->hash(['sale_id' => $saleId, 'site_id' => $sale['site_id'], 'mode' => 'LEGACY'])],
                'account' => $account, 'lock_ids' => $ids];
        }
        $snapshot = SaleSettlementSnapshot::on($connection)->whereKey($snapshots[0]['id'])->firstOrFail();
        $this->payments->settlement($snapshot, 'POSTED');
        $receipt = $snapshot->receipt_id === null ? null : $this->receipts->read($snapshot->receipt_id, $connection, $lock, $sourceVersion);
        Guard::check($receipt !== null || $sourceVersion === null || $sourceVersion === 1, 'RETURN_PAYMENT_SOURCE_VERSION');
        if ($receipt !== null) {
            $ids = RefundLockIds::merge($ids, $this->receipts->lockIds($snapshot->receipt_id, $connection, $lock));
        }
        $money = $receipt?->body['money'];

        return ['payment_basis' => ['mode' => 'KNOWN_PAYMENT', 'basis_kind' => 'CHECKOUT',
            'effective_source_version' => $receipt?->body['source_version'] ?? 1,
            'sale_settlement_snapshot_id' => $snapshot->id, 'payment_receipt_id' => $snapshot->receipt_id, 'account_id' => $snapshot->account_id,
            'effective_paid_amount' => $money['paid'] ?? $snapshot->paid_at_checkout,
            'effective_credit_amount' => $money['credit'] ?? $snapshot->debt_added_at_checkout,
            'old_debt_collection_amount' => $money['debt_collection'] ?? $snapshot->debt_collection_amount,
            'source_fingerprint' => $receipt === null ? $this->payloads->hash($snapshots[0]) : $receipt->fingerprint],
            'account' => $account, 'lock_ids' => $ids];
    }
}
