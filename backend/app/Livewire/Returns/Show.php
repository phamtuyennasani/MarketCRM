<?php

namespace App\Livewire\Returns;

use App\Livewire\Sales\Corrections\DocumentShow;

class Show extends DocumentShow
{
    public function mount(string $return): void
    {
        $this->loadDocument($return);
    }
}
