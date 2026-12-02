<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Services;

use App\Models\StockCount;
use App\Models\StockCountLine;
use App\Models\StockCountPhysicalLot;
use App\Models\TransferDiscrepancy;
use App\Support\Commands\CanonicalPayload;
use App\Support\Decimal\Quantity;
use App\Support\Errors\DomainError;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;
use OverflowException;

/** Unverified physical observations never authorize a stock adjustment. */
final class StockCountObservations
{
    public function __construct(private CanonicalPayload $payloads) {}

    /** Caller holds the destination Site lock.
     * @return list<array<string, mixed>>
     */
    public function capture(string $siteId): array
    {
        return array_values(TransferDiscrepancy::query()->where('destination_site_id', $siteId)->where('type', 'EXCESS')
            ->where('status', 'OPEN')->where('unresolved_qty', '>', '0')->orderBy('id')->lockForUpdate()->get()
            ->map(fn (TransferDiscrepancy $row): array => ['id' => $row->id, 'version' => $row->version,
                'transfer_id' => $row->transfer_id, 'transfer_line_id' => $row->transfer_line_id,
                'lot_id' => $row->lot_id, 'observed_location' => $row->observed_location, 'unresolved_qty' => $row->unresolved_qty])->all());
    }

    public function initialize(StockCount $count): void
    {
        foreach ($this->group($count->cutoff_totals['transfer_observations'] ?? []) as $lotId => $group) {
            StockCountPhysicalLot::query()->create(['stock_count_id' => $count->id, 'site_id' => $count->site_id,
                'lot_id' => $lotId, 'excluded_qty' => $group['excluded_qty'], 'observation_manifest' => $group['observation_manifest'],
                'physical_qty' => null, 'separation_confirmed' => false]);
        }
    }

    /** Check both the current sources and the persisted frozen per-lot exclusion.
     * @return Collection<int, StockCountPhysicalLot>
     */
    public function assertCurrent(StockCount $count): Collection
    {
        $manifest = $count->cutoff_totals['transfer_observations'] ?? [];
        if (! is_array($manifest) || ! array_is_list($manifest)
            || ! hash_equals($this->payloads->hash($manifest), $this->payloads->hash($this->capture($count->site_id)))) {
            throw $this->changed();
        }
        $groups = $this->group($manifest);
        $rows = $count->physicalLots()->orderBy('lot_id')->lockForUpdate()->get();
        if ($rows->count() !== count($groups)) {
            throw $this->changed();
        }
        foreach ($rows as $row) {
            $group = $groups[$row->lot_id] ?? null;
            if ($group === null || $row->site_id !== $count->site_id || $row->excluded_qty !== $group['excluded_qty']
                || ! hash_equals($this->payloads->hash($row->observation_manifest), $this->payloads->hash($group['observation_manifest']))) {
                throw $this->changed();
            }
        }

        return $rows;
    }

    /** @param Collection<int, StockCountLine> $lines
     * @param  ?list<array{lot_id:string,physical_qty:?string,separation_confirmed:bool}>  $updates
     */
    public function save(StockCount $count, Collection $lines, ?array $updates): void
    {
        $rows = $this->assertCurrent($count);
        if ($rows->isNotEmpty() && $updates === null) {
            throw ValidationException::withMessages(['physical_lots' => 'Có hàng quan sát chưa xác minh. Cần nhập số cân toàn bộ theo lô và xác nhận đã tách phần này; không chỉ gửi số kg đã ghi sổ.']);
        }
        $updates ??= [];
        $known = $rows->keyBy('lot_id');
        if (count($updates) !== $rows->count()) {
            throw ValidationException::withMessages(['physical_lots' => 'Cần giữ đầy đủ các lô có hàng quan sát đã chụp khi bắt đầu kiểm kê.']);
        }
        foreach ($updates as $update) {
            $row = $known->get($update['lot_id']);
            if ($row === null) {
                throw ValidationException::withMessages(['physical_lots' => 'Lô không thuộc phần hàng quan sát của phiên này.']);
            }
            $row->fill(['physical_qty' => $update['physical_qty'], 'separation_confirmed' => $update['separation_confirmed']]);
        }
        $this->validateRows($rows, $lines, false);
        foreach ($rows as $row) {
            if ($row->isDirty()) {
                $row->save();
            }
        }
    }

