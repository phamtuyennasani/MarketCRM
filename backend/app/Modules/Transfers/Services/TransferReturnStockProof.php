<?php

declare(strict_types=1);

namespace App\Modules\Transfers\Services;

use App\Models\StockLocation;
use App\Models\Transfer;
use App\Models\TransferReturnReceipt;
use App\Models\User;
use App\Modules\Transfers\Data\TransferReturnData;
use App\Support\Commands\CanonicalPayload;
use App\Support\Errors\DomainError;

final class TransferReturnStockProof
{
    public function __construct(private TransferReturnPreparation $preparation, private TransferLedger $ledger, private CanonicalPayload $payloads) {}

    /** @param list<array<string, mixed>> $lines */
    public function authorize(User $actor, string $type, string $id, array $lines): void
    {
        $scope = TransferReturnReceipt::query()->findOrFail($id);
        $transfer = Transfer::query()->whereKey($scope->transfer_id)->lockForUpdate()->firstOrFail();
        $receipt = TransferReturnReceipt::query()->whereKey($id)->lockForUpdate()->firstOrFail();
        $resolution = $receipt->resolution()->lockForUpdate()->firstOrFail();
        if ($type !== 'TRANSFER_RETURN_RECEIPT' || $receipt->status !== 'POSTING' || $receipt->version !== 1
            || $receipt->created_by !== $actor->id || $receipt->posted_by !== $actor->id || $receipt->site_id !== $transfer->source_site_id
            || $resolution->transfer_id !== $transfer->id) {
            throw $this->invalid();
        }
        $data = TransferReturnData::command(['version' => $transfer->version, 'resolution_version' => $resolution->version,
            'expected_shift_id' => $receipt->shift_id, 'receipt_ref' => $receipt->receipt_ref, 'qty' => $receipt->qty,
            'condition' => $receipt->condition, 'notes' => $receipt->notes], 'RECEIVE');
        $prepared = $this->preparation->prepare($actor, $transfer->id, $resolution->id, 'RECEIVE', $data, lock: true, postingReceiptId: $receipt->id);
        if ($receipt->business_period_id !== $prepared['shift']->business_period_id
            || ! hash_equals($prepared['state']['source_fingerprint'], $receipt->source_fingerprint)) {
            throw $this->invalid();
        }
        $source = StockLocation::query()->where('type', 'SITE')->where('site_id', $transfer->source_site_id)->firstOrFail();
        $transit = StockLocation::query()->where('type', 'TRANSIT')->where('transfer_id', $transfer->id)->whereNull('site_id')->firstOrFail();
        $expected = $this->ledger->returnReceipt($prepared['shift'], $source->id, $transit->id, $resolution->lot_id, $receipt->qty, $receipt->condition);
        $index = function (array $rows): array {
            $indexed = [];
            foreach ($rows as $row) {
                $key = $row['location_id'].'|'.$row['lot_id'].'|'.$row['condition'];
                if (isset($indexed[$key])) {
                    throw $this->invalid();
                }
                $indexed[$key] = $row;
            }

            return $indexed;
        };
        if (! hash_equals($this->payloads->hash($index($expected)), $this->payloads->hash($index($lines)))) {
            throw $this->invalid();
        }
    }

    private function invalid(): DomainError
    {
        return new DomainError('STOCK_SOURCE_LINES_MISMATCH', 'Phát sinh nhận trả nguồn không khớp chứng từ, lượng dành hoặc ca nguồn.');
    }
}
