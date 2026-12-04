<?php

declare(strict_types=1);

namespace App\Livewire\CashHandovers;

use App\Livewire\Cash\CashCommandForm;
use App\Livewire\Concerns\RequiresFieldApp;
use App\Modules\Identity\Access;
use App\Modules\Payments\CashClose\Actions\CreateCashHandover;
use App\Modules\Payments\CashClose\Actions\SaveCashHandover;
use App\Modules\Payments\CashClose\Actions\SendCashHandover;
use App\Modules\Payments\CashClose\Data\CashCloseInput;
use App\Modules\Payments\CashClose\Queries\CashCloseQuery;
use App\Modules\Payments\CashClose\Queries\CashWorkflowParties;
use App\Support\Errors\DomainError;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;

class Form extends CashCommandForm
{
    use RequiresFieldApp;

    #[Locked]
    public string $sourceId;

    #[Locked]
    public string $decision;

    #[Locked]
    public int $expectedVersion;

    public function mount(string $source, string $decision): void
    {
        abort_unless(in_array($decision, ['create', 'save', 'send'], true), 404);
        $this->sourceId = $source;
        $this->decision = $decision;
        $entry = $this->readContext();
        $this->siteId = $entry['site_id'];
        $this->expectedVersion = $entry['version'];
        $this->form = ['lines' => []];
        if ($decision !== 'create') {
            if ($entry['status'] === 'DRAFT') {
                $this->form['lines'] = $entry['draft_lines'];
            }
            foreach ($entry['lines'] as $line) {
                if ($line['line_depth'] === 0) {
                    $this->form['lines'][] = ['destination_type' => $line['destination_type'], 'recipient_id' => $line['recipient_id'], 'amount' => $line['amount_sent']];
                }
            }
        }
    }

    public function addLine(): void
    {
        abort_if($this->pending, 409);
        $this->assertReadAccess();
        abort_if(count($this->form['lines']) >= 100, 422);
        $this->form['lines'][] = ['destination_type' => 'NEXT_SHIFT', 'recipient_id' => '', 'amount' => ''];
        $this->confirmedInput = $this->preview = [];
    }

    public function removeLine(int $index): void
    {
        abort_if($this->pending, 409);
        $this->assertReadAccess();
        unset($this->form['lines'][$index]);
        $this->form['lines'] = array_values($this->form['lines']);
        $this->confirmedInput = $this->preview = [];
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
        $query = app(CashCloseQuery::class);

        return $this->decision === 'create' ? $query->count(auth()->user(), $this->sourceId) : $query->handover(auth()->user(), $this->sourceId);
    }

    protected function input(): array
    {
        return CashCloseInput::handover([$this->decision === 'create' ? 'cash_count_id' : 'handover_id' => $this->sourceId,
            'expected_version' => $this->expectedVersion, ...($this->decision === 'create' ? [] : ['lines' => $this->form['lines']])], $this->decision);
    }

    protected function previewInput(array $input): array
    {
        $entry = $this->readContext();
        if (! ($entry['version'] === $this->expectedVersion)) {
            throw new DomainError('CASH_WORKFLOW_STALE', 'Phân bổ bàn giao đã đổi. Đọc lại và đối chiếu trước.');
        }

        return ['decision' => $this->decision, 'code' => $entry['code'], 'counted_amount' => $entry['counted_amount'], 'lines' => $input['lines'] ?? []];
    }

    protected function execute(string $key, array $input): array
    {
        $action = match ($this->decision) {
            'create' => CreateCashHandover::class, 'save' => SaveCashHandover::class, default => SendCashHandover::class,
        };

        return app($action)->handle(auth()->user(), $key, $input);
    }

    public function render(): View
    {
        $this->assertReadAccess();

        return view('livewire.cash-handovers.form', ['entry' => $this->readContext(),
            'people' => app(Access::class)->allows(auth()->user(), 'cash.handover', $this->siteId)
                ? app(CashWorkflowParties::class)->choices(auth()->user(), $this->siteId, 'cash.handover') : []])->layout('layouts::app');
    }
}
