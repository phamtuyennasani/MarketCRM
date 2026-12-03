<?php

declare(strict_types=1);

namespace App\Livewire\Cutovers;

use App\Livewire\RefundPayouts\ActorLabels;
use App\Modules\Payments\Cutover\Queries\CutoverQuery;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Show extends Component
{
    #[Locked]
    public string $batchId;

    public function mount(string $batch): void
    {
        $this->batchId = $batch;
        app(CutoverQuery::class)->show(auth()->user(), $batch);
    }

    public function render(): View
    {
        $entry = app(CutoverQuery::class)->show(auth()->user(), $this->batchId);

        return view('livewire.cutovers.show', ['entry' => $entry,
            'actors' => app(ActorLabels::class)->resolve([$entry['created_by'], $entry['frozen_by'], $entry['activated_by']])])->layout('layouts::app');
    }
}
