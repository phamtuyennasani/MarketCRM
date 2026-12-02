<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Sources;

use App\Models\Transfer;
use App\Models\TransferTransitWaste;
use App\Models\User;
use App\Modules\Transfers\Services\TransferStockProof;

final class TransferTransitWasteStockSourceResolver implements StockSourceResolver
{
    public function __construct(private TransferStockProof $proof) {}

    public function siteIds(string $documentId): array
    {
        $source = TransferTransitWaste::query()->whereKey($documentId)->firstOrFail();
        $transfer = Transfer::query()->whereKey($source->transfer_id)->firstOrFail();

        return [$transfer->source_site_id, $transfer->destination_site_id];
    }

    public function authorize(User $actor, string $type, string $documentId, array $lines): void
    {
        $this->proof->waste($actor, $type, $documentId, $lines);
    }
}
