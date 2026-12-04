<?php

namespace App\Livewire\OpeningReceivables;

use App\Livewire\Payments\FinancialCommandForm;
use App\Models\Site;
use App\Modules\Identity\Access;
use App\Modules\Receivables\Actions\PostOpeningReceivable;
use App\Modules\Receivables\Queries\CustomerAccountQuery;
use App\Modules\Receivables\ReceivableData;
use App\Support\Http\FormSiteSelection;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;

class Form extends FinancialCommandForm
{
    #[Locked]
    public string $customerId;

    /** @var array<string,mixed> */
    #[Locked]
    public array $context = [];

    public function mount(string $customer): void
    {
        $sites = app(Access::class)->siteAccess(auth()->user(), activeOnly: false)->sitesWith(['payments.view']);
        abort_if($sites->isEmpty(), 403);
        $this->siteId = FormSiteSelection::resolve($sites);
        $this->customerId = $customer;
        $this->assertReadAccess();
        if ($this->siteId !== '') {
            $this->refreshContext();
        }
        $this->form = ['code' => '', 'opening_amount' => '', 'source_note' => ''];
    }

    public function refreshContext(): void
    {
        $this->assertReadAccess();
        $this->assertSite();
        abort_if($this->pending, 409, 'Tra kết quả đang chờ trước khi đọc mốc mới.');
        $this->context = app(CustomerAccountQuery::class)->customer(auth()->user(), $this->customerId, $this->siteId);
        $this->confirmedInput = [];
    }

    protected function operation(): string
    {
        return PostOpeningReceivable::OPERATION;
    }

    protected function input(): array
    {
        app(Access::class)->authorize(auth()->user(), 'receivables.initialize', $this->siteId);

        return ReceivableData::opening([...$this->form, 'customer_id' => $this->customerId, 'site_id' => $this->siteId,
            'version' => $this->context['version'], 'cutover_batch_id' => $this->context['batch']['id'] ?? '',
            'batch_version' => $this->context['batch']['version'] ?? 0, 'cutoff_at' => $this->context['batch']['cutoff_at'] ?? '',
            'legacy_basis_fingerprint' => $this->context['batch']['legacy_basis_fingerprint'] ?? '']);
    }

    protected function execute(string $key, array $input): array
    {
        return app(PostOpeningReceivable::class)->handle(auth()->user(), $key, $input);
    }

    public function render(): View
    {
        $this->assertReadAccess();
        $entry = $this->siteId === '' ? null : app(CustomerAccountQuery::class)->customer(auth()->user(), $this->customerId, $this->siteId);
        $site = $this->siteId === '' ? null : Site::query()->findOrFail($this->siteId);

        return view('livewire.opening-receivables.form', ['entry' => $entry,
            'site' => $site,
            'creationSites' => app(Access::class)->siteAccess(auth()->user(), activeOnly: false)->sitesWith(['payments.view']),
            'canPost' => $site?->is_active && $entry['initialization_status'] === 'NOT_INITIALIZED'
                && in_array($entry['batch']['state'] ?? '', ['LEGACY_FROZEN', 'ACTIVE'], true)
                && app(Access::class)->allows(auth()->user(), 'receivables.initialize', $this->siteId)])->layout('layouts::app');
    }
}
