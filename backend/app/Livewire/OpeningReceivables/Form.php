<?php

namespace App\Livewire\OpeningReceivables;

use App\Livewire\Payments\FinancialCommandForm;
use App\Modules\Identity\Access;
use App\Modules\Receivables\Actions\PostOpeningReceivable;
use App\Modules\Receivables\Queries\CustomerAccountQuery;
use App\Modules\Receivables\ReceivableData;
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
        $this->siteId = request()->validate(['site_id' => ['nullable', 'uuid']])['site_id'] ?? session('crm.site_id') ?? '';
        $this->customerId = $customer;
        $this->assertReadAccess();
        $this->refreshContext();
        $this->form = ['code' => '', 'opening_amount' => '', 'source_note' => ''];
    }

    public function refreshContext(): void
    {
        $this->assertReadAccess();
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
        $entry = app(CustomerAccountQuery::class)->customer(auth()->user(), $this->customerId, $this->siteId);

        return view('livewire.opening-receivables.form', ['entry' => $entry,
            'canPost' => $entry['initialization_status'] === 'NOT_INITIALIZED'
                && in_array($entry['batch']['state'] ?? '', ['LEGACY_FROZEN', 'ACTIVE'], true)
                && app(Access::class)->allows(auth()->user(), 'receivables.initialize', $this->siteId)])->layout('layouts::app');
    }
}
