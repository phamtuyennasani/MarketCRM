<?php

declare(strict_types=1);

namespace App\Livewire\CashFundMovements;

use App\Livewire\Cash\CashWorkflowIndex;
use App\Modules\Payments\CashClose\Queries\CashFundMovementQuery;

class Index extends CashWorkflowIndex
{
    protected function kind(): string
    {
        return 'movements';
    }

    protected function heading(): string
    {
        return 'Nộp tiền quản lý';
    }

    protected function query(array $filters, array $siteIds): array
    {
        return app(CashFundMovementQuery::class)->index(auth()->user(), $filters, $siteIds);
    }
}
