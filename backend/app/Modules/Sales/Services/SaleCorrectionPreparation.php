<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Models\Reason;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\Site;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Payments\Contracts\SaleReturnFinancialBridge;
use App\Modules\Sales\SalesAccess;
use App\Support\Decimal\Money;
use App\Support\Decimal\Quantity;
use App\Support\Errors\DomainError;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use OverflowException;

final class SaleCorrectionPreparation
{
    public function __construct(private Access $access, private SalesAccess $reads, private SaleCorrectionState $history,
        private AllocateReturnAmount $returns, private AllocatePriceCorrection $prices, private SaleReturnFinancialBridge $finances) {}

    /** Caller owns a repeatable report snapshot or CommandRunner transaction.
     * @param  array<string, mixed>  $data
     * @return array{sale: Sale, shift: Shift, state: array<string, mixed>, allocation: array<string, mixed>, snapshot: array<string, mixed>}
     */
    public function prepare(User $actor, string $saleId, string $kind, array $data, bool $lock = false, string $connection = 'mysql'): array
    {
        $this->reads->site($actor, $data['site_id']);
        $permission = match ($kind) {
            'VOID' => 'sales.reverse', 'RETURN' => 'sales.return', 'PRICE' => 'sales.prices.correct',
            default => throw new InvalidArgumentException('Unsupported sale correction.'),
        };
        $this->access->authorize($actor, $permission, $data['site_id']);
        $site = Site::on($connection)->whereKey($data['site_id'])->when($lock, fn ($query) => $query->lockForUpdate())->firstOrFail();
        if (! $site->is_active || $site->opening_status !== 'READY_TO_OPERATE') {
            throw new DomainError('STOCK_SITE_NOT_READY', 'Điểm chưa sẵn sàng vận hành.');
        }
        $financial = $this->finances->prepare($actor, $site->id, $data['expected_shift_id'], $saleId, $kind, $lock, $connection, $data['expected_account_version'] ?? null);
        $shift = Shift::on($connection)->whereKey($data['expected_shift_id'])->where('site_id', $site->id)->when($lock, fn ($query) => $query->lockForUpdate())->first();
        if (! $shift || $shift->status !== 'OPEN') {
            throw new DomainError(match ($shift?->status) {
                'COUNTING' => 'SHIFT_COUNTING', 'CLOSED' => 'SHIFT_CLOSED', default => 'SHIFT_NOT_OPEN',
            }, 'Ca hiện tại không còn mở. Giữ nội dung và kiểm tra lại ca.');
        }
        if ($shift->operating_mode !== 'STOCK_ONLY' && $financial === null) {
            throw new DomainError('OPERATING_MODE_UNSUPPORTED', 'Ca có phần tiền cần quy trình thanh toán và xử lý tài chính đã nghiệm thu.');
        }
        $sale = Sale::on($connection)->whereKey($saleId)->where('site_id', $site->id)->when($lock, fn ($query) => $query->lockForUpdate())->firstOrFail();
        if ($sale->shift->operating_mode !== 'STOCK_ONLY' && $financial === null) {
            throw new DomainError('OPERATING_MODE_UNSUPPORTED', 'Đơn ca tiền cần luồng trả, hủy hoặc sửa tài chính tương ứng.');
        }
        $state = $this->history->read($sale, $lock);
        if ($state['is_voided']) {
            throw new DomainError('SALE_ALREADY_REVERSED', 'Đơn đã được đảo. Hãy mở chứng từ đảo để kiểm tra.');
        }
        $allocation = [];
        if ($kind === 'VOID') {
            if ($sale->shift_id !== $shift->id) {
                throw new DomainError('SALE_VOID_SHIFT_MISMATCH', 'Chỉ đảo toàn bộ trong chính ca bán gốc còn mở. Hàng đã giao hoặc ca gốc đóng phải lập phiếu nhận trả.');
            }
            if ($state['returned_qty'] !== '0.000') {
                throw new DomainError('SALE_HAS_RETURNS', 'Đơn đã có nhận trả, không thể đảo toàn bộ. Hãy xử lý lượng còn lại bằng phiếu trả.');
            }
            if (! hash_equals($state['source_fingerprint'], $data['source_fingerprint'])) {
                throw new DomainError('SALE_CORRECTION_CHANGED', 'Lịch sử đơn đã thay đổi. Hãy đọc lại trước khi xác nhận đảo.');
            }
        } elseif ($kind === 'RETURN') {
            $known = array_column($state['items'], null, 'sale_item_id');
            $requested = [];
            $pairs = [];
            foreach ($data['lines'] as $index => $line) {
                $item = $known[$line['sale_item_id']] ?? null;
                if ($item === null) {
                    throw ValidationException::withMessages(['lines.'.$index.'.sale_item_id' => 'Chỉ nhận trả các dòng lô của đơn gốc.']);
                }
                $pair = $line['sale_item_id'].'|'.$line['disposition'];
                if (isset($pairs[$pair])) {
                    throw ValidationException::withMessages(['lines.'.$index.'.disposition' => 'Mỗi tình trạng của một dòng bán chỉ nhập một lần.']);
                }
                $pairs[$pair] = true;
                $before = Quantity::of($requested[$line['sale_item_id']] ?? '0');
                $remaining = Quantity::of($item['remaining_qty'])->minus($before);
                $lineQty = Quantity::of($line['qty']);
                if ($lineQty->compareTo($remaining) > 0) {
                    throw new DomainError('RETURN_QTY_EXCEEDED', 'Lượng trả vượt phần còn lại của dòng bán gốc. Hãy xem lại lượng đã trả.');
                }
                $quantity = $before->plus($lineQty);
                $requested[$line['sale_item_id']] = $quantity->toString();
                if ($line['disposition'] === 'DESTROY') {
                    $this->access->authorize($actor, 'wastage.create', $site->id);
                }
            }
            $reasonIds = array_values(array_unique(array_filter(array_column($data['lines'], 'waste_reason_id'))));
            sort($reasonIds, SORT_STRING);
            $reasons = Reason::on($connection)->whereIn('id', $reasonIds)->orderBy('id')->when($lock, fn ($query) => $query->lockForUpdate())->get()->keyBy('id');
            foreach ($data['lines'] as $index => $line) {
                if ($line['disposition'] === 'DESTROY') {
                    $reason = $reasons->get($line['waste_reason_id']);
                    if (! $reason || ! $reason->is_active || $reason->type !== 'WASTE') {
                        throw ValidationException::withMessages(['lines.'.$index.'.waste_reason_id' => 'Chọn lý do hao hụt đang hoạt động.']);
                    }
                }
            }
            try {
                $allocation = $this->returns->allocate($state['items'], array_values(array_map(fn (array $line): array => [
                    'sale_item_id' => $line['sale_item_id'], 'qty' => $line['qty'], 'disposition' => $line['disposition'],
                ], $data['lines'])));
            } catch (InvalidArgumentException|OverflowException) {
                throw ValidationException::withMessages(['lines' => 'Lượng hoặc giá trị trả không hợp lệ hoặc vượt giới hạn lưu.']);
            }
        } else {
            $knownGroups = array_fill_keys(array_column($state['items'], 'sale_group_id'), true);
            $remainingGroups = [];
            foreach ($state['items'] as $item) {
                $remainingGroups[$item['sale_group_id']] = Quantity::of($remainingGroups[$item['sale_group_id']] ?? '0')->plus(Quantity::of($item['remaining_qty']))->toString();
            }
            foreach ($data['groups'] as $index => $group) {
                if (! isset($knownGroups[$group['sale_group_id']])) {
                    throw ValidationException::withMessages(['groups.'.$index.'.sale_group_id' => 'Nhóm giá không thuộc đơn bán gốc.']);
                }
                if ($remainingGroups[$group['sale_group_id']] === '0.000') {
                    throw new DomainError('SALE_CORRECTION_CHANGED', 'Nhóm đã được trả hết. Hãy đọc lại đơn trước khi sửa giá.');
                }
            }
            try {
                $allocation = $this->prices->allocate($data['groups'], $state['items']);
                // Separate requests may reprice different groups. Keep the
                // effective total of the whole sale representable as Money.
                Money::of($state['remaining_amount'])->plus(Money::of($allocation['totals']['total_revenue_delta']));
            } catch (InvalidArgumentException|OverflowException) {
                throw ValidationException::withMessages(['groups' => 'Nhóm phải còn lượng được xử lý; giá mới và tổng tiền phải trong giới hạn lưu.']);
            }
        }
        $snapshot = ['source_fingerprint' => $state['source_fingerprint'], 'shift_id' => $shift->id, 'shift_version' => $shift->version,
            'business_period_id' => $shift->business_period_id, 'allocation' => $allocation];
        if ($financial !== null) {
            $snapshot['financial_context'] = $financial;
        }

        return ['sale' => $sale, 'shift' => $shift, 'state' => $state, 'allocation' => $allocation, 'snapshot' => $snapshot];
    }
}
