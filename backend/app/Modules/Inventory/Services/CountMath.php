<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Services;

use App\Support\Decimal\Quantity;
use InvalidArgumentException;

final class CountMath
{
    /** @return array{book_qty:string,actual_qty:?string,new_waste_qty:string,expected_qty:string,adjustment_qty:?string} */
    public function line(mixed $bookQty, mixed $actualQty, mixed $newWasteQty = '0'): array
    {
        $book = Quantity::of($bookQty);
        $waste = Quantity::of($newWasteQty);
        $actual = $actualQty === null ? null : Quantity::of($actualQty);
        if ($book->isNegative() || $waste->isNegative() || $actual?->isNegative()) {
            throw new InvalidArgumentException('Count quantities cannot be negative.');
        }
        if ($waste->compareTo($book) > 0) {
            throw new InvalidArgumentException('New waste cannot exceed the frozen book quantity.');
        }
        $expected = $book->minus($waste);

        return ['book_qty' => $book->toString(), 'actual_qty' => $actual?->toString(), 'new_waste_qty' => $waste->toString(), 'expected_qty' => $expected->toString(), 'adjustment_qty' => $actual?->minus($expected)->toString()];
    }

    /**
     * @param  list<array{book_qty:mixed,actual_qty:mixed,new_waste_qty:mixed}>  $lines
     * @return array{book_qty:string,actual_qty:?string,new_waste_qty:string,expected_qty:string,adjustment_qty:?string}
     */
    public function totals(array $lines): array
    {
        $book = Quantity::of('0');
        $actual = Quantity::of('0');
        $waste = Quantity::of('0');
        $expected = Quantity::of('0');
        $adjustment = Quantity::of('0');
        $complete = true;
        foreach ($lines as $input) {
            $line = $this->line($input['book_qty'], $input['actual_qty'], $input['new_waste_qty']);
            $book = $book->plus(Quantity::of($line['book_qty']));
            $waste = $waste->plus(Quantity::of($line['new_waste_qty']));
            $expected = $expected->plus(Quantity::of($line['expected_qty']));
            if ($line['actual_qty'] === null || $line['adjustment_qty'] === null) {
                $complete = false;
            } else {
                $actual = $actual->plus(Quantity::of($line['actual_qty']));
                $adjustment = $adjustment->plus(Quantity::of($line['adjustment_qty']));
            }
        }

        return ['book_qty' => $book->toString(), 'actual_qty' => $complete ? $actual->toString() : null, 'new_waste_qty' => $waste->toString(), 'expected_qty' => $expected->toString(), 'adjustment_qty' => $complete ? $adjustment->toString() : null];
    }
}
