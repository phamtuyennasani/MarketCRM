<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Sources;

use App\Models\InventoryAdjustment;
use App\Models\User;

final class CountAdjustmentStockSourceResolver implements StockSourceResolver
{
    public function __construct(private CountPostingSourceProof $proof) {}

    public function siteIds(string $documentId): array
    {
        return [InventoryAdjustment::query()->findOrFail($documentId)->site_id];
    }

    public function authorize(User $actor, string $type, string $documentId, array $lines): void
    {
        $this->proof->authorize($actor, $type, InventoryAdjustment::query()->whereKey($documentId)->lockForUpdate()->firstOrFail(), $lines, false);
    }
}
