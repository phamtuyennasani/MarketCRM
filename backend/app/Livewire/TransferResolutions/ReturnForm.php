<?php

namespace App\Livewire\TransferResolutions;

use App\Modules\Identity\Access;
use App\Modules\Transfers\Actions\CloseTransferReturnRemainder;
use App\Modules\Transfers\Actions\ConfirmTransferReturnRemainder;
use App\Modules\Transfers\Actions\CreateTransferReturn;
use App\Modules\Transfers\Actions\ReceiveTransferReturn;
use App\Modules\Transfers\Data\TransferReturnData;
use App\Modules\Transfers\Queries\TransferReturnQuery;
use App\Support\Commands\RequestResultLookup;
use App\Support\Crm\OfficeChannel;
use App\Support\Errors\DomainError;
use App\Support\Errors\RequestInProgress;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Throwable;

class ReturnForm extends Component
{
    protected string $kind = 'CREATE';

    public function boot(): void
    {
        $this->assertOfficeChannel();
    }

    private function assertOfficeChannel(): void
    {
        if ($this->kind !== 'CLOSE') {
            OfficeChannel::fieldOnly();
        }
    }

    #[Locked]
    public string $transferId;

    #[Locked]
    public ?string $resolutionId = null;

    #[Locked]
    public string $siteId;

    #[Locked]
    public string $requestKey;

    #[Locked]
    public string $documentRef;

    #[Locked]
    public int $sourceVersion;

    #[Locked]
    public ?int $resolutionVersion = null;

    #[Locked]
    public ?string $expectedShiftId = null;

    /** @var array<string, mixed> */
    public array $form = [];

    /** @var array<string, mixed> */
    #[Locked]
    public array $confirmedInput = [];

    #[Locked]
    public bool $pending = false;

    #[Locked]
    public bool $needsReview = false;

    public string $failure = '';

    public string $notice = '';

    public function mount(string $transfer, ?string $resolution = null): void
    {
        $this->assertOfficeChannel();
        $this->transferId = $transfer;
        $this->resolutionId = $resolution;
        abort_unless(($this->kind === 'CREATE') === ($resolution === null), 404);
        $context = app(TransferReturnQuery::class)->show(auth()->user(), $transfer, $resolution);
        $this->siteId = in_array($this->kind, ['RECEIVE', 'CONFIRM'], true)
            ? $context['transfer']['source_site_id'] : $context['transfer']['destination_site_id'];
        $this->authorizeContext();
        $this->readContext($context);
        $this->requestKey = (string) Str::uuid();
        $this->documentRef = $this->kind === 'CREATE'
            ? 'TR-'.now(config('crm.business_timezone'))->format('Ymd').'-'.strtoupper(substr((string) Str::uuid(), -12))
            : (string) Str::uuid();
        $this->form = ['discrepancy_id' => '', 'qty' => '', 'handed_over_by' => '', 'reason' => '',
            'condition' => 'SELLABLE', 'notes' => '', 'proof_note' => '', 'confirmation_id' => ''];
    }

    public function updated(string $property): void
    {
        $this->assertOfficeChannel();
        abort_if($this->pending, 409, 'Cần tra kết quả hoặc thử lại cùng yêu cầu trước khi sửa nội dung.');
        if (str_starts_with($property, 'form.')) {
            $this->confirmedInput = [];
        }
    }

    private function authorizeContext(): void
    {
        app(Access::class)->authorize(auth()->user(), 'transfers.view', $this->siteId);
        app(Access::class)->authorize(auth()->user(), $this->kind === 'RECEIVE' ? 'transfers.receive' : 'transfers.reconcile', $this->siteId);
    }

    /** @param array<string, mixed> $context */
    private function readContext(array $context): void
    {
        $entry = $context['transfer'];
        $this->sourceVersion = $entry['version'];
        $this->resolutionVersion = $context['resolution']['version'] ?? null;
        $site = $this->siteId === $entry['source_site_id'] ? $entry['source_context'] : $entry['destination_context'];
        $this->expectedShiftId = ($site['shift']['status'] ?? null) === 'OPEN' ? $site['shift']['id'] : null;
    }

    public function refreshSource(): void
    {
        $this->assertOfficeChannel();
        abort_if($this->pending, 409, 'Giữ nguyên yêu cầu đang chờ kết quả.');
        $this->authorizeContext();
        $this->readContext(app(TransferReturnQuery::class)->show(auth()->user(), $this->transferId, $this->resolutionId));
        $this->confirmedInput = [];
        $this->needsReview = false;
        $this->notice = 'Đã đọc lại ca và chứng từ. Nội dung đang nhập được giữ để kiểm tra lại.';
    }

    public function review(): void
    {
        $this->assertOfficeChannel();
        abort_if($this->pending, 409, 'Giữ nguyên yêu cầu đang chờ kết quả.');
        $this->failure = '';
        $this->confirmedInput = [];
        $this->resetValidation();
        try {
            $this->authorizeContext();
            $context = app(TransferReturnQuery::class)->show(auth()->user(), $this->transferId, $this->resolutionId);
            if ($this->sourceVersion !== $context['transfer']['version'] || $this->resolutionVersion !== ($context['resolution']['version'] ?? null)) {
                $this->needsReview = true;
                $this->failure = 'Chứng từ đã thay đổi. Đọc lại nguồn rồi kiểm tra nội dung.';

                return;
            }
            // The action validates this same immutable input again under the source locks.
            $this->confirmedInput = TransferReturnData::command($this->input($context), $this->kind);
            $this->requestKey = (string) Str::uuid();
            $this->needsReview = false;
        } catch (ValidationException $exception) {
            $this->validationErrors($exception);
        } catch (DomainError $exception) {
            $this->failure = $exception->getMessage();
        }
    }

