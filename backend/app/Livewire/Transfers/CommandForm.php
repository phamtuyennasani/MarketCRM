<?php

namespace App\Livewire\Transfers;

use App\Livewire\Concerns\RequiresFieldApp;
use App\Models\Site;
use App\Models\Transfer;
use App\Modules\Identity\Access;
use App\Modules\Transfers\Actions\CompleteTransferInspection;
use App\Modules\Transfers\Actions\DispatchTransfer;
use App\Modules\Transfers\Actions\PreviewDispatch;
use App\Modules\Transfers\Actions\PreviewTransferReceipt;
use App\Modules\Transfers\Actions\PreviewTransitWaste;
use App\Modules\Transfers\Actions\ReceiveTransfer;
use App\Modules\Transfers\Actions\RecordTransitWaste;
use App\Modules\Transfers\Queries\TransferOperationCatalog;
use App\Modules\Transfers\Queries\TransferQuery;
use App\Support\Commands\RequestResultLookup;
use App\Support\Errors\DomainError;
use App\Support\Errors\RequestInProgress;
use App\Support\Http\FormSiteSelection;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Throwable;

abstract class CommandForm extends Component
{
    use RequiresFieldApp;

    protected string $kind = 'DISPATCH';

    #[Locked]
    public string $transferId;

    #[Locked]
    public string $siteId;

    #[Locked]
    public int $sourceVersion;

    #[Locked]
    public ?string $expectedShiftId = null;

    #[Locked]
    public string $requestKey;

    #[Locked]
    public string $receiptRef;

    /** @var array<string,mixed> */
    public array $form = [];

    /** @var array<string,mixed> */
    #[Locked]
    public array $preview = [];

    /** @var array<string,mixed> */
    #[Locked]
    public array $confirmedInput = [];

    #[Locked]
    public bool $pending = false;

    #[Locked]
    public bool $needsReview = false;

    public string $notice = '';

    public string $failure = '';

    public function mount(string $transfer, ?string $site_id = null): void
    {
        $this->bootRequiresFieldApp();
        $entry = app(TransferQuery::class)->show(auth()->user(), $transfer);
        $this->transferId = $transfer;
        $this->siteId = match ($this->kind) {
            'DISPATCH' => $entry['source_site_id'], 'WASTE' => FormSiteSelection::resolve($this->wasteSites($entry), $site_id), default => $entry['destination_site_id'],
        };
        if ($this->siteId !== '') {
            $this->assertSite();
        } else {
            abort_if($this->kind !== 'WASTE' || $this->wasteSites($entry)->isEmpty(), 403);
        }
        $this->readContext($entry);
        $this->requestKey = (string) Str::uuid();
        $this->receiptRef = (string) Str::uuid();
        $this->form = ['notes' => '', 'reason' => '', 'inspection_completed' => false, 'discrepancy_id' => '', 'qty' => '', 'reason_id' => '',
            'lines' => array_map(fn (array $line): array => ['transfer_line_id' => $line['transfer_line_id'], 'declared_qty' => '',
                'sellable_qty' => '', 'hold_qty' => '', 'observed_location' => '', 'reason' => ''], $entry['lines'])];
    }

    public function updated(string $property): void
    {
        $this->bootRequiresFieldApp();
        $this->guardEditing();
        if (str_starts_with($property, 'form.')) {
            $this->clearPreview();
        }
    }

    protected function guardEditing(): void
    {
        abort_if($this->pending, 409, 'Cần tra kết quả hoặc thử lại cùng yêu cầu trước khi thay đổi nội dung.');
    }

    protected function clearPreview(): void
    {
        $this->preview = [];
        $this->confirmedInput = [];
        $this->needsReview = false;
    }

    public function refreshSource(): void
    {
        $this->bootRequiresFieldApp();
        $this->guardEditing();
        $this->readContext(app(TransferQuery::class)->show(auth()->user(), $this->transferId));
        $this->clearPreview();
        $this->notice = 'Đã đọc lại nguồn và ca tại đầu đang thao tác. Số cân và nội dung đang nhập được giữ; kiểm tra lại trước khi xác nhận.';
    }

    /** @param array<string,mixed> $entry */
    private function readContext(array $entry): void
    {
        $context = $this->siteId === $entry['source_site_id'] ? $entry['source_context'] : $entry['destination_context'];
        $this->sourceVersion = $entry['version'];
        $this->expectedShiftId = $this->siteId !== '' && ($context['shift']['status'] ?? null) === 'OPEN' ? $context['shift']['id'] : null;
    }

