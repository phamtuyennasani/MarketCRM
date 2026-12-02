<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Sources;

use App\Models\SaleReturn;
use App\Models\User;

final class SaleReturnStockSourceResolver implements StockSourceResolver
{
    public function __construct(private SaleReturnSourceProof $proof) {}

    public function siteIds(string $documentId): array
    {
        return [SaleReturn::query()->findOrFail($documentId)->site_id];
    }

    public function authorize(User $actor, string $type, string $documentId, array $lines): void
    {
        [$return, $sourceLines] = $this->proof->lock($actor, $documentId);
        if ($type !== 'SALE_RETURN') {
            throw $this->proof->mismatch();
        }
        $this->proof->assertMovements($return, $this->proof->expected($return, $sourceLines), $lines);
    }
}