    /** @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    private function input(array $context): array
    {
        $base = ['version' => $this->sourceVersion, 'expected_shift_id' => $this->expectedShiftId];
        if ($this->kind === 'CREATE') {
            $lineId = '';
            foreach ($context['transfer']['discrepancies'] as $discrepancy) {
                if ($discrepancy['id'] === $this->form['discrepancy_id']) {
                    $lineId = $discrepancy['transfer_line_id'];
                    break;
                }
            }

            return [...$base, 'type' => 'RETURN_TO_SOURCE', 'code' => $this->documentRef,
                'transfer_line_id' => $lineId, 'discrepancy_id' => $this->form['discrepancy_id'],
                'qty' => $this->form['qty'], 'handed_over_by' => $this->form['handed_over_by'], 'reason' => $this->form['reason']];
        }
        $base['resolution_version'] = $this->resolutionVersion;

        return match ($this->kind) {
            'RECEIVE' => [...$base, 'receipt_ref' => $this->documentRef, 'qty' => $this->form['qty'], 'condition' => $this->form['condition'], 'notes' => $this->form['notes']],
            'CONFIRM' => [...$base, 'proof_note' => $this->form['proof_note']],
            'CLOSE' => [...$base, 'confirmation_id' => $this->form['confirmation_id'], 'reason' => $this->form['reason']],
            default => throw new \LogicException('Unknown return operation.'),
        };
    }

    public function post(): void
    {
        $this->assertOfficeChannel();
        abort_unless($this->confirmedInput !== [] && ! $this->needsReview, 422, 'Cần kiểm tra nội dung trước khi xác nhận.');
        if (! $this->pending) {
            try {
                $this->authorizeContext();
            } catch (AuthorizationException) {
                // This attempt has not called the command. Unknown retries
                // skip preflight so a committed result can still be replayed.
                $this->resolvePending();
                $this->needsReview = true;
                $this->failure = 'Quyền thao tác đã thay đổi. Chưa gửi yêu cầu mới; đọc lại nguồn sau khi được cấp quyền.';

                return;
            }
        }
        $this->pending = true;
        $this->failure = '';
        try {
            $action = app($this->action());
            $result = $this->kind === 'CREATE'
                ? $action->handle(auth()->user(), $this->transferId, $this->requestKey, $this->confirmedInput)
                : $action->handle(auth()->user(), $this->transferId, $this->resolutionId, $this->requestKey, $this->confirmedInput);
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
            $this->failure = 'Chưa xác định kết quả. Giữ nguyên mã phiếu, lần cân và mã yêu cầu để tra hoặc thử lại.';
        }
    }

    public function retry(): void
    {
        $this->assertOfficeChannel();
        abort_unless($this->confirmedInput !== [] && ! $this->needsReview, 422, 'Không có nội dung đã xác nhận để thử lại.');
        $this->pending = true;
        $this->post();
    }

    public function lookupResult(): void
    {
        $this->assertOfficeChannel();
        abort_unless($this->confirmedInput !== [], 422, 'Chưa có yêu cầu đã xác nhận.');
        $this->pending = true;
        try {
            $class = $this->action();
            $this->accept(app(RequestResultLookup::class)->handle(auth()->user(), ['operation' => $class::OPERATION,
                'request_key' => $this->requestKey, 'site_id' => $this->siteId]));
        } catch (DomainError $exception) {
            $this->failure = $exception->getMessage();
        } catch (Throwable $exception) {
            report($exception);
            $this->failure = 'Chưa tra được kết quả. Giữ nguyên nội dung để thử lại.';
        }
    }

    private function resolvePending(): void
    {
        $this->pending = false;
        $this->dispatch('crm-command-resolved', source: $this->getId());
    }

    /** @return class-string<CreateTransferReturn>|class-string<ReceiveTransferReturn>|class-string<ConfirmTransferReturnRemainder>|class-string<CloseTransferReturnRemainder> */
    private function action(): string
    {
        return match ($this->kind) {
            'CREATE' => CreateTransferReturn::class, 'RECEIVE' => ReceiveTransferReturn::class,
            'CONFIRM' => ConfirmTransferReturnRemainder::class, 'CLOSE' => CloseTransferReturnRemainder::class,
            default => throw new \LogicException('Unknown return operation.'),
        };
    }

    /** @param array<string, mixed> $result */
    private function accept(array $result): void
    {
        $this->redirectRoute('crm.transfers.returns.show', ['transfer' => $result['transfer_id'], 'resolution' => $result['resolution_id']], navigate: true);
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
        $this->assertOfficeChannel();
        $context = app(TransferReturnQuery::class)->show(auth()->user(), $this->transferId, $this->resolutionId);
        $canWrite = $this->kind === 'CREATE' ? $context['transfer']['permissions']['return']
            : $context['resolution']['permissions'][strtolower($this->kind)];

        return view('livewire.transfer-resolutions.form', [...$context, 'kind' => $this->kind,
            'canWrite' => $canWrite])->layout('layouts::app');
    }
}
