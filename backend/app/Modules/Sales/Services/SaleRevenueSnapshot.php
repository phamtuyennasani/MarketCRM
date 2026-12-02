<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Models\Sale;
use App\Models\SaleCorrection;
use App\Models\SaleReturn;
use App\Models\SaleReturnLine;
use App\Models\Shift;
use App\Support\Decimal\Money;
use App\Support\Decimal\Quantity;
use Brick\Math\BigDecimal;

final class SaleRevenueSnapshot
{
    /** No time/UUID high-water mark. Caller owns Site lock or a consistent report snapshot.
     * @return array{revenue_totals: array<string, int|string>, revenue_source_manifest: list<array<string, mixed>>}
     */
    public function capture(Shift $shift, string $connection = 'mysql'): array
    {
        $rawQty = Quantity::of('0');
        $rawAmount = Money::of('0');
        $voidQty = Quantity::of('0');
        $voidBase = Money::of('0');
        $voidEffective = Money::of('0');
        $voidLinked = Money::of('0');
        $returnQty = Quantity::of('0');
        $returnBase = Money::of('0');
        $returnEffective = Money::of('0');
        $returnLinked = Money::of('0');
        $priceDelta = BigDecimal::of('0');
        $rawCount = 0;
        $voidCount = 0;
        $manifest = [];
        foreach (Sale::on($connection)->where('site_id', $shift->site_id)->where('shift_id', $shift->id)->orderBy('id')->get() as $sale) {
            $rawCount++;
            $rawQty = $rawQty->plus(Quantity::of($sale->total_qty));
            $rawAmount = $rawAmount->plus(Money::of($sale->total_amount));
            $manifest[] = ['type' => 'SALE', 'id' => $sale->id, 'version' => $sale->version, 'posted_at' => $sale->posted_at->format('Y-m-d\TH:i:s.u\Z')];
        }
        foreach (SaleCorrection::on($connection)->where('site_id', $shift->site_id)->where('shift_id', $shift->id)->where('status', 'POSTED')->orderBy('id')->get() as $correction) {
            if ($correction->type === 'PRICE') {
                $priceDelta = $priceDelta->plus(Money::of($correction->total_revenue_delta)->toBigDecimal());
            } else {
                $voidCount++;
                $voidQty = $voidQty->plus(Quantity::of($correction->affected_qty));
                $voidBase = $voidBase->plus(Money::of($correction->base_void_amount));
                $voidEffective = $voidEffective->plus(Money::of($correction->effective_void_amount));
                $voidLinked = $voidLinked->plus(Money::of($correction->linked_void_delta));
            }
            $manifest[] = ['type' => $correction->type, 'id' => $correction->id, 'sale_id' => $correction->sale_id, 'version' => $correction->version,
                'posted_at' => $correction->posted_at->format('Y-m-d\TH:i:s.u\Z')];
        }
        $returns = SaleReturn::on($connection)->where('site_id', $shift->site_id)->where('shift_id', $shift->id)->where('status', 'POSTED')->orderBy('id')->get();
        foreach ($returns as $return) {
            $returnQty = $returnQty->plus(Quantity::of($return->total_qty));
            $returnBase = $returnBase->plus(Money::of($return->total_original_amount));
            $returnEffective = $returnEffective->plus(Money::of($return->total_effective_amount));
            $returnLinked = $returnLinked->plus(Money::of($return->price_reversal_delta));
            $manifest[] = ['type' => 'RETURN', 'id' => $return->id, 'sale_id' => $return->sale_id, 'version' => $return->version,
                'posted_at' => $return->posted_at->format('Y-m-d\TH:i:s.u\Z')];
        }
        $conditions = ['SELLABLE' => Quantity::of('0'), 'HOLD' => Quantity::of('0'), 'DESTROY' => Quantity::of('0')];
        foreach (SaleReturnLine::on($connection)->whereIn('sale_return_id', $returns->modelKeys())->orderBy('id')->get() as $line) {
            $conditions[$line->disposition] = $conditions[$line->disposition]->plus(Quantity::of($line->qty));
        }
        $priceAmount = Money::of((string) $priceDelta);
        $net = Money::of((string) $rawAmount->toBigDecimal()->plus($priceDelta)->minus($voidBase->toBigDecimal())
            ->minus($returnBase->toBigDecimal())->plus($voidLinked->toBigDecimal())->plus($returnLinked->toBigDecimal()));

        return ['revenue_totals' => ['schema' => 1, 'raw_sales_count' => $rawCount, 'raw_sales_qty' => $rawQty->toString(), 'raw_sales_amount' => $rawAmount->toString(),
            'valid_sales_count' => $rawCount - $voidCount, 'valid_sales_qty' => $rawQty->minus($voidQty)->toString(),
            'void_count' => $voidCount, 'void_qty' => $voidQty->toString(), 'void_base_amount' => $voidBase->toString(),
            'void_effective_amount' => $voidEffective->toString(), 'linked_void_delta' => $voidLinked->toString(),
            'return_count' => $returns->count(), 'return_qty' => $returnQty->toString(), 'return_base_amount' => $returnBase->toString(),
            'return_effective_amount' => $returnEffective->toString(), 'linked_return_delta' => $returnLinked->toString(),
            'return_sellable_qty' => $conditions['SELLABLE']->toString(), 'return_hold_qty' => $conditions['HOLD']->toString(), 'return_destroy_qty' => $conditions['DESTROY']->toString(),
            'price_correction_delta' => $priceAmount->toString(), 'net_sales_amount' => $net->toString()], 'revenue_source_manifest' => $manifest];
    }
}
