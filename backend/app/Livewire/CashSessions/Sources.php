<?php

namespace App\Livewire\CashSessions;

use App\Livewire\Payments\FinancialCommandForm;
use App\Models\User;
use App\Modules\Cash\Actions\ConfirmCashSource;
use App\Modules\Cash\Data\CashData;
use App\Modules\Cash\Queries\CashQuery;
use App\Modules\Identity\Access;
use App\Support\Http\FormSiteSelection;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

class Sources extends FinancialCommandForm
{
    use WithPagination;

    #[Url(as: 'site_id')]
    public string $siteFilter = '';

    public function mount(): void
    {
        $this->siteFilter = strtolower(request()->validate(['site_id' => ['nullable', 'uuid']])['site_id'] ?? '');
        $this->siteId = $this->siteFilter !== '' ? $this->siteFilter
            : FormSiteSelection::resolve(FormSiteSelection::sites(auth()->user(), ['cash.view', $this->operation()]), '');
        $this->form = ['code' => '', 'confirmed_amount' => '', 'giver_id' => '', 'evidence_note' => ''];
    }

    public function updatingSiteFilter(): void
    {
        abort_if($this->pending || $this->confirmedInput !== [], 409, 'Hoàn tất biên nhận đã kiểm tra trước khi đổi bộ lọc.');
    }

    public function updatedSiteFilter(): void
    {
        $this->siteId = $this->siteFilter !== '' ? $this->siteFilter
            : FormSiteSelection::resolve(FormSiteSelection::sites(auth()->user(), ['cash.view', $this->operation()]), '');
        $this->form = ['code' => '', 'confirmed_amount' => '', 'giver_id' => '', 'evidence_note' => ''];
        $this->result = [];
        $this->failure = '';
        $this->resetPage();
    }

    protected function operation(): string
    {
        return ConfirmCashSource::OPERATION;
    }

    protected function assertSite(): void
    {
        parent::assertSite();
        abort_unless($this->siteFilter === '' || $this->siteFilter === $this->siteId, 409, 'Sạp của biên nhận không khớp bộ lọc đang chọn.');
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
        $actor = auth()->user();
        $scope = app(Access::class)->siteAccess($actor, activeOnly: false);
        $sites = $scope->sitesWith(['cash.view']);
        abort_if($sites->isEmpty() || ($this->siteFilter !== '' && ! $sites->contains('id', $this->siteFilter)), 403);
        $siteIds = $this->siteFilter === '' ? array_values($sites->modelKeys()) : [$this->siteFilter];
        $page = app(CashQuery::class)->sources($actor, ['page' => $this->getPage(), 'per_page' => 20], $siteIds);
        $operatingSite = $sites->find($this->siteId);
        $canConfirm = $operatingSite !== null && $operatingSite->is_active
            && ($this->siteFilter === '' || $this->siteFilter === $this->siteId)
            && $scope->allows($this->operation(), $this->siteId);

        return view('livewire.cash-sessions.sources', ['rows' => new LengthAwarePaginator($page['data'], $page['meta']['total'], 20, $this->getPage(), ['path' => request()->url()]),
            'sites' => $sites, 'siteCodes' => $sites->pluck('code', 'id'), 'operatingSite' => $operatingSite, 'canConfirm' => $canConfirm,
            'creationSites' => FormSiteSelection::sites($actor, ['cash.view', $this->operation()]),
            'givers' => $canConfirm ? User::query()->where('is_active', true)->whereHas('sites', fn ($q) => $q->whereKey($this->siteId))->orderBy('name')->get(['id', 'name']) : collect(),
        ])->layout('layouts::app');
    }
}
