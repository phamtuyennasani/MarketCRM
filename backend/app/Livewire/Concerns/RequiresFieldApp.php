<?php

namespace App\Livewire\Concerns;

use App\Support\Crm\OfficeChannel;

trait RequiresFieldApp
{
    public function bootRequiresFieldApp(): void
    {
        // Livewire runs boot hooks on the initial request and every subsequent update.
        OfficeChannel::fieldOnly();
    }
}
