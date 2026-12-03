<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Models\Site;
use App\Modules\Identity\Access;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

trait FiltersSites
{
    use WithPagination;

    #[Url(as: 'site_id')]
    public string $siteId = '';

    public function mountFiltersSites(): void
    {
        $this->siteId = strtolower(request()->validate(['site_id' => ['nullable', 'uuid']])['site_id'] ?? '');
    }

    public function updatedSiteId(): void
    {
        $this->resetPage();
    }

    /** @param list<string> $requirements
     * @return Collection<int, Site>
     */
    protected function sitesWith(array $requirements): Collection
    {
        return app(Access::class)->siteAccess(auth()->user(), activeOnly: false)->sitesWith($requirements);
    }

    /** @param Collection<int, Site> $sites
     * @return list<string>
     */
    protected function filteredSiteIds(Collection $sites): array
    {
        $siteId = strtolower($this->siteId);
        abort_if($sites->isEmpty() || ($siteId !== '' && ! $sites->contains('id', $siteId)), 403);

        return $siteId === '' ? array_values($sites->modelKeys()) : [$siteId];
    }
}
