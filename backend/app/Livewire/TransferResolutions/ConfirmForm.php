<?php

namespace App\Livewire\TransferResolutions;

use App\Livewire\Concerns\RequiresFieldApp;

class ConfirmForm extends ReturnForm
{
    use RequiresFieldApp;

    protected string $kind = 'CONFIRM';
}
