<?php

declare(strict_types=1);

namespace App\Livewire\CashCounts;

use App\Livewire\Cash\ActorLabels;
use App\Modules\Identity\Access;
use App\Modules\Payments\CashClose\Queries\CashCloseQuery;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Show extends Component
{
    #[Locked]
    public string $countId;

    public function mount(string $count): void
    {
        $this->countId = $count;
    }

    public function render(): View
    {
        $entry = app(CashCloseQuery::class)->count(auth()->user(), $this->countId);

        return view('livewire.cash-counts.show', ['entry' => $entry,
            'canClose' => $entry['status'] === 'APPROVED' && $entry['stock_count_status'] === 'APPROVED'
                && app(Access::class)->allows(auth()->user(), 'shifts.close', $entry['site_id']),
            'actors' => app(ActorLabels::class)->resolve(array_values(array_intersect_key($entry,
                array_flip(['created_by', 'counted_by', 'submitted_by', 'approved_by', 'returned_by', 'cancelled_by', 'posted_by']))))])->layout('layouts::app');
    }
}
