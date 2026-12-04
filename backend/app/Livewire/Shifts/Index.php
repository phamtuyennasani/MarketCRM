<?php

namespace App\Livewire\Shifts;

use App\Modules\Identity\Access;
use App\Modules\Shifts\ShiftPolicy;
use App\Modules\Shifts\ShiftQuery;
use App\Modules\Shifts\ShiftResource;
use App\Support\Crm\OfficeChannel;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    #[Url(as: 'site_id', except: '')]
    public string $filterSiteId = '';

    public string $status = '';

    public function mount(): void
    {
        app(ShiftPolicy::class)->authorizeList(auth()->user());
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['filterSiteId', 'status'], true)) {
            $this->resetPage();
        }
    }

    public function openForm(): void
    {
        OfficeChannel::fieldOnly();
    }

    public function save(): void
    {
        OfficeChannel::fieldOnly();
    }

    public function review(): void
    {
        OfficeChannel::fieldOnly();
    }

    public function post(): void
    {
        OfficeChannel::fieldOnly();
    }

    public function lookupResult(): void
    {
        OfficeChannel::fieldOnly();
    }

    public function cancelReview(): void
    {
        OfficeChannel::fieldOnly();
    }

    public function cancelForm(): void
    {
        OfficeChannel::fieldOnly();
    }

    public function render(): View
    {
        app(ShiftPolicy::class)->authorizeList(auth()->user());
        $actor = auth()->user();
        $access = app(Access::class);
        $query = app(ShiftQuery::class);
        $filterSites = $access->siteAccess($actor, activeOnly: false)->sitesWith(['shifts.view']);
        abort_if($this->filterSiteId !== '' && ! $filterSites->contains('id', $this->filterSiteId), 403);
        $rows = $query->builder($actor, $query->filters(['site_id' => $this->filterSiteId ?: null, 'status' => $this->status ?: null]))->paginate(20);

        return view('livewire.shifts.index', ['records' => $rows, 'entries' => $rows->getCollection()->map(fn ($shift) => ShiftResource::make($shift, $actor))->keyBy('id'), 'filterSites' => $filterSites])->layout('layouts::app');
    }
}
