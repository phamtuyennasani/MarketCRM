<?php

namespace App\Livewire\Inventory\Documents;

use App\Modules\Inventory\Queries\StockDocumentQuery;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

abstract class Show extends Component
{
    protected string $kind = 'waste';

    #[Locked]
    public string $documentId;

    public function mount(string $document): void
    {
        $this->documentId = $document;
        app(StockDocumentQuery::class)->show(auth()->user(), $this->kind, $document);
    }

    public function render(): View
    {
        return view('livewire.inventory.documents.show', ['kind' => $this->kind,
            'entry' => app(StockDocumentQuery::class)->show(auth()->user(), $this->kind, $this->documentId)])->layout('layouts::app');
    }
}
