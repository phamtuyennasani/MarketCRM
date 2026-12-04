<?php

namespace App\Livewire\TransferResolutions\Compensations;

use App\Livewire\Concerns\RequiresFieldApp;

class ConfirmForm extends Form
{
    use RequiresFieldApp;

    protected string $kind = 'CONFIRM';
}
