<?php

namespace App\Livewire\RefundPayouts;

use App\Livewire\Concerns\RequiresFieldApp;
use App\Modules\Identity\Access;
use App\Modules\Payments\Refunds\Actions\CreatePayoutIntent;
use App\Modules\Payments\Refunds\Actions\PreviewRefundPayoutIntent;
use App\Modules\Payments\Refunds\Data\PayoutIntentData;
use App\Modules\Payments\Refunds\Data\RefundCommandResult;
use App\Modules\Payments\Refunds\Queries\RefundQuery;
use App\Support\Errors\DomainError;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;

class IntentForm extends RefundCommandForm
{
    use RequiresFieldApp;

    #[Locked]
    public string $obligationId;

    #[Locked]
    public int $expectedVersion;

    public function mount(string $obligation): void
    {
        $entry = app(RefundQuery::class)->obligation(auth()->user(), $obligation);
        $this->obligationId = $entry['id'];
        $this->siteId = $entry['site_id'];
        $this->expectedVersion = $entry['version'];
        $this->expectedShiftId = $this->openShiftId();
        $this->form = ['amount' => '', 'delivery_reference' => ''];
    }

    public function refreshSource(): void
    {
        $this->assertReadAccess();
        $this->assertSite();
        abort_if($this->pending, 409, 'Tra yêu cầu đang chờ trước khi đọc lại phần còn được chi.');
        $entry = app(RefundQuery::class)->obligation(auth()->user(), $this->obligationId);
        $this->expectedVersion = $entry['version'];
        $this->expectedShiftId = $this->openShiftId();
        $this->confirmedInput = $this->preview = [];
        $this->requestKey = '';
    }

    public function post(): void
    {
        parent::post();
        $this->clearKnownIntent();
    }

    public function lookupResult(): void
    {
        parent::lookupResult();
        $this->clearKnownIntent();
    }

    private function clearKnownIntent(): void
    {
        if (! $this->pending && ($this->result['document_type'] ?? null) === 'REFUND_PAYOUT_INTENT') {
            $this->form = ['amount' => '', 'delivery_reference' => ''];
        }
    }

    protected function operation(): string
    {
        return RefundCommandResult::CREATE_INTENT;
    }

    protected function input(): array
    {
        app(Access::class)->authorize(auth()->user(), 'refund.pay', $this->siteId);
        if ($this->expectedShiftId === null) {
            throw new DomainError('SHIFT_NOT_OPEN', 'Chưa có ca tiền đang mở. Giữ nội dung để đọc lại ca.');
        }

        return PayoutIntentData::from(['schema' => 1, 'obligation_id' => $this->obligationId,
            'expected_version' => $this->expectedVersion, 'expected_shift_id' => $this->expectedShiftId,
            'amount' => $this->form['amount'] ?? '', 'method' => 'CASH', 'delivery_reference' => $this->form['delivery_reference'] ?? ''])->payload();
    }

    protected function previewInput(array $input): array
    {
        return app(PreviewRefundPayoutIntent::class)->handle(auth()->user(), $input);
    }

    protected function execute(string $key, array $input): array
    {
        return app(CreatePayoutIntent::class)->handle(auth()->user(), $key, $input);
    }

    public function render(): View
    {
        $this->assertReadAccess();

        return view('livewire.refund-payouts.intent-form', ['entry' => app(RefundQuery::class)->obligation(auth()->user(), $this->obligationId),
            'parties' => $this->previewParties()])->layout('layouts::app');
    }
}
