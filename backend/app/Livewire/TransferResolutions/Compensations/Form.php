<?php

namespace App\Livewire\TransferResolutions\Compensations;

use App\Models\Site;
use App\Models\Transfer;
use App\Models\TransferCompensation;
use App\Modules\Identity\Access;
use App\Modules\Transfers\Actions\CancelTransferCompensation;
use App\Modules\Transfers\Actions\ConfirmTransferCompensation;
use App\Modules\Transfers\Actions\CreateTransferCompensation;
use App\Modules\Transfers\Actions\PreviewTransferCompensation;
use App\Modules\Transfers\Actions\ResolveTransferDifference;
use App\Modules\Transfers\Data\TransferCompensationData;
use App\Modules\Transfers\Queries\TransferCompensationQuery;
use App\Modules\Transfers\Queries\TransferQuery;
use App\Modules\Transfers\Services\TransferCompensationFacts;
use App\Support\Commands\RequestResultLookup;
use App\Support\Crm\OfficeChannel;
use App\Support\Errors\DomainError;
use App\Support\Errors\RequestInProgress;
use App\Support\Http\FormSiteSelection;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Throwable;

class Form extends Component
{
    protected string $kind = 'CREATE';

    public function boot(): void
    {
        $this->assertOfficeChannel();
    }

    private function assertOfficeChannel(): void
    {
        if ($this->kind === 'CONFIRM') {
            OfficeChannel::fieldOnly();
        }
    }

    #[Locked]
    public string $transferId;

    #[Locked]
    public ?string $compensationId = null;

    #[Locked]
    public string $siteId;

    #[Locked]
    public int $sourceVersion;

    #[Locked]
    public string $basisFingerprint = '';

    #[Locked]
    public string $requestKey;

    #[Locked]
    public string $codeRef;

    /** @var array<string, mixed> */
    public array $form = [];

    /** @var array<string, mixed> */
    #[Locked]
    public array $reviewedInput = [];

    /** @var array<string, mixed> */
    #[Locked]
    public array $preview = [];

    #[Locked]
    public bool $pending = false;

    #[Locked]
    public bool $needsReview = false;

    public string $failure = '';

    public string $notice = '';

    public function mount(string $transfer, ?string $compensation = null, ?string $site_id = null): void
    {
        $this->assertOfficeChannel();
        abort_unless(($this->kind === 'CREATE') === ($compensation === null), 404);
        $this->transferId = $transfer;
        $this->compensationId = $compensation;
        $context = $this->kind === 'CREATE'
            ? ['transfer' => app(TransferQuery::class)->show(auth()->user(), $this->transferId)]
            : app(TransferCompensationQuery::class)->show(auth()->user(), $this->transferId, $this->compensationId);
        $selectionSites = $this->selectionSites($context);
        abort_if($selectionSites->isEmpty(), 403);
        $this->siteId = FormSiteSelection::resolve($selectionSites, $site_id);
        if ($this->siteId !== '') {
            $this->authorizeContext();
        }
        $context = $this->read();
        $this->readContext($context);
        $this->requestKey = (string) Str::uuid();
        $this->codeRef = 'DS-'.$this->businessDate().'-'.strtoupper(substr((string) Str::uuid(), -12));
        $this->form = ['discrepancy_id' => '', 'mode' => 'COUNT_CORRECTION', 'correction_of_line_id' => '', 'qty' => '',
            'receipt_condition' => 'SELLABLE', 'reason' => '', 'proof_note' => ''];
    }

    private function businessDate(): string
    {
        return now(config('crm.business_timezone'))->format('Ymd');
    }

    private function authorizeContext(): void
    {
        $transfer = Transfer::query()->findOrFail($this->transferId);
        if ($this->siteId !== $transfer->source_site_id && $this->siteId !== $transfer->destination_site_id) {
            throw new AuthorizationException('Chọn một trong hai điểm của phiếu điều chuyển.');
        }
        app(Access::class)->authorize(auth()->user(), 'transfers.view', $this->siteId);
        app(Access::class)->authorize(auth()->user(), 'transfers.reconcile', $this->siteId);
        if ($this->kind === 'CONFIRM') {
            $case = TransferCompensation::query()->where('transfer_id', $this->transferId)->whereKey($this->compensationId)->firstOrFail();
            $endpoint = $this->siteId === $case->source_site_id ? 'SOURCE' : 'DESTINATION';
            if (! app(TransferCompensationFacts::class)->canConfirm(auth()->user(), $case, $endpoint)) {
                throw new AuthorizationException('Bạn không còn quyền xác nhận căn cứ tại đầu này.');
            }
        }
    }

