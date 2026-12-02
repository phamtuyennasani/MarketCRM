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
use OverflowException;

final class AllocatePriceCorrection
{
    public function __construct(private AllocateReturnAmount $returns) {}

    /**
     * @param  list<array{sale_group_id: string, new_unit_price: string}>  $groups
     * @param  list<array<string, mixed>>  $items
     * @return array{groups: list<array<string, mixed>>, items: list<array<string, mixed>>, totals: array{affected_qty: string, total_revenue_delta: string}}
     */
    public function allocate(array $groups, array $items): array
    {
        if ($groups === [] || $items === []) {
            throw new InvalidArgumentException('Price correction requires nonempty groups and original items.');
        }
        $states = [];
        $numbers = [];
        foreach ($items as $item) {
            $state = $this->returns->inspect($item);
            if (isset($states[$state['sale_item_id']]) || isset($numbers[$state['line_no']])) {
                throw new InvalidArgumentException('Original item identities and line numbers must be unique.');
            }
            $states[$state['sale_item_id']] = $state;
            $numbers[$state['line_no']] = true;
        }
        $seen = [];
        $resultGroups = [];
        $resultItems = [];
        $totalQty = Quantity::of('0');
        $totalDelta = Money::of('0');
        foreach ($groups as $group) {
            $id = $group['sale_group_id'];
            $price = UnitPrice::of($group['new_unit_price']);
            if ($id === '' || isset($seen[$id]) || $price->isNegative()) {
                throw new InvalidArgumentException('Price groups must be unique with nonnegative exact prices.');
            }
            $seen[$id] = true;
            $candidates = array_values(array_filter($states, fn (array $item): bool => $item['sale_group_id'] === $id && Quantity::of($item['remaining_qty'])->isPositive()));
            if ($candidates === []) {
                throw new InvalidArgumentException('Requested group must contain remaining original quantity.');
            }
            usort($candidates, fn (array $a, array $b): int => $a['line_no'] <=> $b['line_no']);
            $qty = Quantity::of('0');
            $floorTotal = BigDecimal::of('0');
            $rank = [];
            $rows = [];
            foreach ($candidates as $index => $item) {
                $eligible = Quantity::of($item['remaining_qty']);
                $qty = $qty->plus($eligible);
                $exact = $price->amountFor($eligible);
                $floor = $exact->toScale(0, RoundingMode::Floor);
                $floorTotal = $floorTotal->plus($floor);
                $basis = $item['price_basis'];
                if (($basis['basis_version'] ?? 0) >= 4294967295) {
                    throw new OverflowException('Price basis version exceeds the database range.');
                }
                $rows[] = ['sale_item_id' => $item['sale_item_id'], 'sale_group_id' => $id, 'lot_id' => $item['lot_id'], 'product_id' => $item['product_id'],
                    'basis_version' => ($basis['basis_version'] ?? 0) + 1, 'previous_basis_id' => $basis['id'] ?? null,
                    'returned_qty_at_basis' => $item['returned_qty'], 'eligible_qty' => $eligible->toString(),
                    'original_returned_amount_at_basis' => $item['returned_original_amount'], 'effective_remaining_before' => $item['effective_remaining_amount'],
                    'target_remaining_amount' => Money::of((string) $floor)->toString(), 'new_unit_price' => $price->toString(),
                    'exact_amount' => (string) $exact, 'rounding_allocation' => '0'];
                $rank[] = ['index' => $index, 'fraction' => $exact->minus($floor), 'fifo_at' => $this->instant($item['fifo_at'] ?? null),
                    'lot_id' => $item['lot_id'], 'line_no' => $item['line_no']];
            }
            $confirmed = Money::fromRoundedDecimal($price->amountFor($qty));
            $remainder = $confirmed->toBigDecimal()->minus($floorTotal)->toInt();
            usort($rank, fn (array $a, array $b): int => $b['fraction']->compareTo($a['fraction'])
                ?: strcmp($a['fifo_at'], $b['fifo_at']) ?: strcmp($a['lot_id'], $b['lot_id']) ?: $a['line_no'] <=> $b['line_no']);
            $winners = [];
            foreach ($rank as $position => $entry) {
                if ($position >= $remainder) {
                    break;
                }
                $winners[$entry['index']] = true;
            }
            foreach ($rows as $index => $row) {
                if (isset($winners[$index])) {
                    $row['target_remaining_amount'] = Money::of($row['target_remaining_amount'])->plus(Money::of('1'))->toString();
                    $row['rounding_allocation'] = '1';
                }
                $delta = Money::of($row['target_remaining_amount'])->minus(Money::of($row['effective_remaining_before']));
                $row['amount_delta'] = $delta->toString();
                $resultItems[] = $row;
                $totalDelta = $totalDelta->plus($delta);
            }
            $resultGroups[] = ['sale_group_id' => $id, 'remaining_qty' => $qty->toString(), 'confirmed_amount' => $confirmed->toString(),
                'new_unit_price' => $price->toString(), 'rounding_rule' => AllocateGroupAmount::ROUNDING_RULE];
            $totalQty = $totalQty->plus($qty);
        }

        return ['groups' => $resultGroups, 'items' => $resultItems,
            'totals' => ['affected_qty' => $totalQty->toString(), 'total_revenue_delta' => $totalDelta->toString()]];
    }

    private function instant(mixed $value): string
    {
        if (! is_string($value) || ! preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}[T ][0-9]{2}:[0-9]{2}:[0-9]{2}(?:\.[0-9]{1,6})?(?:Z|[+-][0-9]{2}:[0-9]{2})?\z/D', $value)) {
            throw new InvalidArgumentException('Original FIFO time must be an absolute instant.');
        }
        try {
            $instant = new DateTimeImmutable($value, new DateTimeZone('UTC'));
            $errors = DateTimeImmutable::getLastErrors();
            if ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) {
                throw new InvalidArgumentException;
            }
        } catch (\Exception $error) {
            throw new InvalidArgumentException('Invalid original FIFO time.', previous: $error);
        }

        return $instant->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z');
    }
}
