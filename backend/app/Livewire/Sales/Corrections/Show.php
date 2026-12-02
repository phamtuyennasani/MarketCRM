<?php

namespace App\Livewire\Sales\Corrections;

class Show extends DocumentShow
{
    protected string $kind = 'correction';

    public function mount(string $correction): void
    {
        $this->loadDocument($correction);
    }
}