    /** @param Collection<int, StockCountLine> $lines */
    public function validate(StockCount $count, Collection $lines, bool $complete): void
    {
        $this->validateRows($this->assertCurrent($count), $lines, $complete);
    }

    /** A stable projection used for approvals and immutable close snapshots.
     * @return list<array<string, mixed>>
     */
    public function rows(StockCount $count): array
    {
        return array_values($count->physicalLots()->orderBy('lot_id')->get()->map(fn (StockCountPhysicalLot $row): array => [
            'id' => $row->id, 'lot_id' => $row->lot_id, 'excluded_qty' => $row->excluded_qty,
            'observation_manifest' => $row->observation_manifest, 'physical_qty' => $row->physical_qty,
            'separation_confirmed' => $row->separation_confirmed,
        ])->all());
    }

    /** @param Collection<int, StockCountPhysicalLot> $rows
     * @param  Collection<int, StockCountLine>  $lines
     */
    private function validateRows(Collection $rows, Collection $lines, bool $complete): void
    {
        foreach ($rows as $index => $row) {
            $field = 'physical_lots.'.$index.'.';
            if ($complete && ($row->physical_qty === null || ! $row->separation_confirmed)) {
                throw ValidationException::withMessages([$field.'physical_qty' => 'Cần số cân toàn bộ và xác nhận hàng quan sát đã được nhận diện, tách riêng trước khi gửi hoặc duyệt.']);
            }
            if ($row->physical_qty === null) {
                if ($row->separation_confirmed) {
                    throw ValidationException::withMessages([$field.'separation_confirmed' => 'Nhập số cân toàn bộ trước khi xác nhận đã tách hàng.']);
                }

                continue;
            }
            $physical = Quantity::of($row->physical_qty);
            $excluded = Quantity::of($row->excluded_qty);
            if ($physical->compareTo($excluded) < 0) {
                throw ValidationException::withMessages([$field.'physical_qty' => 'Số cân toàn bộ không được nhỏ hơn lượng quan sát phải tách khỏi sổ.']);
            }
            $lotLines = $lines->where('lot_id', $row->lot_id);
            if ($lotLines->count() !== 2 || $lotLines->pluck('condition')->sort()->values()->all() !== ['HOLD', 'SELLABLE']) {
                throw $this->changed();
            }
            if ($lotLines->contains(fn (StockCountLine $line): bool => $line->actual_qty === null)) {
                if ($complete) {
                    throw ValidationException::withMessages([$field.'physical_qty' => 'Nhập lượng đủ điều kiện đối chiếu ở cả SELLABLE và HOLD.']);
                }

                continue;
            }
            try {
                $actual = Quantity::of('0');
                foreach ($lotLines as $line) {
                    $actual = $actual->plus(Quantity::of($line->actual_qty));
                }
            } catch (OverflowException) {
                throw ValidationException::withMessages([$field.'physical_qty' => 'Tổng kg theo tình trạng vượt giới hạn số cân toàn bộ.']);
            }
            if ($actual->toString() !== $physical->minus($excluded)->toString()) {
                throw ValidationException::withMessages([$field.'physical_qty' => 'Tổng lượng SELLABLE/HOLD phải bằng số cân toàn bộ trừ lượng quan sát chưa xác minh. Phần quan sát không được tạo điều chỉnh tăng tồn.']);
            }
        }
    }

    /** @param list<array<string, mixed>> $manifest
     * @return array<string, array{excluded_qty:string,observation_manifest:list<array<string,mixed>>}>
     */
    private function group(array $manifest): array
    {
        $groups = [];
        foreach ($manifest as $source) {
            $lotId = $source['lot_id'];
            $groups[$lotId] ??= ['excluded_qty' => '0.000', 'observation_manifest' => []];
            $groups[$lotId]['excluded_qty'] = Quantity::of($groups[$lotId]['excluded_qty'])->plus(Quantity::of($source['unresolved_qty']))->toString();
            $groups[$lotId]['observation_manifest'][] = $source;
        }
        ksort($groups, SORT_STRING);

        return $groups;
    }

    private function changed(): DomainError
    {
        return new DomainError('STOCK_COUNT_OBSERVATIONS_CHANGED', 'Hàng quan sát hoặc phần loại trừ đã khác mốc kiểm kê. Hủy bản nháp và bắt đầu lại để kiểm tra nguồn hiện tại.');
    }
}
