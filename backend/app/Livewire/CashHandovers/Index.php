<?php

declare(strict_types=1);

namespace App\Livewire\CashHandovers;

use App\Livewire\Cash\CashWorkflowIndex;
use App\Modules\Payments\CashClose\Queries\CashCloseQuery;

class Index extends CashWorkflowIndex
{
    protected function kind(): string
    {
        return 'handovers';
    }

    protected function heading(): string
    {
        return 'Bàn giao quỹ';
    }

    protected function query(array $filters, array $siteIds): array
    {
        return app(CashCloseQuery::class)->handovers(auth()->user(), $filters, $siteIds);
    }
}
