<?php

namespace App\Livewire\Returns;

use App\Livewire\Sales\Concerns\UploadsSaleReturnImages;
use App\Livewire\Sales\Corrections\SourceForm;
use Illuminate\Support\Str;

class Form extends SourceForm
{
    use UploadsSaleReturnImages;

    protected string $kind = 'RETURN';

    protected function initializeForm(array $entry): void
    {
        $this->imageKey = (string) Str::uuid();
        $this->addLine();
    }

    public function addLine(): void
    {
        $this->guardEditing();
        $this->form['lines'][] = ['ui_key' => (string) Str::uuid(), 'sale_item_id' => '', 'qty' => '', 'disposition' => 'SELLABLE', 'waste_reason_id' => '', 'notes' => ''];
        $this->clearPreview();
    }

    public function removeLine(int $index): void
    {
        $this->guardEditing();
        unset($this->form['lines'][$index]);
        $this->form['lines'] = array_values($this->form['lines']);
        $this->clearPreview();
    }

    protected function input(): array
    {
        $lines = [];
        foreach ($this->form['lines'] as $line) {
            $row = array_intersect_key($line, array_flip(['sale_item_id', 'qty', 'disposition', 'waste_reason_id', 'notes']));
            if ($row['disposition'] !== 'DESTROY' || $row['waste_reason_id'] === '') {
                $row['waste_reason_id'] = null;
            }
            $lines[] = $row;
        }

        return ['site_id' => $this->siteId, 'expected_shift_id' => $this->expectedShiftId, 'reason' => $this->form['reason'], 'notes' => $this->form['notes'],
            'attachment_ids' => $this->form['attachment_ids'], 'lines' => $lines];
    }
}
