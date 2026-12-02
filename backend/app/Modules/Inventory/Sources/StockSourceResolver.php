<?php

namespace App\Modules\Inventory\Sources;

use App\Models\User;

interface StockSourceResolver
{
    /** @return list<string> Preliminary scope; authorize must recheck it under source locks. */
    public function siteIds(string $documentId): array;

    /** @param list<array{site_id: string, location_id: string, lot_id: string, condition: string, qty_delta: string, shift_id: ?string, business_period_id: ?string}> $lines */
    public function authorize(User $actor, string $type, string $documentId, array $lines): void;
}
