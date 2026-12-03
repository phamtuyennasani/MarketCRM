<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Services;

use Brick\Math\BigDecimal;

final class ReportCosting
{
    /**
     * @param  array<string, string>  $quantities
     * @param  array<string, array<string, mixed>>  $prices
     * @return array<string, mixed>
     */
    public function amount(array $quantities, array $prices): array
    {
        $known = '0.0000000';
        $missing = [];
        $missingQty = '0.000';
        foreach ($quantities as $lot => $quantity) {
            if (BigDecimal::of($quantity)->isZero()) {
                continue;
            }
            $price = $prices[$lot]['unit_cost'] ?? null;
            if ($price === null) {
                $missing[] = $lot;
                $missingQty = ReportMath::add($missingQty, (string) BigDecimal::of($quantity)->abs()->toScale(3));
            } else {
                $known = ReportMath::add($known, ReportMath::product($quantity, $price), 7);
            }
        }

        return ['known_exact7' => $known, 'amount' => $missing === [] ? ReportMath::money($known) : null,
            'missing_lots' => $missing, 'missing_qty' => $missingQty, 'complete' => $missing === []];
    }

    /**
     * @param  array<string, string>  $cogs
     * @param  array<string, string>  $inventory
     * @param  array<string, string>  $waste
     * @param  array<string, array<string, mixed>>  $prices
     * @return array<string, mixed>
     */
    public function summary(array $cogs, array $inventory, array $waste, array $prices, ?string $revenue): array
    {
        $sold = $this->amount($cogs, $prices);
        $stock = $this->amount($inventory, $prices);
        $lost = $this->amount($waste, $prices);
        $missing = array_values(array_unique([...$sold['missing_lots'], ...$stock['missing_lots'], ...$lost['missing_lots']]));
        $profit = $revenue === null || ! $sold['complete'] ? null : ReportMath::money(ReportMath::add($revenue, ReportMath::negate($sold['known_exact7'], 7), 7));

        return ['known_net_cogs_exact7' => $sold['known_exact7'], 'known_waste_cost_exact7' => $lost['known_exact7'],
            'known_inventory_value_exact7' => $stock['known_exact7'], 'net_cogs_amount' => $sold['amount'], 'waste_cost_amount' => $lost['amount'],
            'inventory_value_amount' => $stock['amount'], 'gross_profit_amount' => $profit,
            'net_cogs_complete' => $sold['complete'], 'inventory_complete' => $stock['complete'], 'waste_complete' => $lost['complete'],
            'missing_lot_count' => count($missing), 'missing_sales_qty' => $sold['missing_qty'], 'missing_stock_qty' => $stock['missing_qty'],
            'missing_waste_qty' => $lost['missing_qty'], 'complete' => $missing === [], 'valuation_status' => $missing === [] ? 'LIVE' : 'PENDING_COST'];
    }
}
