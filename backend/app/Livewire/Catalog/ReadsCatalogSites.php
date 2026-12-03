<?php

namespace App\Livewire\Catalog;

use App\Models\Site;
use App\Modules\Catalog\CatalogAccess;
use App\Modules\Identity\Access;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Url;

trait ReadsCatalogSites
{
    #[Url(as: 'site_id')]
    public string $siteFilter = '';

    /** @return array{site_id: ?string, sites: Collection<int, Site>, can_manage: bool} */
    protected function catalogReadContext(CatalogAccess $access): array
    {
        Validator::make(['site_id' => $this->siteFilter], ['site_id' => ['nullable', 'uuid']])->validate();
        $this->siteFilter = strtolower($this->siteFilter);
        $grants = app(Access::class)->siteAccess($this->actor(), false);
        $canManage = $access->canManage($this->actor(), $this->kind());
        $sites = $canManage ? $grants->sites : $grants->sitesWith([$this->kind()->viewPermission()]);
        abort_if(! $canManage && $sites->isEmpty(), 403);
        // Catalog records are shared. A current authorized site is a read
        // permission witness, independent of the operating session.
        $siteId = $this->siteFilter !== '' ? $this->siteFilter : ($canManage ? null : $sites->first()->id);
        $access->authorizeView($this->actor(), $this->kind(), $siteId);

        return ['site_id' => $siteId, 'sites' => $sites, 'can_manage' => $canManage];
    }
}
