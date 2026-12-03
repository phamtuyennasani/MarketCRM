<?php

declare(strict_types=1);

namespace App\Livewire\Reports\Payments;

use App\Modules\Reporting\Financial\Queries\FinancialReportQuery;
use App\Support\Errors\DomainError;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;

class CustomerSummary extends Component
{
    #[Locked]
    public string $customerId;

    #[Locked]
    public string $asOf = '';

    public function mount(string $customer): void
    {
        abort_unless(config('crm.schema_profile') === 'full' && Str::isUuid($customer), 404);
        $this->customerId = $customer;
    }

    public function render(): View
    {
        $links = app(ReportOptions::class)->customerLinks(auth()->user());
        $report = null;
        $error = null;
        foreach ($links as $link) {
            if ($link['slug'] !== 'receivables') {
                continue;
            }
            try {
                $report = app(FinancialReportQuery::class)->read(auth()->user(), 'pay_receivables', [
                    'customer_id' => $this->customerId, 'site_ids' => $link['site_ids'], 'per_page' => 100,
                    ...($this->asOf === '' ? [] : ['as_of' => $this->asOf]),
                ]);
                $this->asOf = $report['as_of'];
            } catch (DomainError $exception) {
                $error = $exception->getMessage();
            }
        }

        return view('livewire.reports.payments.customer-summary', compact('links', 'report', 'error'));
    }
}
