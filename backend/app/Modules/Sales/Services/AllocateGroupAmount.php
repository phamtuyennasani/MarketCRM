<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Support\Decimal\Money;
use App\Support\Decimal\Quantity;
use App\Support\Decimal\UnitPrice;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

final class AllocateGroupAmount
{
    public const string ROUNDING_RULE = 'LARGEST_REMAINDER_FIFO';

    /**
     * @param  list<array{line_no: int, lot_id: string, location_id: string, balance_id: string, balance_version: int, qty: string, fifo_at: string}>  $items
     * @return array{confirmed_amount: string, items: list<array{line_no: int, lot_id: string, location_id: string, balance_id: string, balance_version: int, qty: string, fifo_at: string, exact_amount: string, line_amount: string, rounding_allocation: string}>}
     */
    public function allocate(string $totalQty, string $unitPrice, array $items): array
    {
        $quantity = Quantity::of($totalQty);
        $price = UnitPrice::of($unitPrice);
        if (! $quantity->isPositive() || $price->isNegative() || $items === []) {
            throw new InvalidArgumentException('A sale group requires positive quantity, nonnegative price and allocated items.');
        }
        $confirmed = Money::fromRoundedDecimal($price->amountFor($quantity));
        $quantitySum = Quantity::of('0');
        $floors = BigDecimal::of('0');
        $rank = [];
        $lines = [];
        $lots = [];
        $result = [];
        foreach ($items as $index => $item) {
            if ($item['line_no'] < 1 || $item['lot_id'] === '' || isset($lines[$item['line_no']]) || isset($lots[$item['lot_id']])) {
                throw new InvalidArgumentException('Allocated sale lines and lots must be unique, with stable positive line numbers.');
            }
            $lines[$item['line_no']] = true;
            $lots[$item['lot_id']] = true;
            $lineQty = Quantity::of($item['qty']);
            if (! $lineQty->isPositive()) {
                throw new InvalidArgumentException('Allocated sale item quantity must be positive.');
            }
            $quantitySum = $quantitySum->plus($lineQty);
            $exact = $price->amountFor($lineQty);
            $floor = $exact->toScale(0, RoundingMode::Floor);
            $floors = $floors->plus($floor);
            $result[] = [...$item, 'exact_amount' => (string) $exact, 'line_amount' => Money::of((string) $floor)->toString(), 'rounding_allocation' => '0'];
            if (! preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}[T ][0-9]{2}:[0-9]{2}:[0-9]{2}(?:\.[0-9]{1,6})?(?:Z|[+-][0-9]{2}:[0-9]{2})?\z/D', $item['fifo_at'])) {
                throw new InvalidArgumentException('Allocated sale FIFO time must be an absolute instant.');
            }
            try {
                $instant = new DateTimeImmutable($item['fifo_at'], new DateTimeZone('UTC'));
                $errors = DateTimeImmutable::getLastErrors();
                if ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) {
                    throw new InvalidArgumentException;
                }
            } catch (\Exception $error) {
                throw new InvalidArgumentException('Allocated sale FIFO timestamp is invalid.', previous: $error);
            }
            $rank[] = ['index' => $index, 'fraction' => $exact->minus($floor), 'fifo_at' => $instant->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z'),
                'lot_id' => $item['lot_id'], 'line_no' => $item['line_no']];
        }
        if ($quantitySum->compareTo($quantity) !== 0) {
            throw new InvalidArgumentException('Allocated quantities must sum to the confirmed sale group quantity.');
        }
        $remainder = $confirmed->toBigDecimal()->minus($floors)->toInt();
        usort($rank, fn (array $a, array $b): int => $b['fraction']->compareTo($a['fraction'])
            ?: strcmp($a['fifo_at'], $b['fifo_at']) ?: strcmp($a['lot_id'], $b['lot_id']) ?: $a['line_no'] <=> $b['line_no']);
        $winners = [];
        foreach ($rank as $position => $entry) {
            if ($position >= $remainder) {
                break;
            }
            $winners[$entry['index']] = true;
        }
        foreach ($result as $index => $item) {
            if (isset($winners[$index])) {
                $result[$index] = [...$item, 'rounding_allocation' => '1',
                    'line_amount' => Money::of($item['line_amount'])->plus(Money::of('1'))->toString()];
            }
        }

        return ['confirmed_amount' => $confirmed->toString(), 'items' => $result];
    }
}
