@if(config('crm.schema_profile') === 'full')
    @php($financialLinks = app(\App\Livewire\Reports\Payments\ReportOptions::class)->customerLinks(auth()->user()))
    @if($financialLinks !== [])
        <livewire:reports.payments.customer-summary :customer="$financialCustomerId" :key="'financial-customer-'.$financialCustomerId" />
    @endif
@endif
