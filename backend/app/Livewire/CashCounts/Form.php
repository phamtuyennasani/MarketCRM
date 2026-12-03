<?php

declare(strict_types=1);

namespace App\Livewire\CashCounts;

use App\Livewire\Cash\CashCommandForm;
use App\Modules\Payments\CashClose\Actions\ApproveCashCount;
use App\Modules\Payments\CashClose\Actions\ReturnCashCount;
use App\Modules\Payments\CashClose\Actions\SaveCashCount;
use App\Modules\Payments\CashClose\Actions\SubmitCashCount;
use App\Modules\Payments\CashClose\Data\CashCloseInput;
use App\Modules\Payments\CashClose\Queries\CashCloseQuery;
use App\Modules\Shifts\Actions\CloseShift;
use App\Support\Errors\DomainError;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;

class Form extends CashCommandForm
{
    #[Locked]
    public string $countId;

    #[Locked]
    public string $decision;

    #[Locked]
    public int $expectedVersion;

    /** @var array<string,mixed> */
    #[Locked]
    public array $source = [];

    public function mount(string $count, string $decision = 'save'): void
    {
        abort_unless(in_array($decision, ['save', 'submit', 'approve', 'return', 'close'], true), 404);
        $this->countId = $count;
        $this->decision = $decision;
        $this->source = $this->readContext();
        $this->siteId = $this->source['site_id'];
        $this->expectedVersion = $this->source['version'];
        $this->form = ['counted_amount' => $this->source['counted_amount'] ?? '',
            'reason' => $decision === 'return' ? '' : ($this->source['reason'] ?? ''), 'denominations' => $this->source['denominations'] ?? []];
    }

    public function addDenomination(): void
    {
        abort_if($this->pending, 409);
        $this->assertReadAccess();
        abort_if(count($this->form['denominations']) >= 30, 422);
        $this->form['denominations'][] = ['denomination' => '', 'pieces' => ''];
        $this->confirmedInput = $this->preview = [];
    }

    public function removeDenomination(int $index): void
    {
        abort_if($this->pending, 409);
        $this->assertReadAccess();
        unset($this->form['denominations'][$index]);
        $this->form['denominations'] = array_values($this->form['denominations']);
        $this->confirmedInput = $this->preview = [];
    }

    public function refreshSource(): void
    {
        $this->assertSite();
        abort_if($this->pending, 409, 'Tra yêu cầu đang chờ trước khi đọc phiên bản mới.');
        $this->source = $this->readContext();
        $this->expectedVersion = $this->source['version'];
        $this->confirmedInput = $this->preview = [];
    }

    protected function operation(): string
    {
        return $this->decision === 'close' ? 'shifts.close' : 'cash.counts.'.$this->decision;
    }

    protected function readContext(): array
    {
        return app(CashCloseQuery::class)->count(auth()->user(), $this->countId);
    }

    protected function input(): array
    {
        if ($this->decision === 'close') {
            return ['version' => $this->source['shift_version'], 'stock_count_id' => $this->source['stock_count_id'],
                'stock_count_version' => $this->source['stock_count_version'], 'cash_count_id' => $this->countId,
                'cash_count_version' => $this->expectedVersion];
        }

        return CashCloseInput::count(['cash_count_id' => $this->countId, 'expected_version' => $this->expectedVersion,
            ...($this->decision === 'save' ? ['counted_amount' => $this->form['counted_amount'], 'denominations' => $this->form['denominations'],
                'reason' => $this->form['reason'] === '' ? null : $this->form['reason']] : []),
            ...($this->decision === 'return' ? ['reason' => $this->form['reason']] : [])], $this->decision);
    }

    protected function previewInput(array $input): array
    {
        $entry = $this->readContext();
        if (! ($entry['version'] === $this->expectedVersion)) {
            throw new DomainError('CASH_WORKFLOW_STALE', 'Số kiểm đếm đã đổi. Đọc lại và đối chiếu trước khi tiếp tục.');
        }

        return ['decision' => $this->decision, 'code' => $entry['code'], 'expected_amount' => $entry['expected_amount'],
            'counted_amount' => $input['counted_amount'] ?? $entry['counted_amount'], 'reason' => $input['reason'] ?? $entry['reason']];
    }

    protected function execute(string $key, array $input): array
    {
        if ($this->decision === 'close') {
            return app(CloseShift::class)->handle(auth()->user(), $this->source['shift_id'], $key, $input);
        }
        $action = match ($this->decision) {
            'save' => SaveCashCount::class, 'submit' => SubmitCashCount::class,
            'approve' => ApproveCashCount::class, default => ReturnCashCount::class,
        };

        return app($action)->handle(auth()->user(), $key, $input);
    }

    public function render(): View
    {
        $this->assertReadAccess();

        return view('livewire.cash-counts.form', ['entry' => $this->readContext()])->layout('layouts::app');
    }
}
