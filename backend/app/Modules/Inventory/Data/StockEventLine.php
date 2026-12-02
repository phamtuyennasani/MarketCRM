<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Data;

use App\Support\Decimal\Quantity;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use OverflowException;

final readonly class StockEventLine
{
    private function __construct(
        public string $siteId,
        public string $locationId,
        public string $lotId,
        public string $condition,
        public Quantity $quantity,
        public ?string $shiftId,
        public ?string $periodId,
    ) {}

    /** @param array<string, mixed> $validated */
    public static function fromValidated(array $validated, int $index): self
    {
        try {
            $qty = Quantity::of($validated['qty_delta']);
        } catch (InvalidArgumentException|OverflowException) {
            throw ValidationException::withMessages(['lines.'.$index.'.qty_delta' => 'Khối lượng phải là chuỗi thập phân chính xác, tối đa 15 chữ số nguyên và 3 chữ số lẻ.']);
        }
        if ($qty->isZero()) {
            throw ValidationException::withMessages(['lines.'.$index.'.qty_delta' => 'Không ghi phát sinh kho 0 kg.']);
        }

        return new self($validated['site_id'], $validated['location_id'], $validated['lot_id'], $validated['condition'], $qty,
            $validated['shift_id'] ?? null, $validated['business_period_id'] ?? null);
    }

    /** @return array{site_id: string, location_id: string, lot_id: string, condition: string, qty_delta: string, shift_id: ?string, business_period_id: ?string} */
    public function toArray(): array
    {
        return ['site_id' => $this->siteId, 'location_id' => $this->locationId, 'lot_id' => $this->lotId, 'condition' => $this->condition,
            'qty_delta' => $this->quantity->toString(), 'shift_id' => $this->shiftId, 'business_period_id' => $this->periodId];
    }
}
