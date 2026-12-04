<?php

namespace App\Livewire\Transfers;

use App\Livewire\Concerns\RequiresFieldApp;
use App\Models\Site;
use App\Modules\Identity\Access;
use App\Modules\Transfers\Actions\CancelTransfer;
use App\Modules\Transfers\Actions\CreateTransfer;
use App\Modules\Transfers\Actions\UpdateTransfer;
use App\Modules\Transfers\Queries\TransferOperationCatalog;
use App\Modules\Transfers\Queries\TransferQuery;
use App\Support\Commands\RequestResultLookup;
use App\Support\Errors\DomainError;
use App\Support\Errors\RequestInProgress;
use App\Support\Http\FormSiteSelection;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use LogicException;
use Throwable;

class Form extends Component
{
    use RequiresFieldApp;

    #[Locked]
    public ?string $transferId = null;

    #[Locked]
    public string $siteId;

    #[Locked]
    public int $sourceVersion = 1;

    #[Locked]
    public string $requestKey;

    #[Locked]
    public bool $pending = false;

    #[Locked]
    public string $pendingOperation = '';

    /** @var array<string,mixed> */
    #[Locked]
    public array $confirmedInput = [];

    /** @var array<string,mixed> */
    public array $form = ['destination_site_id' => '', 'notes' => '', 'lines' => []];

    public string $cancellationReason = '';

    public string $failure = '';

    public string $notice = '';

    public function mount(?string $transfer = null, ?string $site_id = null): void
    {
        $this->bootRequiresFieldApp();
        $entry = $transfer ? app(TransferQuery::class)->show(auth()->user(), $transfer) : null;
        $creationSites = FormSiteSelection::sites(auth()->user(), ['transfers.view', 'transfers.create', 'stock.view']);
        abort_if($entry === null && $creationSites->isEmpty(), 403);
        $this->siteId = $entry['source_site_id'] ?? FormSiteSelection::resolve($creationSites, $site_id);
        if ($this->siteId !== '') {
            app(TransferOperationCatalog::class)->source(auth()->user(), $this->siteId);
        }
        if ($entry !== null) {
            abort_unless($entry['status'] === 'DRAFT', 409, 'Chỉ sửa hoặc hủy phiếu chưa xuất.');
            $this->transferId = $entry['id'];
            $this->sourceVersion = $entry['version'];
            $this->form = ['destination_site_id' => $entry['destination_site_id'], 'notes' => $entry['notes'] ?? '',
                'lines' => array_map(fn (array $line): array => ['ui_key' => (string) Str::uuid(), 'lot_id' => $line['lot_id'], 'qty' => $line['planned_qty']], $entry['lines'])];
        } else {
            $this->form['lines'] = [$this->newLine()];
        }
        $this->requestKey = (string) Str::uuid();
    }

    /** @return array<string,string> */
    private function newLine(): array
    {
        return ['ui_key' => (string) Str::uuid(), 'lot_id' => '', 'qty' => ''];
    }

    public function updated(string $property): void
    {
        $this->bootRequiresFieldApp();
        $this->guardEditing();
        $this->confirmedInput = [];
        $this->pendingOperation = '';
    }

    private function guardEditing(): void
    {
        abort_if($this->pending, 409, 'Cần xác định kết quả trước khi đổi nội dung phiếu.');
    }

    public function addLine(): void
    {
        $this->bootRequiresFieldApp();
        $this->guardEditing();
        $this->form['lines'][] = $this->newLine();
    }

    public function removeLine(int $index): void
    {
        $this->bootRequiresFieldApp();
        $this->guardEditing();
        unset($this->form['lines'][$index]);
        $this->form['lines'] = array_values($this->form['lines']);
    }

    public function save(): void
    {
        $this->bootRequiresFieldApp();
        $this->guardEditing();
        $this->assertSite();
        $this->resetValidation();
        Validator::make($this->form, ['destination_site_id' => ['required', 'uuid'], 'notes' => ['nullable', 'string'],
            'lines' => ['required', 'array', 'list', 'min:1'], 'lines.*' => ['required', 'array:ui_key,lot_id,qty'],
            'lines.*.lot_id' => ['required', 'uuid'], 'lines.*.qty' => ['required', 'string']])->validate();
        $input = ['source_site_id' => $this->siteId, 'destination_site_id' => $this->form['destination_site_id'], 'notes' => $this->form['notes'],
            'lines' => array_map(fn (array $line): array => ['lot_id' => $line['lot_id'], 'qty' => $line['qty']], $this->form['lines'])];
        if ($this->transferId !== null) {
            $input['version'] = $this->sourceVersion;
        }
        $this->confirmedInput = $input;
        $this->pendingOperation = $this->transferId === null ? CreateTransfer::OPERATION : UpdateTransfer::OPERATION;
        $this->requestKey = (string) Str::uuid();
    }

    public function cancel(): void
    {
        $this->bootRequiresFieldApp();
        $this->guardEditing();
        $this->assertSite();
        abort_if($this->transferId === null, 422);
        Validator::make(['reason' => $this->cancellationReason], ['reason' => ['required', 'string', 'max:2000']])->validate();
        $this->confirmedInput = ['version' => $this->sourceVersion, 'reason' => $this->cancellationReason];
        $this->pendingOperation = CancelTransfer::OPERATION;
        $this->requestKey = (string) Str::uuid();
    }

