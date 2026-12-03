<?php

declare(strict_types=1);

namespace App\Livewire\CashCounts;

use App\Livewire\Cash\CashWorkflowIndex;
use App\Modules\Payments\CashClose\Queries\CashCloseQuery;

class Index extends CashWorkflowIndex
{
    protected function kind(): string
    {
        return 'counts';
    }

    protected function heading(): string
    {
        return 'Kiểm đếm quỹ';
    }

    protected function query(array $filters, array $siteIds): array
    {
        return app(CashCloseQuery::class)->counts(auth()->user(), $filters, $siteIds);
    }
}
