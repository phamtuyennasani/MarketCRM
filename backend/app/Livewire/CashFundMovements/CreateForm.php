<?php

declare(strict_types=1);

namespace App\Livewire\CashFundMovements;

use App\Livewire\Cash\CashCommandForm;
use App\Livewire\Concerns\RequiresFieldApp;
use App\Modules\Cash\Queries\CashQuery;
use App\Modules\Identity\Access;
use App\Modules\Payments\CashClose\Actions\CreateCashFundMovement;
use App\Modules\Payments\CashClose\Actions\PreviewCashFundMovement;
use App\Modules\Payments\CashClose\Data\CreateCashFundMovementData;
use App\Modules\Payments\CashClose\Queries\CashWorkflowParties;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;

class CreateForm extends CashCommandForm
{
    use RequiresFieldApp;

    #[Locked]
    public string $sessionId;

    /** @var array<string,mixed> */
    #[Locked]
    public array $source = [];

    public function mount(string $session): void
    {
        $this->sessionId = $session;
        $this->source = $this->readContext();
        $this->siteId = $this->source['site_id'];
        $this->form = ['recipient_id' => '', 'amount' => '', 'reason' => ''];
    }

    public function refreshSource(): void
    {
        $this->assertSite();
        abort_if($this->pending, 409);
        $this->source = $this->readContext();
        $this->confirmedInput = $this->preview = [];
    }

    protected function operation(): string
    {
        return 'cash.fund-movements.create';
    }

    protected function readContext(): array
    {
        return app(CashQuery::class)->session(auth()->user(), $this->sessionId);
    }

    protected function input(): array
    {
        return CreateCashFundMovementData::from(['schema' => 1, 'site_id' => $this->siteId, 'cash_session_id' => $this->sessionId,
            'expected_shift_id' => $this->source['shift_id'], 'expected_cash_version' => $this->source['version'],
            ...array_intersect_key($this->form, array_flip(['recipient_id', 'amount', 'reason']))])->payload();
    }

    protected function previewInput(array $input): array
    {
        return app(PreviewCashFundMovement::class)->handle(auth()->user(), $input);
    }

    protected function execute(string $key, array $input): array
    {
        return app(CreateCashFundMovement::class)->handle(auth()->user(), $key, $input);
    }

    public function render(): View
    {
        $this->assertReadAccess();

        return view('livewire.cash-fund-movements.create-form', ['entry' => $this->readContext(),
            'people' => app(Access::class)->allows(auth()->user(), 'cash.remit', $this->siteId)
                ? app(CashWorkflowParties::class)->choices(auth()->user(), $this->siteId, 'cash.remit') : []])->layout('layouts::app');
    }
}
