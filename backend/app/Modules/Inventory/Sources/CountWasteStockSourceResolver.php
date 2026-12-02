<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Sources;

use App\Models\User;
use App\Models\WasteDocument;

final class CountWasteStockSourceResolver implements StockSourceResolver
{
    public function __construct(private CountPostingSourceProof $proof) {}

    public function siteIds(string $documentId): array
    {
        return [WasteDocument::query()->findOrFail($documentId)->site_id];
    }

    public function authorize(User $actor, string $type, string $documentId, array $lines): void
    {
        $this->proof->authorize($actor, $type, WasteDocument::query()->whereKey($documentId)->lockForUpdate()->firstOrFail(), $lines, true);
    }
}
