<?php

namespace Tests\Feature\Core\Inventory;

use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Sources\StockSourceResolver;
use App\Support\Errors\DomainError;

// This source exists only in the test process; no production producer or endpoint registers it.
final class FixtureStockSourceResolver implements StockSourceResolver
{
    public function __construct(private string $id, private array $sites, private array $expected) {}

    public function siteIds(string $documentId): array
    {
        if ($documentId !== $this->id) {
            throw new DomainError('FIXTURE_SOURCE_NOT_FOUND', 'Không có chứng từ thử này.');
        }

        return $this->sites;
    }

    public function authorize(User $actor, string $type, string $documentId, array $lines): void
    {
        $this->siteIds($documentId);
        foreach ($this->sites as $siteId) {
            app(Access::class)->authorize($actor, 'inventory.adjust', $siteId);
        }
        if ($type !== 'ADJUSTMENT' || $lines !== $this->expected) {
            throw new DomainError('FIXTURE_SOURCE_MISMATCH', 'Phát sinh không khớp chứng từ thử.');
        }
    }
}
