<?php

namespace App\Livewire\SettlementCorrections;

use App\Models\Customer;
use App\Modules\Identity\Access;
use App\Modules\Payments\Corrections\Queries\SettlementCorrectionQuery;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Show extends Component
{
    #[Locked]
    public string $correctionId;

    public function mount(string $correction): void
    {
        $this->correctionId = $correction;
    }

    public function render(): View
    {
        $entry = app(SettlementCorrectionQuery::class)->show(auth()->user(), $this->correctionId);

        return view('livewire.settlement-corrections.show', ['entry' => $entry,
            'parties' => $this->effectParties($entry)])->layout('layouts::app');
    }

    /** Labels stay private to this render and are bounded to the proven correction's effects.
     * @param  array<string,mixed>  $entry
     * @return array<string,array<string,mixed>>
     */
    private function effectParties(array $entry): array
    {
        if (! $entry['permissions']['customers_view'] || ! app(Access::class)->allows(auth()->user(), 'customers.view', $entry['site_id'])) {
            return [];
        }
        $ids = array_unique(array_filter(array_column($entry['account_effects'], 'customer_id')));

        return Customer::query()->whereIn('id', $ids)->get(['id', 'code', 'name'])->keyBy('id')->map->only(['code', 'name'])->all();
    }
}
