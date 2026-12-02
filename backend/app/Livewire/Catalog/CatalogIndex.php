<?php

namespace App\Livewire\Catalog;

use App\Modules\Catalog\CatalogAccess;
use App\Modules\Catalog\CatalogQuery;
use App\Modules\Catalog\CatalogResource;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

abstract class CatalogIndex extends CatalogComponent
{
    use WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $active = 'all';

    #[Url]
    public string $category = '';

    #[Url]
    public string $type = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'active', 'category', 'type'], true)) {
            $this->resetPage();
        }
    }

    public function render(CatalogQuery $query, CatalogAccess $access): View
    {
        $kind = $this->kind();
        if ($this->waitingForSite()) {
            return view('livewire.catalog.select-site', ['kind' => $kind])->layout('layouts::app', ['title' => $kind->label()]);
        }
        $siteId = $this->siteId();
        $filters = $query->filters(['search' => $this->search, 'active' => $this->active,
            'category' => $this->category ?: null, 'type' => $this->type ?: null], $siteId);
        $rows = $query->builder($this->actor(), $kind, $filters)->paginate(25);
        $rows->setCollection($rows->getCollection()->map(fn ($record) => CatalogResource::entry($kind, $record, $siteId)));

        return view('livewire.catalog.index', ['kind' => $kind, 'rows' => $rows,
            'canCreate' => $access->canCreate($this->actor(), $kind, $siteId),
            'canManage' => $access->canManage($this->actor(), $kind)])
            ->layout('layouts::app', ['title' => $kind->label()]);
    }
}
