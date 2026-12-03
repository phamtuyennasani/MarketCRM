<?php

declare(strict_types=1);

namespace App\Modules\Payments\Services;

use App\Support\Decimal\Money;
use InvalidArgumentException;

/** Exact calculation only; this DTO neither authorizes nor writes a transaction. */
final readonly class SettlementPlan
{
    public function __construct(
        public string $operation,
        public ?string $saleKind,
        public ?string $totalSale,
        public string $amountTendered,
        public string $paidAtCheckout,
        public string $debtAddedAtCheckout,
        public string $debtCollectionAmount,
        public string $changeAmount,
        public string $retainedAmount,
        public string $debtBefore,
        public string $debtAfter,
        public ?string $paymentStatusAtCheckout,
    ) {}

    public function receiptKind(): ?string
    {
        return Money::of($this->retainedAmount)->isPositive() ? $this->operation : null;
    }

    /** @return list<array{kind: string, amount: string}> */
    public function components(): array
    {
        $components = [];
        if (Money::of($this->paidAtCheckout)->isPositive()) {
            $components[] = ['kind' => 'CURRENT_SALE', 'amount' => $this->paidAtCheckout];
        }
        if (Money::of($this->debtCollectionAmount)->isPositive()) {
            $components[] = ['kind' => 'DEBT_COLLECTION', 'amount' => $this->debtCollectionAmount];
        }

        return $components;
    }

    /** Check the actual cash projection before any business rows are written. */
    public function assertCashCapacity(string $cashBefore): string
    {
        $before = Money::of($cashBefore);
        if ($before->isNegative()) {
            throw new InvalidArgumentException('Cash balance must not be negative.');
        }

        return $before->plus(Money::of($this->retainedAmount))->toString();
    }

    /** No aggregate cash balance is exposed to a receipt-only reader.
     * @return array<string, string|null>
     */
    public function toArray(): array
    {
        return [
            'operation' => $this->operation, 'sale_kind' => $this->saleKind, 'total_sale' => $this->totalSale,
            'amount_tendered' => $this->amountTendered, 'paid_at_checkout' => $this->paidAtCheckout,
            'debt_added_at_checkout' => $this->debtAddedAtCheckout, 'debt_collection_amount' => $this->debtCollectionAmount,
            'change_amount' => $this->changeAmount, 'retained_amount' => $this->retainedAmount,
            'debt_before' => $this->debtBefore, 'debt_after' => $this->debtAfter,
            'payment_status_at_checkout' => $this->paymentStatusAtCheckout,
        ];
    }
}
