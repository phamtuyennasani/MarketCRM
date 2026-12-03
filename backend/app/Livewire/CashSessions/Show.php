<?php

namespace App\Livewire\CashSessions;

use App\Livewire\Payments\FinancialCommandForm;
use App\Modules\Cash\Actions\FundCashSession;
use App\Modules\Cash\Data\CashData;
use App\Modules\Cash\Queries\CashQuery;
use App\Modules\Identity\Access;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Locked;
use Livewire\WithPagination;

class Show extends FinancialCommandForm
{
    use WithPagination;

    #[Locked]
    public string $sessionId;

    /** @var array<string,mixed> */
    #[Locked]
    public array $context = [];

    public function mount(string $session): void
    {
        $this->sessionId = $session;
        $this->context = app(CashQuery::class)->session(auth()->user(), $session);
        $this->siteId = $this->context['site_id'];
        $this->form = ['cash_source_id' => ''];
    }

    protected function operation(): string
    {
        return FundCashSession::OPERATION;
    }

    public function refreshContext(): void
    {
        $this->assertReadAccess();
        abort_if($this->pending, 409, 'Tra yêu cầu đang chờ trước khi đọc quỹ mới.');
        $this->context = app(CashQuery::class)->session(auth()->user(), $this->sessionId);
        $this->confirmedInput = [];
    }

    protected function input(): array
    {
        app(Access::class)->authorize(auth()->user(), $this->operation(), $this->siteId);

        return CashData::funding([...$this->form, 'site_id' => $this->siteId, 'shift_id' => $this->context['shift_id'],
            'cash_session_id' => $this->sessionId, 'version' => $this->context['version']]);
    }

    protected function execute(string $key, array $input): array
    {
        return app(FundCashSession::class)->handle(auth()->user(), $key, $input);
    }

    public function render(): View
    {
        $this->assertReadAccess();
        $query = app(CashQuery::class);
        $sources = $query->sources(auth()->user(), ['site_id' => $this->siteId, 'unused_only' => true, 'page' => $this->getPage(), 'per_page' => 20]);

        return view('livewire.cash-sessions.show', ['entry' => $query->session(auth()->user(), $this->sessionId),
            'sources' => new LengthAwarePaginator($sources['data'], $sources['meta']['total'], 20, $this->getPage(), ['path' => request()->url()]),
            'canFund' => app(Access::class)->allows(auth()->user(), $this->operation(), $this->siteId)])->layout('layouts::app');
    }
}