    public function viewPreview(): void
    {
        $this->bootRequiresFieldApp();
        $this->guardEditing();
        $this->clearPreview();
        $this->failure = '';
        $this->resetValidation();
        try {
            $this->assertSite();
            $input = $this->input();
            if ($this->kind === 'INSPECTION') {
                $entry = app(TransferQuery::class)->show(auth()->user(), $this->transferId);
                if (trim($input['reason']) === '') {
                    throw ValidationException::withMessages(['reason' => 'Cần mô tả kết quả kiểm xong và căn cứ phần thiếu.']);
                }
                $this->preview = ['lines' => $entry['lines'], 'totals' => $entry['totals']];
                $this->confirmedInput = $input;
            } else {
                $action = match ($this->kind) {
                    'DISPATCH' => PreviewDispatch::class, 'RECEIPT' => PreviewTransferReceipt::class, default => PreviewTransitWaste::class,
                };
                $this->preview = app($action)->handle(auth()->user(), $this->transferId, $input);
                $this->confirmedInput = [...$input, 'preview_token' => $this->preview['preview_token']];
            }
            $this->requestKey = (string) Str::uuid();
        } catch (ValidationException $exception) {
            $this->validationErrors($exception);
        } catch (DomainError $exception) {
            $this->failure = $exception->getMessage();
        }
    }

    public function post(): void
    {
        $this->bootRequiresFieldApp();
        abort_unless($this->confirmedInput !== [] && $this->preview !== [], 422, 'Cần xem lại nội dung trước khi xác nhận.');
        abort_if($this->needsReview, 409, 'Cần đọc lại nguồn và kiểm tra nội dung.');
        $this->pending = true;
        $this->failure = '';
        $this->resetValidation();
        try {
            $action = match ($this->kind) {
                'DISPATCH' => DispatchTransfer::class, 'RECEIPT' => ReceiveTransfer::class,
                'INSPECTION' => CompleteTransferInspection::class, default => RecordTransitWaste::class,
            };
            $this->accept(app($action)->handle(auth()->user(), $this->transferId, $this->requestKey, $this->confirmedInput));
        } catch (ValidationException $exception) {
            $this->resolvePending();
            $this->needsReview = true;
            $this->validationErrors($exception);
        } catch (DomainError $exception) {
            if (! ($exception instanceof RequestInProgress) && $exception->errorCode !== 'REQUEST_KEY_CONFLICT') {
                $this->resolvePending();
                $this->needsReview = true;
            }
            $this->failure = $exception->getMessage();
        } catch (Throwable $exception) {
            report($exception);
            $this->failure = 'Chưa xác định được kết quả. Giữ nguyên nội dung để tra hoặc thử lại cùng yêu cầu.';
        }
    }

    public function retry(): void
    {
        $this->bootRequiresFieldApp();
        abort_if($this->confirmedInput === [], 422, 'Chưa có yêu cầu cần thử lại.');
        $this->pending = true;
        $this->post();
    }

    public function lookupResult(): void
    {
        $this->bootRequiresFieldApp();
        abort_if($this->confirmedInput === [], 422, 'Chưa có yêu cầu đã xác nhận để tra.');
        $this->pending = true;
        $this->failure = '';
        try {
            $result = app(RequestResultLookup::class)->handle(auth()->user(), ['operation' => $this->operation(), 'request_key' => $this->requestKey, 'site_id' => $this->siteId]);
            $this->accept($result);
        } catch (DomainError $exception) {
            $this->failure = $exception->errorCode === 'REQUEST_RESULT_NOT_FOUND' ? 'Chưa tìm thấy kết quả. Giữ nguyên yêu cầu để thử lại cùng nội dung.' : $exception->getMessage();
        } catch (Throwable $exception) {
            report($exception);
            $this->failure = 'Chưa tra được kết quả; nội dung, mã lần cân và mã yêu cầu vẫn được giữ.';
        }
    }

    private function resolvePending(): void
    {
        $this->pending = false;
        $this->dispatch('crm-command-resolved', source: $this->getId());
    }

    private function assertSite(): void
    {
        $transfer = Transfer::query()->findOrFail($this->transferId);
        $matchesDocument = match ($this->kind) {
            'DISPATCH' => $this->siteId === $transfer->source_site_id,
            'WASTE' => $this->siteId === $transfer->source_site_id || $this->siteId === $transfer->destination_site_id,
            default => $this->siteId === $transfer->destination_site_id,
        };
        abort_unless($matchesDocument, 403, 'Sạp thao tác không khớp đầu ghi nhận của phiếu điều chuyển.');
        $access = app(Access::class);
        $access->authorize(auth()->user(), 'transfers.view', $this->siteId);
        $access->authorize(auth()->user(), match ($this->kind) {
            'DISPATCH' => 'transfers.create', 'WASTE' => 'transfers.reconcile', default => 'transfers.receive',
        }, $this->siteId);
        if ($this->kind === 'DISPATCH' || $this->kind === 'WASTE') {
            $access->authorize(auth()->user(), $this->kind === 'DISPATCH' ? 'stock.view' : 'wastage.create', $this->siteId);
        }
    }

    /** @param array<string,mixed> $entry
     * @return Collection<int, Site> */
    private function wasteSites(array $entry): Collection
    {
        return FormSiteSelection::sites(auth()->user(), ['transfers.view', 'transfers.reconcile', 'wastage.create'])
            ->filter(fn (Site $site): bool => in_array($site->id, [$entry['source_site_id'], $entry['destination_site_id']], true));
    }

