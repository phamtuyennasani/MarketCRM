<?php

declare(strict_types=1);

namespace App\Livewire\CashHandovers;

use App\Livewire\Cash\ActorLabels;
use App\Livewire\Cash\CashCommandForm;
use App\Modules\Identity\Access;
use App\Modules\Payments\CashClose\Actions\AcknowledgeCashDispute;
use App\Modules\Payments\CashClose\Actions\ReceiveCashHandover;
use App\Modules\Payments\CashClose\Actions\ReleaseRetainedCash;
use App\Modules\Payments\CashClose\Actions\ResolveCashHandover;
use App\Modules\Payments\CashClose\Data\CashCloseInput;
use App\Modules\Payments\CashClose\Queries\CashCloseQuery;
use App\Modules\Payments\CashClose\Queries\CashWorkflowParties;
use App\Support\Crm\OfficeChannel;
use App\Support\Errors\DomainError;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;

class LineForm extends CashCommandForm
{
    #[Locked]
    public string $lineId;

    #[Locked]
    public string $decision;

    #[Locked]
    public int $expectedVersion;

    public function mount(string $line, string $decision): void
    {
        $this->lineId = $line;
        $this->decision = $decision;
        $this->assertOfficeDecision();
        $entry = $this->readContext();
        $this->siteId = $entry['site_id'];
        $this->expectedVersion = $entry['version'];
        $this->form = ['amount' => '', 'actual_amount' => '', 'destination_type' => 'NEXT_SHIFT', 'recipient_id' => '',
            'responsible_user_id' => '', 'reason' => '', 'evidence_note' => '', 'same_keeper_recount' => false];
    }

    public function hydrate(): void
    {
        $this->assertOfficeDecision();
    }

    private function assertOfficeDecision(): void
    {
        if (($this->decision ?? '') !== 'resolve') {
            OfficeChannel::fieldOnly();
        }
    }

    public function refreshSource(): void
    {
        $this->assertSite();
        abort_if($this->pending, 409);
        $this->expectedVersion = $this->readContext()['version'];
        $this->confirmedInput = $this->preview = [];
    }

    protected function operation(): string
    {
        return 'cash.handovers.'.$this->decision;
    }

    protected function readContext(): array
    {
        $this->assertOfficeDecision();

        return app(CashCloseQuery::class)->line(auth()->user(), $this->lineId);
    }

    protected function input(): array
    {
        $fields = match ($this->decision) {
            'release' => ['destination_type', 'recipient_id', 'amount'],
            'receive' => ['actual_amount', 'evidence_note', 'same_keeper_recount'],
            'dispute' => ['amount', 'reason', 'evidence_note'],
            default => ['amount', 'reason', 'evidence_note', 'responsible_user_id'],
        };

        return CashCloseInput::line(['handover_line_id' => $this->lineId, 'expected_version' => $this->expectedVersion,
            ...array_intersect_key($this->form, array_flip($fields))], $this->decision);
    }

    protected function previewInput(array $input): array
    {
        $entry = $this->readContext();
        if (! ($entry['version'] === $this->expectedVersion)) {
            throw new DomainError('CASH_WORKFLOW_STALE', 'Dòng bàn giao đã đổi. Đọc lại và đối chiếu số thực nhận.');
        }
        abort_unless($entry['permissions'][$this->decision], 403);

        return ['decision' => $this->decision, 'handover_code' => $entry['handover_code'],
            'amount' => $input['actual_amount'] ?? $input['amount'], 'giver_id' => $entry['giver_id'],
            'recipient_id' => $input['recipient_id'] ?? $entry['recipient_id'], 'reason' => $input['reason'] ?? $input['evidence_note'] ?? null];
    }

    protected function execute(string $key, array $input): array
    {
        $this->assertOfficeDecision();
        $action = match ($this->decision) {
            'release' => ReleaseRetainedCash::class, 'receive' => ReceiveCashHandover::class,
            'dispute' => AcknowledgeCashDispute::class, default => ResolveCashHandover::class,
        };

        return app($action)->handle(auth()->user(), $key, $input);
    }

    public function render(): View
    {
        $this->assertReadAccess();

        $entry = $this->readContext();
        $operatorPermission = $this->decision === 'resolve' ? 'cash.handover.resolve' : 'cash.handover';

        return view('livewire.cash-handovers.line-form', ['entry' => $entry,
            'actors' => app(ActorLabels::class)->resolve([$entry['giver_id'], $entry['recipient_id'], $entry['custody_holder_id']]),
            'people' => in_array($this->decision, ['release', 'resolve'], true) && app(Access::class)->allows(auth()->user(), $operatorPermission, $this->siteId)
                ? ($this->decision === 'resolve'
                    ? app(CashWorkflowParties::class)->responsible(auth()->user(), $this->siteId)
                    : app(CashWorkflowParties::class)->choices(auth()->user(), $this->siteId, 'cash.handover')) : []])->layout('layouts::app');
    }
}
