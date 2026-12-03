<?php

declare(strict_types=1);

namespace App\Modules\Transfers\Services;

use App\Models\Lot;
use App\Models\Reason;
use App\Models\StockBalance;
use App\Models\StockLocation;
use App\Models\Transfer;
use App\Models\TransferDiscrepancy;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Support\Decimal\Quantity;
use App\Support\Errors\DomainError;
use Illuminate\Validation\ValidationException;
use OverflowException;

final class TransferPreparation
{
    public function __construct(private TransferLocks $locks, private TransferLineState $state, private Access $access) {}

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function prepare(User $actor, string $id, string $kind, array $data, bool $lock = false, string $connection = 'mysql'): array
    {
        $scope = Transfer::on($connection)->whereKey($id)->firstOrFail();
        $siteId = match ($kind) {
            'DISPATCH' => $scope->source_site_id, 'RECEIPT', 'INSPECTION' => $scope->destination_site_id,
            'WASTE' => $data['responsibility_site_id'], default => throw new \InvalidArgumentException('Unsupported transfer preparation.'),
        };
        $permission = match ($kind) {
            'DISPATCH' => 'transfers.create', 'RECEIPT', 'INSPECTION' => 'transfers.receive', 'WASTE' => 'transfers.reconcile',
        };
        $prepared = $this->locks->current($actor, $id, $siteId, $permission, $data['expected_shift_id'], $data['version'], $lock, $connection);
        $transfer = $prepared['transfer'];
        $shift = $prepared['shift'];
        if (($kind === 'DISPATCH' && $transfer->status !== 'DRAFT')
            || ($kind !== 'DISPATCH' && ($transfer->dispatched_at === null || in_array($transfer->status, ['DRAFT', 'CANCELLED', 'POSTING', 'COMPLETED'], true)))) {
            throw new DomainError('TRANSFER_STATE_INVALID', 'Trạng thái phiếu không phù hợp với thao tác. Hãy đọc lại lịch sử.');
        }
        $state = $this->state->read($transfer, $lock);
        $known = array_column($state['lines'], null, 'transfer_line_id');
        $lotIds = array_values(array_unique(array_column($state['lines'], 'lot_id')));
        $lots = Lot::on($connection)->with('product')->whereIn('id', $lotIds)->get()->keyBy('id');
        $allocation = ['lines' => [], 'totals' => []];
        $stockVersions = [];
        if ($kind !== 'DISPATCH') {
            $transit = StockLocation::on($connection)->where('type', 'TRANSIT')->where('transfer_id', $id)->first();
            if (! $transit) {
                throw new DomainError('TRANSFER_TRANSIT_SOURCE_INVALID', 'Không tìm thấy vị trí đang chuyển gắn với phiếu.');
            }
            foreach ($state['lines'] as $line) {
                $balance = StockBalance::on($connection)->where('location_id', $transit->id)->where('lot_id', $line['lot_id'])->where('condition', 'SELLABLE')->first();
                if (($balance->qty ?? '0.000') !== $line['transit_qty']) {
                    throw new DomainError('TRANSFER_TRANSIT_BALANCE_MISMATCH', 'Lượng đang chuyển không khớp phân bổ nguồn. Cần đối chiếu sổ trước khi tiếp tục.');
                }
                $stockVersions[] = ['lot_id' => $line['lot_id'], 'balance_id' => $balance?->id, 'version' => $balance?->version, 'qty' => $balance->qty ?? '0.000'];
            }
        }
        try {
            if ($kind === 'DISPATCH') {
                $this->access->authorize($actor, 'stock.view', $siteId);
                if (! $prepared['sites'][$transfer->destination_site_id]->is_active) {
                    throw ValidationException::withMessages(['destination_site_id' => 'Điểm nhận đã ngừng hoạt động.']);
                }
                $location = StockLocation::on($connection)->where('type', 'SITE')->where('site_id', $siteId)->firstOrFail();
                $total = Quantity::of('0');
                foreach ($state['lines'] as $line) {
                    $lot = $lots->get($line['lot_id']);
                    if (! $lot || ! $lot->product->is_active) {
                        throw ValidationException::withMessages(['lines' => 'Có sản phẩm không còn hoạt động.']);
                    }
                    $balance = StockBalance::on($connection)->where('location_id', $location->id)->where('lot_id', $lot->id)->where('condition', 'SELLABLE')->first();
                    if (Quantity::of($line['planned_qty'])->compareTo(Quantity::of($balance->qty ?? '0')) > 0) {
                        throw new DomainError('TRANSFER_STOCK_INSUFFICIENT', 'Lô không còn đủ tồn bán được tại nguồn. Hãy xem lại lượng xuất.');
                    }
                    $total = $total->plus(Quantity::of($line['planned_qty']));
                    $allocation['lines'][] = [...$line, ...$this->labels($lot), 'qty' => $line['planned_qty'], 'condition' => 'SELLABLE', 'available_qty' => $balance->qty ?? '0.000'];
                    $stockVersions[] = ['lot_id' => $lot->id, 'balance_id' => $balance?->id, 'version' => $balance?->version, 'qty' => $balance->qty ?? '0.000'];
                }
                $allocation['totals'] = ['total_qty' => $total->toString()];
            } elseif ($kind === 'RECEIPT') {
                $declared = Quantity::of('0');
                $accepted = Quantity::of('0');
                $excess = Quantity::of('0');
                $remaining = Quantity::of($state['totals']['transit_qty']);
                foreach ($data['lines'] as $index => $input) {
                    $line = $known[$input['transfer_line_id']] ?? null;
                    if ($line === null) {
                        throw ValidationException::withMessages(['lines.'.$index.'.transfer_line_id' => 'Dòng không thuộc phiếu điều chuyển.']);
                    }
                    $qty = Quantity::of('0');
                    foreach ($input['allocations'] as $fragment) {
                        $qty = $qty->plus(Quantity::of($fragment['qty']));
                    }
                    if ($qty->compareTo(Quantity::of($line['free_qty'])) > 0) {
                        throw new DomainError('TRANSFER_FREE_QTY_EXCEEDED', 'Lượng ghi sổ vượt TRANSIT tự do. Số cân thừa phải khai ở phần quan sát chờ xác minh.');
                    }
                    $observed = Quantity::of($input['declared_qty'])->minus($qty);
                    $lot = $lots->get($line['lot_id']);
                    if (! $lot) {
                        throw new DomainError('TRANSFER_SOURCE_INVALID', 'Không tìm thấy lô gốc.');
                    }
                    $allocation['lines'][] = [...$line, ...$this->labels($lot), 'input_index' => $index,
                        'declared_qty' => $input['declared_qty'], 'accepted_qty' => $qty->toString(), 'excess_qty' => $observed->toString(),
                        'allocations' => $input['allocations'], 'observed_location' => $input['observed_location'], 'reason' => $input['reason']];
                    $declared = $declared->plus(Quantity::of($input['declared_qty']));
                    $accepted = $accepted->plus($qty);
                    $excess = $excess->plus($observed);
                    $remaining = $remaining->minus($qty);
                }
                Quantity::of($state['totals']['excess_qty'])->plus($excess);
                if ($data['inspection_completed'] && $remaining->isPositive() && $data['notes'] === null) {
                    throw ValidationException::withMessages(['notes' => 'Báo kiểm xong còn thiếu cần ghi mô tả để đối soát, không tự ghi hao hụt.']);
                }
                $allocation['totals'] = ['total_declared_qty' => $declared->toString(), 'total_accepted_qty' => $accepted->toString(), 'total_excess_qty' => $excess->toString()];
            } elseif ($kind === 'WASTE') {
                $this->access->authorize($actor, 'wastage.create', $siteId);
                $line = $known[$data['transfer_line_id']] ?? null;
                $discrepancy = TransferDiscrepancy::on($connection)->whereKey($data['discrepancy_id'])->where('transfer_id', $id)
                    ->where('transfer_line_id', $data['transfer_line_id'])->where('type', 'SHORT')->where('status', 'OPEN')->first();
                if ($line === null || ! $discrepancy) {
                    throw ValidationException::withMessages(['discrepancy_id' => 'Chọn chênh thiếu đang mở của đúng dòng chuyển.']);
                }
                $qty = Quantity::of($data['qty']);
                $unreservedShort = Quantity::of($discrepancy->unresolved_qty)->minus(Quantity::of($state['reserved_by_discrepancy'][$discrepancy->id] ?? '0'));
                if ($qty->compareTo(Quantity::of($line['free_qty'])) > 0 || $qty->compareTo($unreservedShort) > 0) {
                    throw new DomainError('TRANSFER_FREE_QTY_EXCEEDED', 'Hao hụt không được vượt TRANSIT tự do hoặc phần thiếu chưa xử lý.');
                }
                $reason = Reason::on($connection)->whereKey($data['reason_id'])->when($lock, fn ($query) => $query->lockForUpdate())->first();
                if (! $reason || ! $reason->is_active || $reason->type !== 'WASTE') {
                    throw ValidationException::withMessages(['reason_id' => 'Cần lý do hao hụt đang hoạt động.']);
                }
                $lot = $lots->get($line['lot_id']);
                if (! $lot) {
                    throw new DomainError('TRANSFER_SOURCE_INVALID', 'Không tìm thấy lô gốc.');
                }
                $allocation['lines'][] = [...$line, ...$this->labels($lot), 'qty' => $qty->toString(), 'discrepancy_id' => $discrepancy->id,
                    'responsibility_site_id' => $siteId, 'reason_id' => $reason->id];
                $allocation['totals'] = ['total_qty' => $qty->toString()];
            }
        } catch (OverflowException) {
            throw ValidationException::withMessages(['lines' => 'Tổng lượng điều chuyển hoặc quan sát vượt giới hạn lưu.']);
        }
        $snapshot = ['source_fingerprint' => $state['source_fingerprint'], 'shift_id' => $shift->id, 'shift_version' => $shift->version,
            'business_period_id' => $shift->business_period_id, 'allocation' => $allocation, 'stock_versions' => $stockVersions];

        return [...$prepared, 'state' => $state, 'allocation' => $allocation, 'snapshot' => $snapshot];
    }

    /** @return array<string, mixed> */
    private function labels(Lot $lot): array
    {
        return ['lot_code' => $lot->lot_code, 'product' => ['id' => $lot->product_id, 'code' => $lot->product->code, 'name' => $lot->product->name]];
    }
}
