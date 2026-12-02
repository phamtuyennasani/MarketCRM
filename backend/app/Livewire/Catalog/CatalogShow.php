<?php

namespace App\Livewire\Catalog;

use App\Modules\Catalog\CatalogAccess;
use App\Modules\Catalog\CatalogResource;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;

abstract class CatalogShow extends CatalogComponent
{
    #[Locked]
    public string $id;

    public function mount(string $id): void
    {
        $this->id = $id;
    }

    public function render(CatalogAccess $access): View
    {
        $kind = $this->kind();
        if ($this->waitingForSite()) {
            return view('livewire.catalog.select-site', ['kind' => $kind])->layout('layouts::app', ['title' => $kind->label()]);
        }
        $siteId = $this->siteId();
        $access->authorizeView($this->actor(), $kind, $siteId);
        $record = $kind->model()::query()->findOrFail($this->id);

        return view('livewire.catalog.show', ['kind' => $kind, 'entry' => CatalogResource::entry($kind, $record, $siteId),
            'canManage' => $access->canManage($this->actor(), $kind)])
            ->layout('layouts::app', ['title' => $record->name]);
    }
}