    /** @return array<string,mixed> */
    private function input(): array
    {
        Validator::make($this->form, ['notes' => ['nullable', 'string'], 'reason' => [$this->kind === 'INSPECTION' ? 'required' : 'nullable', 'string'],
            'inspection_completed' => ['required', 'boolean:strict'], 'lines' => ['array', 'list'], 'lines.*' => ['array:transfer_line_id,declared_qty,sellable_qty,hold_qty,observed_location,reason'],
            'lines.*.declared_qty' => ['nullable', 'string'], 'lines.*.sellable_qty' => ['nullable', 'string'], 'lines.*.hold_qty' => ['nullable', 'string']])->validate();
        $base = ['version' => $this->sourceVersion, 'expected_shift_id' => $this->expectedShiftId];
        if ($this->kind === 'DISPATCH') {
            return $base;
        }
        if ($this->kind === 'INSPECTION') {
            return [...$base, 'reason' => $this->form['reason']];
        }
        if ($this->kind === 'WASTE') {
            $entry = app(TransferQuery::class)->show(auth()->user(), $this->transferId);
            $discrepancy = null;
            foreach ($entry['discrepancies'] as $candidate) {
                if ($candidate['id'] === $this->form['discrepancy_id']) {
                    $discrepancy = $candidate;
                    break;
                }
            }
            if (! is_array($discrepancy)) {
                throw ValidationException::withMessages(['discrepancy_id' => 'Chọn khai báo thiếu đúng phiếu cần xử lý.']);
            }

            return [...$base, 'responsibility_site_id' => $this->siteId, 'transfer_line_id' => $discrepancy['transfer_line_id'],
                'discrepancy_id' => $this->form['discrepancy_id'], 'qty' => $this->form['qty'], 'reason_id' => $this->form['reason_id'], 'notes' => $this->form['notes']];
        }
        $lines = [];
        foreach ($this->form['lines'] as $row) {
            if (($row['declared_qty'] ?? '') === '' && ($row['sellable_qty'] ?? '') === '' && ($row['hold_qty'] ?? '') === '') {
                continue;
            }
            $allocations = [];
            foreach (['sellable_qty' => 'SELLABLE', 'hold_qty' => 'HOLD'] as $field => $condition) {
                if (($row[$field] ?? '') !== '' && ! preg_match('/\A0+(?:\.0+)?\z/D', $row[$field])) {
                    $allocations[] = ['condition' => $condition, 'qty' => $row[$field]];
                }
            }
            $lines[] = ['transfer_line_id' => $row['transfer_line_id'], 'declared_qty' => $row['declared_qty'], 'allocations' => $allocations,
                'observed_location' => $row['observed_location'], 'reason' => $row['reason']];
        }

        return [...$base, 'receipt_ref' => $this->receiptRef, 'inspection_completed' => $this->form['inspection_completed'], 'notes' => $this->form['notes'], 'lines' => $lines];
    }

    private function operation(): string
    {
        return match ($this->kind) {
            'DISPATCH' => DispatchTransfer::OPERATION, 'RECEIPT' => ReceiveTransfer::OPERATION,
            'INSPECTION' => CompleteTransferInspection::OPERATION, default => RecordTransitWaste::OPERATION,
        };
    }

    /** @param array<string,mixed> $result */
    private function accept(array $result): void
    {
        $this->redirectRoute('crm.transfers.show', ['transfer' => $result['transfer_id']], navigate: true);
    }

    private function validationErrors(ValidationException $exception): void
    {
        foreach ($exception->errors() as $field => $messages) {
            foreach ($messages as $message) {
                $this->addError('form.'.$field, $message);
            }
        }
    }

    public function render(): View
    {
        $this->bootRequiresFieldApp();
        $entry = app(TransferQuery::class)->show(auth()->user(), $this->transferId);
        $canWrite = match ($this->kind) {
            'DISPATCH' => $entry['permissions']['dispatch'], 'RECEIPT' => $entry['permissions']['receive'],
            'INSPECTION' => $entry['permissions']['inspection'], default => in_array($this->siteId, $entry['permissions']['waste_sites'], true),
        };
        $reasons = $this->kind === 'WASTE' && $canWrite ? app(TransferOperationCatalog::class)->wasteReasons(auth()->user(), Transfer::query()->findOrFail($this->transferId), $this->siteId) : [];

        return view('livewire.transfers.command', ['kind' => $this->kind, 'entry' => $entry, 'reasons' => $reasons, 'canWrite' => $canWrite,
            'selectionSites' => $this->kind === 'WASTE' ? $this->wasteSites($entry) : collect(),
            'context' => $this->siteId === $entry['source_site_id'] ? $entry['source_context'] : $entry['destination_context']])->layout('layouts::app');
    }
}
