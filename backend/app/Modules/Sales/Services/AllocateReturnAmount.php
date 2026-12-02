<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Support\Decimal\Money;
use App\Support\Decimal\Quantity;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

final class AllocateReturnAmount
{
    public function cumulative(mixed $originalQty, mixed $originalAmount, mixed $returnedQty): string
    {
        $original = Quantity::of($originalQty);
        $amount = Money::of($originalAmount);
        $returned = Quantity::of($returnedQty);
        if (! $original->isPositive() || $amount->isNegative() || $returned->isNegative() || $returned->compareTo($original) > 0) {
            throw new InvalidArgumentException('Cumulative return must be within the original quantity and nonnegative amount.');
        }

        return Money::of((string) $amount->toBigDecimal()->multipliedBy($returned->toBigDecimal())
            ->dividedBy($original->toBigDecimal(), 0, RoundingMode::HalfUp))->toString();
    }

    /** Validate a persisted real or virtual basis before allocating more quantity.
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    public function inspect(array $item): array
    {
        foreach (['sale_item_id', 'sale_group_id', 'lot_id', 'product_id'] as $field) {
            if (! isset($item[$field]) || ! is_string($item[$field]) || $item[$field] === '') {
                throw new InvalidArgumentException('A return item requires its original source identity.');
            }
        }
        if (! isset($item['line_no']) || ! is_int($item['line_no']) || $item['line_no'] < 1) {
            throw new InvalidArgumentException('Original line number must be a positive integer.');
        }
        $original = Quantity::of($item['original_qty'] ?? null);
        $amount = Money::of($item['original_amount'] ?? null);
        $returned = Quantity::of($item['returned_qty'] ?? null);
        $returnedAmount = Money::of($item['returned_original_amount'] ?? null);
        if ($returnedAmount->toString() !== $this->cumulative($original->toString(), $amount->toString(), $returned->toString())) {
            throw new InvalidArgumentException('Returned original amount does not match cumulative history.');
        }
        $basis = $item['price_basis'] ?? null;
        if ($basis !== null && ! is_array($basis)) {
            throw new InvalidArgumentException('Price basis must be a source snapshot.');
        }
        if ($basis !== null) {
            foreach (['id', 'basis_version', 'returned_qty_at_basis', 'eligible_qty', 'original_returned_amount_at_basis', 'target_remaining_amount'] as $field) {
                if (! isset($basis[$field])) {
                    throw new InvalidArgumentException('A real price basis requires every persisted amount and quantity.');
                }
            }
        }
        $start = Quantity::of($basis['returned_qty_at_basis'] ?? '0');
        $eligible = Quantity::of($basis['eligible_qty'] ?? $original->toString());
        $target = Money::of($basis['target_remaining_amount'] ?? $amount->toString());
        if ($basis !== null && (! is_string($basis['id']) || $basis['id'] === ''
            || ! is_int($basis['basis_version']) || $basis['basis_version'] < 1
            || Money::of($basis['original_returned_amount_at_basis'])->toString() !== $this->cumulative($original->toString(), $amount->toString(), $start->toString()))) {
            throw new InvalidArgumentException('Price basis identity or original amount is inconsistent.');
        }
        if ($start->isNegative() || ! $eligible->isPositive() || $target->isNegative()
            || $start->plus($eligible)->compareTo($original) !== 0 || $returned->compareTo($start) < 0) {
            throw new InvalidArgumentException('Price basis must cover exactly the unreturned original quantity.');
        }
        $consumed = Quantity::of($item['basis_consumed_qty'] ?? null);
        $basisReturned = Money::of($item['basis_returned_amount'] ?? null);
        if ($consumed->toString() !== $returned->minus($start)->toString()
            || $basisReturned->toString() !== $this->cumulative($eligible->toString(), $target->toString(), $consumed->toString())) {
            throw new InvalidArgumentException('Consumed quantity or amount does not match the active basis.');
        }

        return [...$item, 'original_qty' => $original->toString(), 'original_amount' => $amount->toString(),
            'returned_qty' => $returned->toString(), 'returned_original_amount' => $returnedAmount->toString(),
            'price_basis' => $basis, 'basis_consumed_qty' => $consumed->toString(), 'basis_returned_amount' => $basisReturned->toString(),
            'remaining_qty' => $original->minus($returned)->toString(), 'effective_remaining_amount' => $target->minus($basisReturned)->toString()];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  list<array{sale_item_id: string, qty: string, disposition: string}>  $fragments
     * @return array{items: list<array<string, mixed>>, totals: array{total_qty: string, total_original_amount: string, total_effective_amount: string, price_reversal_delta: string}}
     */
    public function allocate(array $items, array $fragments): array
    {
        if ($items === [] || $fragments === []) {
            throw new InvalidArgumentException('Return allocation requires nonempty source and fragment lists.');
        }
        $states = [];
        $numbers = [];
        foreach ($items as $item) {
            $state = $this->inspect($item);
            if (isset($states[$state['sale_item_id']]) || isset($numbers[$state['line_no']])) {
                throw new InvalidArgumentException('Original item identities and line numbers must be unique.');
            }
            $states[$state['sale_item_id']] = $state;
            $numbers[$state['line_no']] = true;
        }
        $requested = [];
        $duplicates = [];
        $ordered = [];
        $order = ['SELLABLE' => 0, 'HOLD' => 1, 'DESTROY' => 2];
        foreach ($fragments as $index => $fragment) {
            $id = $fragment['sale_item_id'];
            $disposition = $fragment['disposition'];
            if (! isset($states[$id], $order[$disposition]) || isset($duplicates[$id.'|'.$disposition])) {
                throw new InvalidArgumentException('Return source or disposition is invalid or duplicated.');
            }
            $qty = Quantity::of($fragment['qty']);
            if (! $qty->isPositive()) {
                throw new InvalidArgumentException('Each return fragment must have positive exact quantity.');
            }
            $requested[$id] = Quantity::of($requested[$id] ?? '0')->plus($qty)->toString();
            if (Quantity::of($requested[$id])->compareTo(Quantity::of($states[$id]['remaining_qty'])) > 0) {
                throw new InvalidArgumentException('Total fragments exceed remaining original quantity.');
            }
            $duplicates[$id.'|'.$disposition] = true;
            $ordered[] = ['input_index' => $index, 'sale_item_id' => $id, 'qty' => $qty->toString(), 'disposition' => $disposition];
        }
        usort($ordered, fn (array $a, array $b): int => $states[$a['sale_item_id']]['line_no'] <=> $states[$b['sale_item_id']]['line_no']
            ?: $order[$a['disposition']] <=> $order[$b['disposition']]);
        $result = [];
        $totalQty = Quantity::of('0');
        $totalBase = Money::of('0');
        $totalNet = Money::of('0');
        foreach ($ordered as $fragment) {
            $id = $fragment['sale_item_id'];
            $item = $states[$id];
            $qty = Quantity::of($fragment['qty']);
            $before = Quantity::of($item['returned_qty']);
            $after = $before->plus($qty);
            $basis = $item['price_basis'];
            $consumedBefore = Quantity::of($item['basis_consumed_qty']);
            $consumedAfter = $consumedBefore->plus($qty);
            $baseAfter = $this->cumulative($item['original_qty'], $item['original_amount'], $after->toString());
            $netAfter = $this->cumulative($basis['eligible_qty'] ?? $item['original_qty'], $basis['target_remaining_amount'] ?? $item['original_amount'], $consumedAfter->toString());
            $base = Money::of($baseAfter)->minus(Money::of($item['returned_original_amount']));
            $net = Money::of($netAfter)->minus(Money::of($item['basis_returned_amount']));
            $result[] = [...$fragment, 'line_no' => count($result) + 1, 'sale_group_id' => $item['sale_group_id'],
                'lot_id' => $item['lot_id'], 'product_id' => $item['product_id'], 'condition' => $fragment['disposition'] === 'SELLABLE' ? 'SELLABLE' : 'HOLD',
                'price_basis_id' => $basis['id'] ?? null, 'original_returned_qty_before' => $before->toString(), 'original_returned_qty_after' => $after->toString(),
                'basis_consumed_before' => $consumedBefore->toString(), 'basis_consumed_after' => $consumedAfter->toString(),
                'allocated_return_amount' => $base->toString(), 'effective_return_amount' => $net->toString(), 'linked_revenue_delta' => $base->minus($net)->toString()];
            $states[$id] = [...$item, 'returned_qty' => $after->toString(), 'returned_original_amount' => $baseAfter,
                'basis_consumed_qty' => $consumedAfter->toString(), 'basis_returned_amount' => $netAfter];
            $totalQty = $totalQty->plus($qty);
            $totalBase = $totalBase->plus($base);
            $totalNet = $totalNet->plus($net);
        }

        return ['items' => $result, 'totals' => ['total_qty' => $totalQty->toString(), 'total_original_amount' => $totalBase->toString(),
            'total_effective_amount' => $totalNet->toString(), 'price_reversal_delta' => $totalBase->minus($totalNet)->toString()]];
    }
}