    /** @return array<string, mixed> */
    private function read(): array
    {
        if ($this->kind === 'CREATE') {
            $access = app(Access::class);
            if ($access->allows(auth()->user(), 'transfers.view', $this->siteId) && $access->allows(auth()->user(), 'transfers.reconcile', $this->siteId)) {
                return app(TransferCompensationQuery::class)->options(auth()->user(), $this->transferId, $this->siteId);
            }

            return ['transfer' => app(TransferQuery::class)->show(auth()->user(), $this->transferId), 'site_id' => $this->siteId, 'corrections' => []];
        }

        return app(TransferCompensationQuery::class)->show(auth()->user(), $this->transferId, $this->compensationId);
    }

    /** @param array<string, mixed> $context */
    private function readContext(array $context): void
    {
        $this->sourceVersion = $this->kind === 'CREATE' ? $context['transfer']['version'] : $context['compensation']['version'];
        if ($this->kind === 'CONFIRM' && $this->siteId !== '') {
            $side = $this->siteId === $context['transfer']['source_site_id'] ? 'SOURCE' : 'DESTINATION';
            $this->basisFingerprint = $context['compensation']['basis_fingerprints'][$side];
        }
    }

    public function updated(string $property): void
    {
        $this->assertOfficeChannel();
        abort_if($this->pending, 409, 'Cần tra kết quả hoặc thử lại cùng yêu cầu trước khi sửa.');
        if (str_starts_with($property, 'form.')) {
            $this->reviewedInput = [];
            $this->preview = [];
            if ($property === 'form.discrepancy_id') {
                $this->form['correction_of_line_id'] = '';
            }
        }
    }

    public function refreshSource(): void
    {
        $this->assertOfficeChannel();
        abort_if($this->pending, 409, 'Giữ nguyên yêu cầu đang chờ kết quả.');
        $this->authorizeContext();
        $this->readContext($this->read());
        $this->reviewedInput = [];
        $this->preview = [];
        $this->needsReview = false;
        $this->notice = 'Đã đọc lại căn cứ, xác nhận hai đầu và ca hiện tại. Nội dung đang nhập được giữ.';
    }

    public function review(): void
    {
        $this->assertOfficeChannel();
        abort_if($this->pending, 409, 'Giữ nguyên yêu cầu đang chờ kết quả.');
        $this->failure = '';
        $this->resetValidation();
        $this->reviewedInput = [];
        $this->preview = [];
        try {
            $this->authorizeContext();
            $context = $this->read();
            $version = $this->kind === 'CREATE' ? $context['transfer']['version'] : $context['compensation']['version'];
            $side = $this->siteId === $context['transfer']['source_site_id'] ? 'SOURCE' : 'DESTINATION';
            if ($version !== $this->sourceVersion || ($this->kind === 'CONFIRM' && $this->basisFingerprint !== $context['compensation']['basis_fingerprints'][$side])) {
                $this->needsReview = true;
                $this->failure = 'Căn cứ đã thay đổi. Đọc lại nguồn và kiểm tra nội dung trước khi xác nhận.';

                return;
            }
            if ($this->kind === 'RESOLVE') {
                $this->preview = app(PreviewTransferCompensation::class)->handle(auth()->user(), $this->transferId, $this->compensationId,
                    ['site_id' => $this->siteId, 'version' => $this->sourceVersion]);
                $this->reviewedInput = ['site_id' => $this->siteId, 'version' => $this->sourceVersion, 'preview_token' => $this->preview['preview_token']];
            } else {
                $this->reviewedInput = TransferCompensationData::command($this->input(), $this->kind);
            }
            $this->requestKey = (string) Str::uuid();
            $this->needsReview = false;
        } catch (ValidationException $exception) {
            $this->validationErrors($exception);
        } catch (DomainError $exception) {
            $this->failure = $exception->getMessage();
        }
    }

    /** @return array<string, mixed> */
    private function input(): array
    {
        $base = ['site_id' => $this->siteId, 'version' => $this->sourceVersion];

        return match ($this->kind) {
            'CREATE' => [...$base, 'code' => $this->codeRef, 'discrepancy_id' => $this->form['discrepancy_id'], 'mode' => $this->form['mode'],
                'correction_of_line_id' => $this->form['mode'] === 'COUNT_CORRECTION' ? $this->form['correction_of_line_id'] : null,
                'qty' => $this->form['qty'], 'receipt_condition' => $this->form['receipt_condition'], 'reason' => $this->form['reason']],
            'CONFIRM' => [...$base, 'basis_fingerprint' => $this->basisFingerprint, 'proof_note' => $this->form['proof_note']],
            'CANCEL' => [...$base, 'reason' => $this->form['reason']],
            default => throw new \LogicException('Unknown compensation form.'),
        };
    }

