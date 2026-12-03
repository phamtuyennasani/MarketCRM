<?php

namespace App\Livewire\ReturnFinancialResolutions;

use App\Livewire\RefundPayouts\RefundCommandForm;
use App\Models\OpeningReceivable;
use App\Models\PaymentReceipt;
use App\Modules\Identity\Access;
use App\Modules\Payments\Refunds\Actions\ApproveReturnResolution;
use App\Modules\Payments\Refunds\Actions\PreviewReturnResolution;
use App\Modules\Payments\Refunds\Data\RefundCommandResult;
use App\Modules\Payments\Refunds\Data\ReturnApprovalData;
use App\Modules\Payments\Refunds\Queries\RefundQuery;
use App\Support\Errors\DomainError;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;

class ReviewForm extends RefundCommandForm
{
    #[Locked]
    public string $resolutionId;

    #[Locked]
    public int $expectedVersion;

    #[Locked]
    public ?int $expectedSourceVersion = null;

    #[Locked]
    public ?int $expectedAccountVersion = null;

    #[Locked]
    public ?string $openingId = null;

    public string $receiptSearch = '';

    public function mount(string $resolution): void
    {
        $this->resolutionId = $resolution;
        $this->observe();
        $this->form = ['confirmed_remaining_paid_amount' => '', 'confirmed_remaining_unpaid_amount' => '',
            'confirmed_paid_amount' => '', 'confirmed_unpaid_amount' => '', 'refund_amount' => '', 'debt_cancel_amount' => '',
            'reason' => '', 'evidence_note' => '', 'evidence_receipt_ids' => [], 'use_opening' => false,
            'legacy_sale_unpaid_cap' => '', 'legacy_evidence_note' => '', 'recipient_reference' => ''];
    }

    public function refreshSource(): void
    {
        $this->assertReadAccess();
        $this->assertSite();
        abort_if($this->pending, 409, 'Tra yêu cầu đang chờ trước khi đọc lại căn cứ.');
        $this->observe();
        $this->confirmedInput = $this->preview = [];
        $this->requestKey = '';
    }

    private function observe(): void
    {
        $entry = app(RefundQuery::class)->resolution(auth()->user(), $this->resolutionId);
        $this->siteId = $entry['site_id'];
        $this->expectedVersion = $entry['version'];
        $this->expectedSourceVersion = $entry['approval_context']['effective_source_version'];
        $this->expectedAccountVersion = $entry['current_account']['version'] ?? null;
        $this->expectedShiftId = $this->openShiftId();
        $this->openingId = $this->openingOption($entry)['id'] ?? null;
    }

    protected function operation(): string
    {
        return RefundCommandResult::APPROVE;
    }

    protected function input(): array
    {
        app(Access::class)->authorize(auth()->user(), 'refund.approve', $this->siteId);
        if ($this->expectedShiftId === null) {
            throw new DomainError('SHIFT_NOT_OPEN', 'Chưa có ca tiền đang mở. Giữ căn cứ để đọc lại ca.');
        }
        $useOpening = $this->form['use_opening'] ?? false;
        if (! is_bool($useOpening)) {
            throw new DomainError('REFUND_INPUT_INVALID', 'Lựa chọn căn cứ nợ đầu không hợp lệ.', 422);
        }
        $fields = array_intersect_key($this->form, array_flip(['confirmed_remaining_paid_amount', 'confirmed_remaining_unpaid_amount',
            'confirmed_paid_amount', 'confirmed_unpaid_amount', 'refund_amount', 'debt_cancel_amount', 'reason', 'evidence_note', 'evidence_receipt_ids']));

        return ReturnApprovalData::from([...$fields, 'schema' => 1, 'resolution_id' => $this->resolutionId,
            'expected_version' => $this->expectedVersion, 'expected_shift_id' => $this->expectedShiftId,
            'expected_effective_source_version' => $this->expectedSourceVersion, 'expected_account_version' => $this->expectedAccountVersion,
            'opening_receivable_id' => $useOpening ? $this->openingId : null,
            'legacy_sale_unpaid_cap' => $useOpening ? ($this->form['legacy_sale_unpaid_cap'] ?? '') : null,
            'legacy_evidence_note' => $useOpening ? ($this->form['legacy_evidence_note'] ?? '') : null,
            'recipient_reference' => ($this->form['recipient_reference'] ?? '') === '' ? null : $this->form['recipient_reference']])->payload();
    }

    protected function previewInput(array $input): array
    {
        return app(PreviewReturnResolution::class)->handle(auth()->user(), $input);
    }

    protected function execute(string $key, array $input): array
    {
        return app(ApproveReturnResolution::class)->handle(auth()->user(), $key, $input);
    }

    public function render(): View
    {
        $this->assertReadAccess();
        $entry = app(RefundQuery::class)->resolution(auth()->user(), $this->resolutionId);

        return view('livewire.return-financial-resolutions.review-form', ['entry' => $entry,
            'opening' => $this->openingOption($entry), 'receipts' => $this->receiptOptions($entry),
            'parties' => $this->previewParties()])->layout('layouts::app');
    }

    /** @param array<string,mixed> $entry
     * @return array<string,mixed>|null
     */
    private function openingOption(array $entry): ?array
    {
        if (! $entry['permissions']['customers_view'] || ! app(Access::class)->allows(auth()->user(), 'customers.view', $entry['site_id'])
            || ($entry['current_account']['id'] ?? null) === null) {
            return null;
        }

        return OpeningReceivable::query()->where('account_id', $entry['current_account']['id'])->where('site_id', $entry['site_id'])
            ->where('customer_id', $entry['customer_id'])->where('status', 'POSTED')->first(['id', 'code', 'opening_amount'])?->only(['id', 'code', 'opening_amount']);
    }

    /** @param array<string,mixed> $entry
     * @return list<array<string,mixed>>
     */
    private function receiptOptions(array $entry): array
    {
        if (! $entry['permissions']['customers_view'] || ! app(Access::class)->allows(auth()->user(), 'customers.view', $entry['site_id'])) {
            return [];
        }
        $search = mb_substr(trim($this->receiptSearch), 0, 64);

        $options = PaymentReceipt::query()->where('site_id', $entry['site_id'])->where('customer_id', $entry['customer_id'])
            ->when($entry['customer_id'] === null, fn ($q) => $q->where('sale_id', $entry['sale_id'] ?? null))
            ->where('status', 'POSTED')->when($search !== '', fn ($q) => $q->where('code', 'like', '%'.addcslashes($search, '%_\\').'%'))
            ->orderByDesc('posted_at')->orderByDesc('id')->limit(50)->get(['id', 'code', 'kind'])->map->only(['id', 'code', 'kind'])->all();

        return array_values($options);
    }
}
