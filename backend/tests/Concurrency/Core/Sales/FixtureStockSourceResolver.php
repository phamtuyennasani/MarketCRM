<?php

namespace Tests\Concurrency\Core\Sales;

use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Sources\StockSourceResolver;
use App\Support\Errors\DomainError;

/** Test-only source to exercise Inventory's real locks before the Transfers module exists. */
final class FixtureStockSourceResolver implements StockSourceResolver
{
    public function __construct(private string $sourceId, private string $actorId, private array $sites, private array $expected) {}

    public function siteIds(string $documentId): array
    {
        if ($documentId !== $this->sourceId) {
            throw new DomainError('FIXTURE_SOURCE_NOT_FOUND', 'Không có nguồn kiểm thử này.');
        }

        return $this->sites;
    }

    public function authorize(User $actor, string $type, string $documentId, array $lines): void
    {
        $this->siteIds($documentId);
        foreach ($this->sites as $site) {
            app(Access::class)->authorize($actor, 'inventory.adjust', $site);
        }
        if ($actor->id !== $this->actorId || $type !== 'ADJUSTMENT' || $lines !== $this->expected) {
            throw new DomainError('FIXTURE_SOURCE_MISMATCH', 'Phát sinh không khớp nguồn kiểm thử.');
        }
    }
}
