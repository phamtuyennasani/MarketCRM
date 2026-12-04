<?php

namespace App\Livewire\Catalog;

use App\Modules\Catalog\CatalogAccess;
use App\Modules\Catalog\CatalogKind;
use App\Modules\Catalog\CatalogQuery;
use App\Modules\Catalog\CatalogResource;
use App\Support\Http\FormSiteSelection;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

abstract class CatalogIndex extends CatalogComponent
{
    use ReadsCatalogSites;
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
        if (in_array($property, ['siteFilter', 'search', 'active', 'category', 'type'], true)) {
            $this->resetPage();
        }
    }

    public function render(CatalogQuery $query, CatalogAccess $access): View
    {
        $kind = $this->kind();
        $context = $this->catalogReadContext($access);
        $siteId = $context['site_id'];
        $filters = $query->filters(['search' => $this->search, 'active' => $this->active,
            'category' => $this->category ?: null, 'type' => $this->type ?: null], $siteId);
        $rows = $query->builder($this->actor(), $kind, $filters)->paginate(25);
        $rows->setCollection($rows->getCollection()->map(fn ($record) => CatalogResource::entry($kind, $record, $siteId)));

        $canCreate = $access->canManage($this->actor(), $kind) || ($kind === CatalogKind::Customers
            && FormSiteSelection::sites($this->actor(), ['customers.create'])->isNotEmpty());

        return view('livewire.catalog.index', ['kind' => $kind, 'rows' => $rows, 'sites' => $context['sites'],
            'canCreate' => $canCreate,
            'canManage' => $context['can_manage']])
            ->layout('layouts::app', ['title' => $kind->label()]);
    }
}
