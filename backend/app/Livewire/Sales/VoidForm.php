<?php

namespace App\Livewire\Sales;

use App\Livewire\Sales\Corrections\SourceForm;

class VoidForm extends SourceForm
{
    protected string $kind = 'VOID';

    protected function input(): array
    {
        return ['site_id' => $this->siteId, 'expected_shift_id' => $this->expectedShiftId,
            'reason' => $this->form['reason'], 'confirmed_not_delivered' => $this->form['confirmed_not_delivered']];
    }
}
