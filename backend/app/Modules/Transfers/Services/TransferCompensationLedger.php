<?php

declare(strict_types=1);

namespace App\Modules\Transfers\Services;

use App\Models\Shift;
use App\Models\StockLocation;
use App\Models\TransferCompensation;
use App\Support\Decimal\Quantity;
use InvalidArgumentException;

final class TransferCompensationLedger
{
    public const array TYPES = ['COUNT_CORRECTION' => 'COUNT_COMPENSATION', 'SUPPLEMENT_DISPATCH' => 'TRANSFER_ADDITIONAL_DISPATCH',
        'SUPPLEMENT_RECEIPT' => 'TRANSFER_ADDITIONAL_RECEIPT'];

    /** @return list<string> */
    public function stages(TransferCompensation $case): array
    {
        return $case->mode === 'COUNT_CORRECTION'
            ? ['COUNT_CORRECTION', 'SUPPLEMENT_DISPATCH', 'SUPPLEMENT_RECEIPT'] : ['SUPPLEMENT_DISPATCH', 'SUPPLEMENT_RECEIPT'];
    }

    /** @return list<array<string, mixed>> */
    public function lines(TransferCompensation $case, string $stage, Shift $shift, string $connection = 'mysql'): array
    {
        $source = StockLocation::on($connection)->where('type', 'SITE')->where('site_id', $case->source_site_id)->firstOrFail();
        $destination = StockLocation::on($connection)->where('type', 'SITE')->where('site_id', $case->destination_site_id)->firstOrFail();
        $transit = StockLocation::on($connection)->where('type', 'TRANSIT')->where('transfer_id', $case->transfer_id)->whereNull('site_id')->firstOrFail();
        $positive = $case->qty;
        $negative = Quantity::of($positive)->negated()->toString();
        $row = fn (string $location, string $condition, string $qty): array => ['site_id' => $shift->site_id, 'location_id' => $location,
            'lot_id' => $case->lot_id, 'condition' => $condition, 'qty_delta' => $qty, 'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id];

        return match ($stage) {
            'COUNT_CORRECTION' => [$row($source->id, 'SELLABLE', $positive)],
            'SUPPLEMENT_DISPATCH' => [$row($source->id, 'SELLABLE', $negative), $row($transit->id, 'SELLABLE', $positive)],
            'SUPPLEMENT_RECEIPT' => [$row($transit->id, 'SELLABLE', $negative), $row($destination->id, $case->receipt_condition, $positive)],
            default => throw new InvalidArgumentException('Unsupported compensation stage.'),
        };
    }
}
