<?php

namespace App\Livewire\TransferResolutions;

use App\Livewire\Concerns\RequiresFieldApp;

class ReceiveForm extends ReturnForm
{
    use RequiresFieldApp;

    protected string $kind = 'RECEIVE';
}