    public function post(): void
    {
        $this->assertOfficeChannel();
        abort_unless($this->reviewedInput !== [] && ! $this->needsReview, 422, 'Cần kiểm tra nội dung trước khi xác nhận.');
        if (! $this->pending) {
            try {
                $this->authorizeContext();
            } catch (AuthorizationException) {
                $this->needsReview = true;
                $this->failure = 'Quyền thao tác đã thay đổi. Chưa gửi yêu cầu mới; cần được cấp quyền trước khi tiếp tục.';
                $this->resolvePending();

                return;
            }
        }
        $this->pending = true;
        $this->failure = '';
        try {
            $action = app($this->action());
            $result = $this->kind === 'CREATE'
                ? $action->handle(auth()->user(), $this->transferId, $this->requestKey, $this->reviewedInput)
                : $action->handle(auth()->user(), $this->transferId, $this->compensationId, $this->requestKey, $this->reviewedInput);
            $this->accept($result);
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
            $this->failure = 'Chưa xác định kết quả. Giữ nguyên nội dung và mã yêu cầu để tra hoặc thử lại.';
        }
    }

    public function retry(): void
    {
        $this->assertOfficeChannel();
        abort_unless($this->reviewedInput !== [] && ! $this->needsReview, 422, 'Không có nội dung đã xác nhận để thử lại.');
        $this->pending = true;
        $this->post();
    }

    public function lookupResult(): void
    {
        $this->assertOfficeChannel();
        abort_unless($this->reviewedInput !== [], 422, 'Chưa có yêu cầu đã xác nhận.');
        $this->pending = true;
        try {
            $action = $this->action();
            $this->accept(app(RequestResultLookup::class)->handle(auth()->user(), ['operation' => $action::OPERATION,
                'request_key' => $this->requestKey, 'site_id' => $this->siteId]));
        } catch (DomainError $exception) {
            $this->failure = $exception->getMessage();
        } catch (Throwable $exception) {
            report($exception);
            $this->failure = 'Chưa tra được kết quả. Giữ nguyên mã yêu cầu và nội dung.';
        }
    }

    /** @return class-string<CreateTransferCompensation>|class-string<ConfirmTransferCompensation>|class-string<ResolveTransferDifference>|class-string<CancelTransferCompensation> */
    private function action(): string
    {
        return match ($this->kind) {
            'CREATE' => CreateTransferCompensation::class, 'CONFIRM' => ConfirmTransferCompensation::class,
            'RESOLVE' => ResolveTransferDifference::class, 'CANCEL' => CancelTransferCompensation::class,
            default => throw new \LogicException('Unknown compensation action.'),
        };
    }

    private function resolvePending(): void
    {
        $this->pending = false;
        $this->dispatch('crm-command-resolved', source: $this->getId());
    }

    /** @param array<string, mixed> $result */
    private function accept(array $result): void
    {
        $this->redirectRoute('crm.transfers.compensations.show', ['transfer' => $result['transfer_id'], 'compensation' => $result['compensation_id']], navigate: true);
    }

    private function validationErrors(ValidationException $exception): void
    {
        foreach ($exception->errors() as $field => $messages) {
            foreach ($messages as $message) {
                $this->addError('form.'.$field, $message);
            }
        }
    }

    /** @param array<string, mixed> $context
     * @return Collection<int, Site>
     */
    private function selectionSites(array $context): Collection
    {
        $transfer = $context['transfer'];
        $siteIds = match ($this->kind) {
            'CREATE' => $transfer['permissions']['compensation_sites'],
            'CONFIRM' => array_filter([
                $context['compensation']['permissions']['confirm_source'] ? $transfer['source_site_id'] : null,
                $context['compensation']['permissions']['confirm_destination'] ? $transfer['destination_site_id'] : null,
            ]),
            'RESOLVE' => $context['compensation']['permissions']['resolve_sites'],
            'CANCEL' => $context['compensation']['permissions']['cancel_sites'],
            default => [],
        };

        return Site::query()->whereIn('id', $siteIds)->orderBy('code')->get();
    }

    public function render(): View
    {
        $this->assertOfficeChannel();
        $context = $this->read();
        $sourceSide = $this->siteId === $context['transfer']['source_site_id'];
        $canWrite = $this->siteId !== '' && match ($this->kind) {
            'CREATE' => $context['transfer']['totals']['excess_qty'] !== '0.000'
                && app(Access::class)->allows(auth()->user(), 'transfers.view', $this->siteId)
                && app(Access::class)->allows(auth()->user(), 'transfers.reconcile', $this->siteId),
            'CONFIRM' => $context['compensation']['permissions'][$sourceSide ? 'confirm_source' : 'confirm_destination'],
            'RESOLVE' => in_array($this->siteId, $context['compensation']['permissions']['resolve_sites'], true),
            'CANCEL' => in_array($this->siteId, $context['compensation']['permissions']['cancel_sites'], true),
            default => false,
        };

        return view('livewire.transfer-resolutions.compensations.form', [...$context, 'kind' => $this->kind, 'canWrite' => $canWrite,
            'sourceSide' => $sourceSide, 'selectionSites' => $this->selectionSites($context)])->layout('layouts::app');
    }
}
