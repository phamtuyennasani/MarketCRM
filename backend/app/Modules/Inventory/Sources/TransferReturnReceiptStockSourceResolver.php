<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Sources;

use App\Models\TransferReturnReceipt;
use App\Models\User;
use App\Modules\Transfers\Services\TransferReturnStockProof;

final class TransferReturnReceiptStockSourceResolver implements StockSourceResolver
{
    public function __construct(private TransferReturnStockProof $proof) {}

    public function siteIds(string $documentId): array
    {
        $transfer = TransferReturnReceipt::query()->findOrFail($documentId)->transfer;

        return [$transfer->source_site_id, $transfer->destination_site_id];
    }

    public function authorize(User $actor, string $type, string $documentId, array $lines): void
    {
        $this->proof->authorize($actor, $type, $documentId, $lines);
    }
}
