<?php

declare(strict_types=1);

namespace App\Livewire\CashFundMovements;

use App\Livewire\Cash\ActorLabels;
use App\Livewire\Cash\CashCommandForm;
use App\Modules\Payments\CashClose\Actions\CancelCashFundMovement;
use App\Modules\Payments\CashClose\Actions\ConfirmCashFundMovement;
use App\Modules\Payments\CashClose\Actions\PreviewCashFundMovementConfirmation;
use App\Modules\Payments\CashClose\Data\CancelCashFundMovementData;
use App\Modules\Payments\CashClose\Data\ConfirmCashFundMovementData;
use App\Modules\Payments\CashClose\Queries\CashFundMovementQuery;
use App\Support\Crm\OfficeChannel;
use App\Support\Errors\DomainError;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;

class DecisionForm extends CashCommandForm
{
    #[Locked]
    public string $movementId;

    #[Locked]
    public string $decision;

    #[Locked]
    public int $expectedVersion;

    #[Locked]
    public string $expectedShiftId;

    public function mount(string $movement, string $decision): void
    {
        $this->movementId = $movement;
        $this->decision = $decision;
        $this->assertOfficeDecision();
        $entry = $this->readContext();
        $this->siteId = $entry['site_id'];
        $this->expectedVersion = $entry['version'];
        $this->expectedShiftId = $entry['shift_id'];
        $this->form = ['actual_amount' => '', 'remainder_not_delivered' => false, 'confirmed_not_delivered' => false, 'reason' => ''];
    }

    public function hydrate(): void
    {
        $this->assertOfficeDecision();
    }

    private function assertOfficeDecision(): void
    {
        // The receiving manager may verify or cancel an office remittance;
        // creating the physical outgoing remittance belongs to the field app.
        if (! in_array($this->decision ?? '', ['confirm', 'cancel'], true)) {
            OfficeChannel::fieldOnly();
        }
    }

    protected function operation(): string
    {
        return 'cash.fund-movements.'.$this->decision;
    }

    protected function readContext(): array
    {
        $this->assertOfficeDecision();

        return app(CashFundMovementQuery::class)->show(auth()->user(), $this->movementId);
    }

    protected function input(): array
    {
        $base = ['schema' => 1, 'movement_id' => $this->movementId, 'expected_version' => $this->expectedVersion, 'reason' => $this->form['reason']];

        return $this->decision === 'cancel'
            ? CancelCashFundMovementData::from([...$base, 'confirmed_not_delivered' => $this->form['confirmed_not_delivered']])->payload()
            : ConfirmCashFundMovementData::from([...$base, 'expected_shift_id' => $this->expectedShiftId,
                'actual_amount' => $this->form['actual_amount'], 'remainder_not_delivered' => $this->form['remainder_not_delivered']])->payload();
    }

    protected function previewInput(array $input): array
    {
        if ($this->decision === 'confirm') {
            return app(PreviewCashFundMovementConfirmation::class)->handle(auth()->user(), $input);
        }
        $entry = $this->readContext();
        if (! ($entry['version'] === $this->expectedVersion && $entry['status'] === 'PENDING_CONFIRMATION')) {
            throw new DomainError('CASH_WORKFLOW_STALE', 'Lần nộp tiền đã đổi trạng thái.');
        }
        abort_unless($entry['permissions']['cancel'], 403);

        return ['movement_id' => $entry['id'], 'code' => $entry['code'], 'amount' => $entry['amount'], 'reason' => $input['reason'],
            'confirmed_not_delivered' => true];
    }

    protected function execute(string $key, array $input): array
    {
        $this->assertOfficeDecision();

        return $this->decision === 'confirm' ? app(ConfirmCashFundMovement::class)->handle(auth()->user(), $key, $input)
            : app(CancelCashFundMovement::class)->handle(auth()->user(), $key, $input);
    }

    public function render(): View
    {
        $this->assertReadAccess();

        $entry = $this->readContext();

        return view('livewire.cash-fund-movements.decision-form', ['entry' => $entry,
            'actors' => app(ActorLabels::class)->resolve([$entry['giver_id'], $entry['recipient_id']])])->layout('layouts::app');
    }
}
