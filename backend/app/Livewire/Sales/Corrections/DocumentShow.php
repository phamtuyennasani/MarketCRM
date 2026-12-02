<?php

namespace App\Livewire\Sales\Corrections;

use App\Modules\Sales\Queries\SaleDocumentQuery;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

abstract class DocumentShow extends Component
{
    protected string $kind = 'return';

    #[Locked]
    public string $documentId;

    protected function loadDocument(string $id): void
    {
        $this->documentId = $id;
        app(SaleDocumentQuery::class)->show(auth()->user(), $this->kind, $id);
    }

    public function render(): View
    {
        return view('livewire.sales.corrections.show', ['kind' => $this->kind,
            'entry' => app(SaleDocumentQuery::class)->show(auth()->user(), $this->kind, $this->documentId)])->layout('layouts::app');
    }
}
