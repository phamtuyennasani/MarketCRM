<?php

declare(strict_types=1);

namespace App\Modules\Transfers\Services;

use App\Models\Shift;
use App\Models\StockBalance;
use App\Models\StockLocation;
use App\Models\Transfer;
use App\Models\TransferDiscrepancy;
use App\Models\TransferResolution;
use App\Models\TransferReturnConfirmation;
use App\Models\TransferReturnReceipt;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Support\Decimal\Quantity;
use App\Support\Errors\DomainError;
use Illuminate\Validation\ValidationException;

final class TransferReturnPreparation
{
    public function __construct(private TransferLocks $locks, private TransferLineState $state, private Access $access) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function prepare(User $actor, string $transferId, ?string $resolutionId, string $kind, array $data, bool $lock = false, ?string $postingReceiptId = null): array
    {
        $scope = Transfer::query()->findOrFail($transferId);
        $actingSite = in_array($kind, ['CREATE', 'CLOSE'], true) ? $scope->destination_site_id : $scope->source_site_id;
        $prepared = $this->locks->current($actor, $transferId, $actingSite, $kind === 'RECEIVE' ? 'transfers.receive' : 'transfers.reconcile',
            $data['expected_shift_id'], $data['version'], $lock);
        $transfer = $prepared['transfer'];
        if ($transfer->dispatched_at === null || in_array($transfer->status, ['DRAFT', 'CANCELLED', 'POSTING'], true)) {
            throw new DomainError('TRANSFER_RETURN_STATE_INVALID', 'Chỉ xử lý trả nguồn cho phiếu đã xuất.');
        }
        $resolution = $resolutionId === null ? null : TransferResolution::query()->whereKey($resolutionId)->where('transfer_id', $transferId)
            ->when($lock, fn ($query) => $query->lockForUpdate())->firstOrFail();
        if ($resolution !== null && $resolution->version !== $data['resolution_version']) {
            throw new DomainError('TRANSFER_RESOLUTION_VERSION_CONFLICT', 'Phiếu trả đã thay đổi. Hãy đọc lại trước khi xác nhận.');
        }
        if ($resolution !== null && (! in_array($resolution->status, ['PENDING_RECEIPT', 'PARTIALLY_RECEIVED'], true) || $resolution->reserved_qty === '0.000')) {
            throw new DomainError('TRANSFER_RETURN_STATE_INVALID', 'Phiếu trả không còn lượng đang dành để xử lý.');
        }
        $state = $this->state->read($transfer, $lock);
        $lineId = $resolution->transfer_line_id ?? $data['transfer_line_id'];
        $line = null;
        foreach ($state['lines'] as $candidate) {
            if ($candidate['transfer_line_id'] === $lineId) {
                $line = $candidate;
                break;
            }
        }
        if (! $line) {
            throw ValidationException::withMessages(['transfer_line_id' => 'Dòng phải thuộc phiếu điều chuyển gốc.']);
        }
        $short = TransferDiscrepancy::query()->whereKey($resolution->discrepancy_id ?? $data['discrepancy_id'])
            ->where('transfer_id', $transferId)->where('transfer_line_id', $lineId)->where('type', 'SHORT')->where('status', 'OPEN')
            ->when($lock, fn ($query) => $query->lockForUpdate())->first();
        if (! $short) {
            throw ValidationException::withMessages(['discrepancy_id' => 'Cần chênh thiếu đang mở của đúng dòng chuyển.']);
        }
        $transit = StockLocation::query()->where('type', 'TRANSIT')->where('transfer_id', $transferId)->firstOrFail();
        $balance = StockBalance::query()->where('location_id', $transit->id)->where('lot_id', $line['lot_id'])->where('condition', 'SELLABLE')->first();
        if (($balance->qty ?? '0.000') !== $line['transit_qty']) {
            throw new DomainError('TRANSFER_TRANSIT_BALANCE_MISMATCH', 'Lượng đang chuyển không khớp nguồn trả. Cần đối soát sổ.');
        }
        if ($kind === 'CREATE') {
            if ($existing = TransferResolution::query()->where('transfer_line_id', $lineId)->where('code', $data['code'])->first()) {
                throw new DomainError('TRANSFER_RETURN_CODE_CONFLICT', 'Mã phiếu trả đã tồn tại trên dòng chuyển.', 409, ['document_id' => $existing->id]);
            }
            $freeShort = Quantity::of($short->unresolved_qty)->minus(Quantity::of($state['reserved_by_discrepancy'][$short->id] ?? '0'));
            if (Quantity::of($data['qty'])->compareTo(Quantity::of($line['free_qty'])) > 0 || Quantity::of($data['qty'])->compareTo($freeShort) > 0) {
                throw new DomainError('TRANSFER_RETURN_QTY_EXCEEDED', 'Lượng gửi trả vượt phần đang chuyển hoặc chênh thiếu còn tự do.');
            }
        } elseif ($kind === 'RECEIVE') {
            if ($existing = TransferReturnReceipt::query()->where('resolution_id', $resolution->id)->where('receipt_ref', $data['receipt_ref'])
                ->when($postingReceiptId !== null, fn ($query) => $query->whereKeyNot($postingReceiptId))->first()) {
                throw new DomainError('TRANSFER_RETURN_RECEIPT_REF_CONFLICT', 'Lần cân trả nguồn đã được ghi nhận.', 409, ['document_id' => $existing->id]);
            }
            if (Quantity::of($data['qty'])->compareTo(Quantity::of($resolution->reserved_qty)) > 0) {
                throw new DomainError('TRANSFER_RETURN_QTY_EXCEEDED', 'Lượng nhận vượt phần còn dành trên phiếu trả.');
            }
        }
        $confirmation = null;
        if ($kind === 'CLOSE') {
            $confirmation = TransferReturnConfirmation::query()->whereKey($data['confirmation_id'])->where('resolution_id', $resolution->id)
                ->when($lock, fn ($query) => $query->lockForUpdate())->first();
            $sourceShift = $confirmation === null ? null : Shift::query()->whereKey($confirmation->shift_id)
                ->when($lock, fn ($query) => $query->lockForUpdate())->first();
            $confirmer = $confirmation === null ? null : User::query()->find($confirmation->confirmed_by);
            $sourceSite = $prepared['sites'][$transfer->source_site_id];
            if (! $confirmation || ! $sourceShift || ! $confirmer || ! $sourceSite->is_active || $sourceSite->opening_status !== 'READY_TO_OPERATE'
                || $sourceShift->site_id !== $transfer->source_site_id || $sourceShift->business_period_id !== $confirmation->business_period_id
                || $sourceShift->status !== 'OPEN' || ! in_array($sourceShift->operating_mode, ['STOCK_ONLY', 'STOCK_AND_CASH'], true) || $sourceShift->version !== $confirmation->shift_version
                || $confirmation->resolution_version !== $resolution->version || $confirmation->received_qty !== $resolution->received_qty
                || $confirmation->reserved_qty !== $resolution->reserved_qty || ! hash_equals($state['source_fingerprint'], $confirmation->source_fingerprint)
                || ! $this->access->allows($confirmer, 'transfers.reconcile', $transfer->source_site_id)
                || ! $this->access->allows($confirmer, 'transfers.view', $transfer->source_site_id)) {
                throw new DomainError('TRANSFER_RETURN_CONFIRMATION_STALE', 'Nguồn hoặc xác nhận của điểm gửi đã thay đổi. Cần nguồn xác minh lại phần chưa nhận.');
            }
        }

        return [...$prepared, 'resolution' => $resolution, 'state' => $state, 'line' => $line, 'short' => $short, 'confirmation' => $confirmation];
    }
}