    public function retry(): void
    {
        $this->bootRequiresFieldApp();
        abort_if($this->confirmedInput === [], 422, 'Chưa có yêu cầu cần thử lại.');
        $this->pending = true;
        $this->post();
    }

    public function post(): void
    {
        $this->bootRequiresFieldApp();
        abort_if($this->confirmedInput === [] || $this->pendingOperation === '', 422, 'Cần kiểm tra nội dung trước khi ghi.');
        $this->pending = true;
        $this->failure = '';
        try {
            $result = match ($this->pendingOperation) {
                CreateTransfer::OPERATION => app(CreateTransfer::class)->handle(auth()->user(), $this->requestKey, $this->confirmedInput),
                UpdateTransfer::OPERATION => app(UpdateTransfer::class)->handle(auth()->user(), $this->existingTransferId(), $this->requestKey, $this->confirmedInput),
                CancelTransfer::OPERATION => app(CancelTransfer::class)->handle(auth()->user(), $this->existingTransferId(), $this->requestKey, $this->confirmedInput),
                default => abort(422, 'Yêu cầu nháp không hợp lệ.'),
            };
            $this->accept($result);
        } catch (ValidationException $exception) {
            $this->resolvePending();
            foreach ($exception->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $this->addError('form.'.$field, $message);
                }
            }
        } catch (DomainError $exception) {
            if (! ($exception instanceof RequestInProgress) && $exception->errorCode !== 'REQUEST_KEY_CONFLICT') {
                $this->resolvePending();
            }
            $this->failure = $exception->getMessage();
        } catch (Throwable $exception) {
            report($exception);
            $this->failure = 'Chưa xác định được kết quả. Giữ nguyên nội dung và tra hoặc thử lại cùng yêu cầu.';
        }
    }

    public function lookupResult(): void
    {
        $this->bootRequiresFieldApp();
        abort_if($this->confirmedInput === [], 422, 'Chưa có yêu cầu để tra kết quả.');
        $this->pending = true;
        try {
            $this->accept(app(RequestResultLookup::class)->handle(auth()->user(), ['operation' => $this->pendingOperation,
                'request_key' => $this->requestKey, 'site_id' => $this->siteId]));
        } catch (DomainError $exception) {
            $this->failure = $exception->errorCode === 'REQUEST_RESULT_NOT_FOUND' ? 'Chưa tìm thấy kết quả. Giữ nguyên nội dung để thử lại cùng yêu cầu.' : $exception->getMessage();
        } catch (Throwable $exception) {
            report($exception);
            $this->failure = 'Chưa tra được kết quả, nội dung và mã yêu cầu vẫn được giữ.';
        }
    }

    private function assertSite(): void
    {
        abort_if($this->siteId === '', 422, 'Chọn điểm gửi cho phiếu này trước khi xác nhận.');
        app(TransferOperationCatalog::class)->source(auth()->user(), $this->siteId);
    }

    private function existingTransferId(): string
    {
        return $this->transferId ?? throw new LogicException('An existing draft is required for this operation.');
    }

    public function refreshVersion(): void
    {
        $this->bootRequiresFieldApp();
        $this->guardEditing();
        if ($this->transferId !== null) {
            $entry = app(TransferQuery::class)->show(auth()->user(), $this->transferId);
            abort_unless($entry['status'] === 'DRAFT', 409, 'Phiếu không còn là nháp. Mở lại chi tiết để xem chứng từ đã ghi.');
            $this->sourceVersion = $entry['version'];
        }
        $this->confirmedInput = [];
        $this->pendingOperation = '';
    }

    private function resolvePending(): void
    {
        $this->pending = false;
        $this->dispatch('crm-command-resolved', source: $this->getId());
    }

    /** @param array<string,mixed> $result */
    private function accept(array $result): void
    {
        $this->redirectRoute('crm.transfers.show', ['transfer' => $result['transfer_id']], navigate: true);
    }

    public function render(): View
    {
        $this->bootRequiresFieldApp();
        $access = app(Access::class);
        $actor = auth()->user();
        $creationSites = FormSiteSelection::sites($actor, ['transfers.view', 'transfers.create', 'stock.view']);
        if ($this->siteId === '') {
            abort_if($creationSites->isEmpty(), 403);

            return view('livewire.transfers.form', ['creationSites' => $creationSites, 'canEdit' => false, 'options' => []])->layout('layouts::app');
        }
        $access->authorize($actor, 'transfers.view', $this->siteId);
        $canEdit = $access->allows($actor, 'transfers.create', $this->siteId) && $access->allows($actor, 'stock.view', $this->siteId);
        $options = $canEdit ? app(TransferOperationCatalog::class)->source($actor, $this->siteId)
            : ['source_site' => Site::query()->findOrFail($this->siteId)->only(['id', 'code', 'name']), 'destinations' => [], 'lots' => []];

        return view('livewire.transfers.form', ['options' => $options, 'canEdit' => $canEdit, 'creationSites' => $creationSites])->layout('layouts::app');
    }
}
