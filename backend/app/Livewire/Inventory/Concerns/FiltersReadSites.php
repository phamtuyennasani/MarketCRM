<?php

namespace App\Livewire\Inventory\Concerns;

use App\Models\Site;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Url;

trait FiltersReadSites
{
    #[Url(as: 'site_id')]
    public string $siteFilter = '';

    public function updatedSiteFilter(): void
    {
        $this->resetPage();
    }

    /**
     * @param  Collection<int, Site>  $sites
     * @return Collection<int, Site>
     */
    protected function filteredReadSites(Collection $sites): Collection
    {
        Validator::make(['site_id' => $this->siteFilter], ['site_id' => ['nullable', 'uuid']])->validate();
        $this->siteFilter = strtolower($this->siteFilter);
        if ($this->siteFilter === '') {
            return $sites;
        }
        $selected = $sites->where('id', $this->siteFilter);
        abort_if($selected->isEmpty(), 403);

        return $selected;
    }
}
