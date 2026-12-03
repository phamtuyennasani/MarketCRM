<?php

namespace App\Livewire\Catalog;

use App\Modules\Catalog\CatalogAccess;
use App\Modules\Catalog\CatalogResource;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;

abstract class CatalogShow extends CatalogComponent
{
    use ReadsCatalogSites;

    #[Locked]
    public string $id;

    public function mount(string $id): void
    {
        $this->id = $id;
    }

    public function render(CatalogAccess $access): View
    {
        $kind = $this->kind();
        $context = $this->catalogReadContext($access);
        $siteId = $context['site_id'];
        $record = $kind->model()::query()->findOrFail($this->id);

        return view('livewire.catalog.show', ['kind' => $kind, 'entry' => CatalogResource::entry($kind, $record, $siteId),
            'sites' => $context['sites'], 'readSiteId' => $siteId, 'canManage' => $context['can_manage']])
            ->layout('layouts::app', ['title' => $record->name]);
    }
}
