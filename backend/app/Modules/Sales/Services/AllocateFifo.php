<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Support\Decimal\Quantity;
use App\Support\Errors\DomainError;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/** Pure calculation over one site's eligible SELLABLE balances; the caller owns scope and locks. */
final class AllocateFifo
{
    /**
     * @param  list<array{product_id: string, total_qty: string}>  $groups
     * @param  list<array{product_id: string, lot_id: string, location_id: string, balance_id: string, qty: string, version: int, fifo_at: string}>  $candidates
     * @return list<array{group_no: int, product_id: string, total_qty: string, items: list<array{line_no: int, lot_id: string, location_id: string, balance_id: string, balance_version: int, qty: string, fifo_at: string}>}>
     */
    public function allocate(array $groups, array $candidates): array
    {
        if ($groups === []) {
            throw new InvalidArgumentException('FIFO groups and candidates must be lists, with at least one group.');
        }
        $stocks = [];
        $balances = [];
        $lots = [];
        foreach ($candidates as $candidate) {
            foreach (['product_id', 'lot_id', 'location_id', 'balance_id', 'fifo_at'] as $field) {
                if ($candidate[$field] === '') {
                    throw new InvalidArgumentException('FIFO candidate identifiers and time are required.');
                }
            }
            if ($candidate['version'] < 1 || $candidate['version'] > 4294967295) {
                throw new InvalidArgumentException('FIFO balance version must be a positive database version.');
            }
            if (isset($balances[$candidate['balance_id']]) || isset($lots[$candidate['lot_id']])) {
                throw new InvalidArgumentException('FIFO candidates must contain each balance and lot only once.');
            }
            $balances[$candidate['balance_id']] = true;
            $lots[$candidate['lot_id']] = true;
            $quantity = Quantity::of($candidate['qty']);
            if ($quantity->isNegative()) {
                throw new InvalidArgumentException('FIFO cannot allocate a negative stock balance.');
            }
            $stocks[] = [...$candidate, 'fifo_at' => $this->instant($candidate['fifo_at']), 'remaining' => $quantity];
        }
        usort($stocks, fn (array $a, array $b): int => strcmp($a['fifo_at'], $b['fifo_at']) ?: strcmp($a['lot_id'], $b['lot_id']));
        $result = [];
        $lineNo = 0;
        $orderTotal = Quantity::of('0');
        foreach ($groups as $index => $group) {
            if ($group['product_id'] === '') {
                throw new InvalidArgumentException('FIFO group product is required.');
            }
            $requested = Quantity::of($group['total_qty']);
            if (! $requested->isPositive()) {
                throw new InvalidArgumentException('FIFO group quantity must be positive.');
            }
            $orderTotal = $orderTotal->plus($requested);
            $remaining = $requested;
            $items = [];
            foreach ($stocks as &$stock) {
                if ($stock['product_id'] !== $group['product_id'] || ! $stock['remaining']->isPositive()) {
                    continue;
                }
                $take = $stock['remaining']->compareTo($remaining) <= 0 ? $stock['remaining'] : $remaining;
                $items[] = ['line_no' => ++$lineNo, 'lot_id' => $stock['lot_id'], 'location_id' => $stock['location_id'],
                    'balance_id' => $stock['balance_id'], 'balance_version' => $stock['version'], 'qty' => $take->toString(), 'fifo_at' => $stock['fifo_at']];
                $stock['remaining'] = $stock['remaining']->minus($take);
                $remaining = $remaining->minus($take);
                if ($remaining->isZero()) {
                    break;
                }
            }
            unset($stock);
            if (! $remaining->isZero()) {
                throw new DomainError('INSUFFICIENT_STOCK', 'Không đủ hàng bán được tại điểm này. Hãy xem lại số kg.', 409,
                    ['group_no' => $index + 1, 'product_id' => $group['product_id'], 'requested_qty' => $requested->toString(), 'available_qty' => $requested->minus($remaining)->toString()]);
            }
            $result[] = ['group_no' => $index + 1, 'product_id' => $group['product_id'], 'total_qty' => $requested->toString(), 'items' => $items];
        }

        return $result;
    }

    private function instant(string $value): string
    {
        if (! preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}[T ][0-9]{2}:[0-9]{2}:[0-9]{2}(?:\.[0-9]{1,6})?(?:Z|[+-][0-9]{2}:[0-9]{2})?\z/D', $value)) {
            throw new InvalidArgumentException('FIFO timestamp must be an absolute instant.');
        }
        try {
            $instant = new DateTimeImmutable($value, new DateTimeZone('UTC'));
            $errors = DateTimeImmutable::getLastErrors();
            if ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) {
                throw new InvalidArgumentException('FIFO timestamp is invalid.');
            }

            return $instant->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z');
        } catch (\Exception $error) {
            throw new InvalidArgumentException('FIFO timestamp is invalid.', previous: $error);
        }
    }
}
