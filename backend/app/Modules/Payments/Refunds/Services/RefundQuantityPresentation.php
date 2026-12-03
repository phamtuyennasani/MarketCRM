<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Services;

use App\Modules\Payments\Refunds\Data\ReturnResolutionSnapshot;
use App\Modules\Payments\Refunds\Sources\ReturnStockSourceProof;
use App\Modules\Payments\Refunds\Support\RefundGuard;
use App\Support\Decimal\Quantity;
use Illuminate\Support\Facades\DB;
use LogicException;

/** A bounded projection of the exact stock prefix already selected by the proven financial snapshot. */
class RefundQuantityPresentation
{
    public function __construct(private ReturnStockSourceProof $stock) {}

    /** @return array{source_received_qty:string,sale_received_qty:string,sale_remaining_returnable_qty:string} */
    public function read(ReturnResolutionSnapshot $snapshot, string $connection = 'mysql_report'): array
    {
        if (DB::connection($connection)->transactionLevel() < 1) {
            throw new LogicException('Refund quantities require the owning consistent snapshot.');
        }
        $header = $snapshot->body['resolution'];
        $manifest = $this->stock->historicalPrefix($header['source_kind'], $header['source_id'],
            $snapshot->body['sale']['stock_fingerprint'], $connection);
        $prefix = $manifest['prefix'];
        $received = Quantity::of('0');
        $source = null;
        foreach ($prefix['returns'] as $row) {
            $qty = Quantity::of($row['total_qty']);
            $received = $received->plus($qty);
            if ($header['source_kind'] === 'RETURN' && $row['id'] === $header['source_id']) {
                $source = $qty;
            }
        }
        foreach ($prefix['corrections'] as $row) {
            if ($row['type'] === 'VOID') {
                $qty = Quantity::of($row['affected_qty']);
                $received = $received->plus($qty);
                if ($header['source_kind'] === 'VOID' && $row['id'] === $header['source_id']) {
                    $source = $qty;
                }
            }
        }
        $remaining = Quantity::of($prefix['sale']['total_qty'])->minus($received);
        RefundGuard::check($source !== null && ! $remaining->isNegative(), 'REFUND_SOURCE_QUANTITY');

        return ['source_received_qty' => $source->toString(), 'sale_received_qty' => $received->toString(),
            'sale_remaining_returnable_qty' => $remaining->toString()];
    }
}
