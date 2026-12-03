<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Models\Customer;
use App\Models\Lot;
use App\Models\Product;
use App\Models\Shift;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\StockLocation;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Sales\Data\SaleData;
use App\Modules\Sales\SalesAccess;
use App\Support\Decimal\Money;
use App\Support\Errors\DomainError;
use Illuminate\Validation\ValidationException;
use OverflowException;

final class SaleAllocation
{
    public function __construct(private Access $access, private SalesAccess $reads, private AllocateFifo $fifo, private AllocateGroupAmount $amounts) {}

    /**
     * Caller owns either a report snapshot or the new-command transaction.
     * All stock writers hold the site; lock lots by id before balance rows.
     *
     * @return array{shift: Shift, snapshot: array<string, mixed>, groups: list<array<string, mixed>>, total_qty: string, total_amount: string}
     */
    public function prepare(User $actor, SaleData $data, bool $lock = false, string $connection = 'mysql', bool $cashPrepared = false): array
    {
        $this->access->authorize($actor, 'sales.create', $data->siteId);
        $this->reads->site($actor, $data->siteId);
        $site = Site::on($connection)->whereKey($data->siteId)->when($lock, fn ($query) => $query->lockForUpdate())->firstOrFail();
        if (! $site->is_active || $site->opening_status !== 'READY_TO_OPERATE') {
            throw new DomainError('STOCK_SITE_NOT_READY', 'Điểm chưa sẵn sàng bán hàng.');
        }
        $shift = Shift::on($connection)->whereKey($data->shiftId)->where('site_id', $data->siteId)->when($lock, fn ($query) => $query->lockForUpdate())->first();
        if (! $shift || $shift->status !== 'OPEN') {
            $code = match ($shift?->status) {
                'COUNTING' => 'SHIFT_COUNTING', 'CLOSED' => 'SHIFT_CLOSED', default => 'SHIFT_NOT_OPEN',
            };
            throw new DomainError($code, 'Ca không còn mở để bán. Giữ nội dung và kiểm tra lại ca.');
        }
        if ($shift->operating_mode !== 'STOCK_ONLY' && ! ($cashPrepared && $shift->operating_mode === 'STOCK_AND_CASH')) {
            throw new DomainError('OPERATING_MODE_UNSUPPORTED', 'Ca có phần tiền cần luồng thanh toán đã được triển khai và nghiệm thu.');
        }
        $products = Product::on($connection)->whereIn('id', array_column($data->groups, 'product_id'))->orderBy('id')
            ->when($lock, fn ($query) => $query->lockForUpdate())->get()->keyBy('id');
        foreach ($data->groups as $index => $group) {
            if (! $products->get($group['product_id'])?->is_active) {
                throw ValidationException::withMessages(['groups.'.$index.'.product_id' => 'Sản phẩm không tồn tại hoặc đã ngừng dùng.']);
            }
        }
        if ($data->customerId !== null) {
            $this->access->authorize($actor, 'customers.view', $data->siteId);
            $customer = Customer::on($connection)->whereKey($data->customerId)->when($lock, fn ($query) => $query->lockForUpdate())->first();
            if (! $customer?->is_active || ($data->saleKind === 'WHOLESALE' && $customer->type !== 'WHOLESALE')) {
                throw ValidationException::withMessages(['customer_id' => 'Chọn hồ sơ khách đang hoạt động; bán sỉ cần hồ sơ khách sỉ.']);
            }
        }
        $locations = StockLocation::on($connection)->where('site_id', $data->siteId)->where('type', 'SITE')->orderBy('id')
            ->when($lock, fn ($query) => $query->lockForUpdate())->get();
        $locationIds = $locations->modelKeys();
        $lots = Lot::on($connection)->whereIn('product_id', $products->modelKeys())
            ->whereHas('stockBalances', fn ($query) => $query->whereIn('location_id', $locationIds)->where('condition', 'SELLABLE')->where('qty', '>', '0'))
            ->orderBy('id')->when($lock, fn ($query) => $query->lockForUpdate())->get()->keyBy('id');
        $balances = StockBalance::on($connection)->whereIn('location_id', $locationIds)->whereIn('lot_id', $lots->modelKeys())
            ->where('condition', 'SELLABLE')->where('qty', '>', '0')->orderBy('location_id')->orderBy('lot_id')
            ->when($lock, fn ($query) => $query->lockForUpdate())->get();
        $candidates = [];
        foreach ($balances as $balance) {
            $lot = $lots->get($balance->lot_id);
            if ($lot === null) {
                throw new DomainError('STOCK_CHANGED', 'Danh sách lô đã thay đổi. Hãy xem lại phân bổ.');
            }
            $candidates[] = ['product_id' => $lot->product_id, 'lot_id' => $lot->id, 'location_id' => $balance->location_id,
                'balance_id' => $balance->id, 'qty' => $balance->qty, 'version' => $balance->version, 'fifo_at' => $lot->fifo_at->format('Y-m-d H:i:s.u')];
        }
        $allocated = $this->fifo->allocate($data->groups, $candidates);
        $groups = [];
        $total = Money::of('0');
        $lineNo = 0;
        foreach ($allocated as $index => $group) {
            try {
                $priced = $this->amounts->allocate($group['total_qty'], $data->groups[$index]['unit_price'], $group['items']);
                $total = $total->plus(Money::of($priced['confirmed_amount']));
            } catch (OverflowException) {
                throw ValidationException::withMessages(['groups.'.$index.'.unit_price' => 'Tiền nhóm hoặc tổng đơn vượt giới hạn lưu.']);
            }
            $items = [];
            foreach ($priced['items'] as $item) {
                $items[] = [...$item, 'line_no' => ++$lineNo, 'lot_code' => $lots->get($item['lot_id'])?->lot_code];
            }
            $product = $products->get($group['product_id']);
            $groups[] = ['group_no' => $index + 1, 'product_id' => $group['product_id'],
                'product' => ['id' => $product?->id, 'code' => $product?->code, 'name' => $product?->name],
                'total_qty' => $group['total_qty'], 'unit_price' => $data->groups[$index]['unit_price'],
                'confirmed_amount' => $priced['confirmed_amount'], 'items' => $items];
        }
        $snapshot = ['candidates' => $candidates, 'groups' => $groups, 'total_qty' => $data->totalQty, 'total_amount' => $total->toString()];

        return ['shift' => $shift, 'snapshot' => $snapshot, 'groups' => $groups, 'total_qty' => $data->totalQty, 'total_amount' => $total->toString()];
    }
}
