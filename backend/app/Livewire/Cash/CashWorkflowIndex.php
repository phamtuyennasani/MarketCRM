<?php

declare(strict_types=1);

namespace App\Livewire\Cash;

use App\Livewire\FiltersSites;
use App\Models\Site;
use App\Modules\Identity\Access;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Component;

abstract class CashWorkflowIndex extends Component
{
    use FiltersSites;

    public string $status = '';

    abstract protected function kind(): string;

    abstract protected function heading(): string;

    /** @param array<string,mixed> $filters
     * @param  list<string>  $siteIds
     * @return array<string,mixed>
     */
    abstract protected function query(array $filters, array $siteIds): array;

    public function updated(string $property): void
    {
        if ($property === 'status') {
            $this->resetPage();
        }
    }

    public function render(): View
    {
        $sites = $this->availableSites();
        $page = $this->query(['status' => $this->status === '' ? null : $this->status,
            'page' => $this->getPage(), 'per_page' => 20], $this->filteredSiteIds($sites));

        return view('livewire.cash.index', ['heading' => $this->heading(), 'kind' => $this->kind(),
            'sites' => $sites, 'siteLabels' => $sites->mapWithKeys(fn (Site $site): array => [$site->id => $site->code.' · '.$site->name])->all(),
            'rows' => new LengthAwarePaginator($page['data'], $page['meta']['total'], 20, $this->getPage(), ['path' => request()->url()])])->layout('layouts::app');
    }

    /** @return Collection<int, Site> */
    private function availableSites(): Collection
    {
        $scope = app(Access::class)->siteAccess(auth()->user(), activeOnly: false);
        $related = match ($this->kind()) {
            'handovers' => 'cash.handover',
            'movements' => 'cash.remit',
            default => null,
        };

        return $scope->sites->filter(fn (Site $site): bool => $scope->allows('cash.view', $site->id)
            || ($related !== null && $scope->allows($related, $site->id)))->values();
    }
}
