<?php

namespace App\Livewire\Sales;

use App\Livewire\Sales\Corrections\SourceForm;
use App\Support\Decimal\Quantity;

class PriceCorrectionForm extends SourceForm
{
    protected string $kind = 'PRICE';

    protected function initializeForm(array $entry): void
    {
        foreach ($entry['groups'] as $group) {
            foreach ($group['items'] as $item) {
                if (Quantity::of($item['remaining_qty'])->isPositive()) {
                    $this->form['groups'][] = ['sale_group_id' => $group['id'], 'selected' => true, 'new_unit_price' => $item['current_unit_price']];
                    break;
                }
            }
        }
    }

    protected function input(): array
    {
        return ['site_id' => $this->siteId, 'expected_shift_id' => $this->expectedShiftId, 'reason' => $this->form['reason'],
            'groups' => array_values(array_map(fn (array $group) => array_intersect_key($group, array_flip(['sale_group_id', 'new_unit_price'])),
                array_filter($this->form['groups'], fn (array $group) => $group['selected'] === true)))];
    }
}
