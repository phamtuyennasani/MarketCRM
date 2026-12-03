<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Sources;

use App\Models\TransferCompensationPosting;
use App\Models\User;
use App\Modules\Transfers\Services\TransferCompensationProof;

final class TransferCompensationStockSourceResolver implements StockSourceResolver
{
    public function __construct(private TransferCompensationProof $proof) {}

    public function siteIds(string $documentId): array
    {
        $case = TransferCompensationPosting::query()->findOrFail($documentId)->compensation;

        return [$case->source_site_id, $case->destination_site_id];
    }

    public function authorize(User $actor, string $type, string $documentId, array $lines): void
    {
        $this->proof->authorize($actor, $type, $documentId, $lines);
    }
}
