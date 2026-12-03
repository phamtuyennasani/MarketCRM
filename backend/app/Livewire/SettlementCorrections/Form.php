<?php

namespace App\Livewire\SettlementCorrections;

use App\Models\Customer;
use App\Modules\Identity\Access;
use App\Modules\Payments\Corrections\Actions\CreateSettlementCorrection;
use App\Modules\Payments\Corrections\Actions\PreviewSettlementCorrection;
use App\Modules\Payments\Corrections\Data\CorrectionRequestData;
use App\Modules\Payments\Corrections\Queries\SettlementCorrectionQuery;
use App\Support\Errors\DomainError;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;

class Form extends CommandForm
{
    #[Locked]
    public string $receiptId;

    #[Locked]
    public int $expectedSourceVersion;

    public string $customerSearch = '';

    public function mount(string $receipt): void
    {
        $this->receiptId = $receipt;
        $entry = app(SettlementCorrectionQuery::class)->receipt(auth()->user(), $receipt);
        $this->siteId = $entry['site_id'];
        $this->expectedSourceVersion = $entry['source_version'];
        $this->expectedShiftId = $this->openShiftId();
        $selected = null;
        if ($entry['receipt_kind'] === 'DEBT_COLLECTION') {
            foreach ($entry['attributions'] as $part) {
                if ($part['selectable']) {
                    $selected = $part['id'];
                    break;
                }
            }
        }
        $this->form = ['kind' => 'AMOUNT', 'selected_segment_id' => $selected ?? '', 'reason' => '',
            'evidence_refs' => [], 'amount_tendered' => $entry['effective']['amount_tendered'],
            'actual_historical_change' => $entry['effective']['change'], 'recipient_reference' => '',
            'correct_customer_id' => '', 'correction_amount' => ''];
    }

    public function refreshSource(): void
    {
        $this->assertReadAccess();
        $this->assertSite();
        abort_if($this->pending, 409, 'Tra kết quả đang chờ trước khi đọc phiên bản mới.');
        $entry = app(SettlementCorrectionQuery::class)->receipt(auth()->user(), $this->receiptId);
        $this->expectedSourceVersion = $entry['source_version'];
        $this->expectedShiftId = $this->openShiftId();
        $this->confirmedInput = $this->preview = [];
        $this->requestKey = '';
    }

    protected function operation(): string
    {
        return CreateSettlementCorrection::OPERATION;
    }

    protected function input(): array
    {
        app(Access::class)->authorize(auth()->user(), 'payments.correct', $this->siteId);
        if ($this->expectedShiftId === null) {
            throw new DomainError('SHIFT_NOT_OPEN', 'Chưa có ca tiền đang mở. Nội dung sửa vẫn được giữ.');
        }
        $kind = $this->form['kind'] ?? '';
        $input = ['schema' => 1, 'kind' => $kind, 'receipt_id' => $this->receiptId,
            'expected_source_version' => $this->expectedSourceVersion, 'expected_shift_id' => $this->expectedShiftId,
            'selected_segment_id' => ($this->form['selected_segment_id'] ?? '') === '' ? null : $this->form['selected_segment_id'],
            'reason' => $this->form['reason'] ?? '', 'evidence_refs' => $this->form['evidence_refs'] ?? []];
        $input += $kind === 'CUSTOMER'
            ? ['correct_customer_id' => $this->form['correct_customer_id'] ?? '', 'correction_amount' => $this->form['correction_amount'] ?? '']
            : ['amount_tendered' => $this->form['amount_tendered'] ?? '', 'actual_historical_change' => $this->form['actual_historical_change'] ?? '',
                'recipient_reference' => ($this->form['recipient_reference'] ?? '') === '' ? null : $this->form['recipient_reference']];

        return CorrectionRequestData::from($input)->payload();
    }

    protected function previewInput(array $input): array
    {
        return app(PreviewSettlementCorrection::class)->handle(auth()->user(), $input);
    }

    protected function execute(string $key, array $input): array
    {
        return app(CreateSettlementCorrection::class)->handle(auth()->user(), $key, $input);
    }

    public function render(): View
    {
        $this->assertReadAccess();
        $entry = app(SettlementCorrectionQuery::class)->receipt(auth()->user(), $this->receiptId);
        $customers = collect();
        if ($entry['permissions']['customers_view']) {
            $term = '%'.str_replace(['=', '%', '_'], ['==', '=%', '=_'], mb_substr($this->customerSearch, 0, 100)).'%';
            $customers = Customer::query()->where('type', 'WHOLESALE')->where(function ($query) use ($term): void {
                $query->whereRaw("name LIKE ? ESCAPE '='", [$term])->orWhereRaw("code LIKE ? ESCAPE '='", [$term]);
                if (is_string($this->form['correct_customer_id'] ?? null) && $this->form['correct_customer_id'] !== '') {
                    $query->orWhere('id', $this->form['correct_customer_id']);
                }
            })->orderBy('code')->limit(50)->get(['id', 'code', 'name', 'is_active']);
            if (is_string($this->form['correct_customer_id'] ?? null) && $this->form['correct_customer_id'] !== ''
                && ! $customers->contains('id', $this->form['correct_customer_id'])) {
                $selected = Customer::query()->whereKey($this->form['correct_customer_id'])->where('type', 'WHOLESALE')->first(['id', 'code', 'name', 'is_active']);
                if ($selected !== null) {
                    $customers = $customers->take(49)->prepend($selected);
                }
            }
        }

        return view('livewire.settlement-corrections.form', ['entry' => $entry, 'customers' => $customers,
            'parties' => $this->previewParties()])->layout('layouts::app');
    }
}
