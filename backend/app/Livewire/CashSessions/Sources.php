<?php

namespace App\Livewire\CashSessions;

use App\Livewire\Payments\FinancialCommandForm;
use App\Models\User;
use App\Modules\Cash\Actions\ConfirmCashSource;
use App\Modules\Cash\Data\CashData;
use App\Modules\Cash\Queries\CashQuery;
use App\Modules\Identity\Access;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\WithPagination;

class Sources extends FinancialCommandForm
{
    use WithPagination;

    public function mount(): void
    {
        $this->siteId = request()->validate(['site_id' => ['nullable', 'uuid']])['site_id'] ?? session('crm.site_id') ?? '';
        $this->assertReadAccess();
        $this->form = ['code' => '', 'confirmed_amount' => '', 'giver_id' => '', 'evidence_note' => ''];
    }

    protected function operation(): string
    {
        return ConfirmCashSource::OPERATION;
    }

    protected function input(): array
    {
        app(Access::class)->authorize(auth()->user(), $this->operation(), $this->siteId);

        return CashData::source([...$this->form, 'site_id' => $this->siteId, 'receiver_id' => auth()->id()]);
    }

    protected function execute(string $key, array $input): array
    {
        return app(ConfirmCashSource::class)->handle(auth()->user(), $key, $input);
    }

    public function render(): View
    {
        $this->assertReadAccess();
        $page = app(CashQuery::class)->sources(auth()->user(), ['site_id' => $this->siteId, 'page' => $this->getPage(), 'per_page' => 20]);

        return view('livewire.cash-sessions.sources', ['rows' => new LengthAwarePaginator($page['data'], $page['meta']['total'], 20, $this->getPage(), ['path' => request()->url()]),
            'givers' => User::query()->where('is_active', true)->whereHas('sites', fn ($q) => $q->whereKey($this->siteId))->orderBy('name')->get(['id', 'name']),
            'canConfirm' => app(Access::class)->allows(auth()->user(), $this->operation(), $this->siteId)])->layout('layouts::app');
    }
}
