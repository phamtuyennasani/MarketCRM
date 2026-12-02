<?php

namespace App\Livewire\Sales\Corrections;

use App\Models\Reason;
use App\Modules\Identity\Access;
use App\Modules\Sales\Actions\AdjustSalePrice;
use App\Modules\Sales\Actions\PreviewSalePriceCorrection;
use App\Modules\Sales\Actions\PreviewSaleReturn;
use App\Modules\Sales\Actions\ReceiveSaleReturn;
use App\Modules\Sales\Actions\VoidSale;
use App\Modules\Sales\Queries\SaleQuery;
use App\Support\Commands\RequestResultLookup;
use App\Support\Errors\DomainError;
use App\Support\Errors\RequestInProgress;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Throwable;

abstract class SourceForm extends Component
{
    protected string $kind = 'RETURN';

    #[Locked]
    public string $saleId;

    #[Locked]
    public string $siteId;

    #[Locked]
    public ?string $expectedShiftId = null;

    #[Locked]
    public string $requestKey;

    /** @var array<string, mixed> */
    public array $form = [];

    /** @var array<string, mixed> */
    #[Locked]
    public array $preview = [];

    /** @var array<string, mixed> */
    #[Locked]
    public array $confirmedInput = [];

    #[Locked]
    public bool $pending = false;

    #[Locked]
    public bool $needsReview = false;

    #[Locked]
    public bool $imagePending = false;

    public bool $confirmedPriceChange = false;

    public string $failure = '';

    public string $notice = '';

    public function mount(string $sale): void
    {
        $entry = app(SaleQuery::class)->show(auth()->user(), $sale);
        $this->saleId = $entry['id'];
        $this->siteId = $entry['site_id'];
        app(Access::class)->authorize(auth()->user(), match ($this->kind) {
            'VOID' => 'sales.reverse', 'PRICE' => 'sales.prices.correct', default => 'sales.return',
        }, $this->siteId);
        $this->expectedShiftId = ($entry['current_shift']['status'] ?? null) === 'OPEN' ? $entry['current_shift']['id'] : null;
        $this->requestKey = (string) Str::uuid();
        $this->form = ['reason' => '', 'notes' => '', 'confirmed_not_delivered' => false, 'lines' => [], 'groups' => [], 'attachment_ids' => []];
        $this->initializeForm($entry);
    }

    /** @param array<string, mixed> $entry */
    protected function initializeForm(array $entry): void {}

    public function updated(string $property): void
    {
        $this->guardEditing();
        if (str_starts_with($property, 'form.')) {
            $this->clearPreview();
        }
    }

    protected function guardEditing(): void
    {
        abort_if($this->pending || $this->imagePending, 409, 'Cần xác định kết quả yêu cầu trước khi thay đổi nội dung.');
    }

    protected function clearPreview(): void
    {
        $this->preview = [];
        $this->confirmedInput = [];
        $this->confirmedPriceChange = false;
        $this->needsReview = false;
    }

    public function refreshSource(): void
    {
        $this->guardEditing();
        $entry = app(SaleQuery::class)->show(auth()->user(), $this->saleId);
        $this->expectedShiftId = ($entry['current_shift']['status'] ?? null) === 'OPEN' ? $entry['current_shift']['id'] : null;
        $this->clearPreview();
        $this->notice = 'Đã đọc lại đơn và ca tại điểm. Nội dung đang nhập vẫn được giữ; xem lại trước khi xác nhận.';
    }

    public function viewPreview(): void
    {
        $this->guardEditing();
        $this->clearPreview();
        $this->failure = '';
        $this->resetValidation();
        try {
            $this->assertSelectedSite();
            $input = $this->input();
            if ($this->kind === 'VOID') {
                $entry = app(SaleQuery::class)->show(auth()->user(), $this->saleId);
                abort_unless($entry['permissions']['void'], 409, 'Đơn không còn đủ điều kiện đảo. Đọc lại đơn trước khi tiếp tục.');
                $input['source_fingerprint'] = $entry['source_fingerprint'];
                if (($input['confirmed_not_delivered'] ?? false) !== true) {
                    throw ValidationException::withMessages(['confirmed_not_delivered' => 'Cần xác nhận toàn bộ hàng chưa giao.']);
                }
                if (trim($input['reason']) === '') {
                    throw ValidationException::withMessages(['reason' => 'Cần ghi rõ lý do đảo đơn.']);
                }
                $this->preview = ['affected_qty' => $entry['total_qty'], 'effective_void_amount' => $entry['remaining_amount'], 'source_fingerprint' => $entry['source_fingerprint']];
                $this->confirmedInput = $input;
            } else {
                $result = $this->kind === 'RETURN' ? app(PreviewSaleReturn::class)->handle(auth()->user(), $this->saleId, $input)
                    : app(PreviewSalePriceCorrection::class)->handle(auth()->user(), $this->saleId, $input);
                $this->preview = $result;
                $this->confirmedInput = [...$input, 'preview_token' => $result['preview_token']];
            }
            $this->requestKey = (string) Str::uuid();
            $this->needsReview = false;
        } catch (ValidationException $exception) {
            $this->validationErrors($exception);
        } catch (DomainError $exception) {
            $this->failure = $exception->getMessage();
        }
    }

    public function post(): void
    {
        abort_unless($this->confirmedInput !== [] && $this->preview !== [], 422, 'Cần xem lại nội dung trước khi xác nhận.');
        abort_if($this->needsReview || $this->imagePending, 409, 'Cần xem lại nội dung hoặc xác định ảnh trước khi ghi.');
        if (! $this->pending && session('crm.site_id') !== $this->siteId) {
            $this->failure = 'Điểm làm việc đã thay đổi. Chọn đúng điểm bán gốc rồi kiểm tra lại trước khi xác nhận.';
            $this->needsReview = true;
            $this->resolvePending();

            return;
        }
        if (! $this->pending && $this->kind === 'PRICE') {
            $this->confirmedInput['confirmed_price_change'] = $this->confirmedPriceChange;
        }
        $this->pending = true;
        $this->failure = '';
        $this->resetValidation();
        try {
            $action = match ($this->kind) {
                'VOID' => VoidSale::class, 'PRICE' => AdjustSalePrice::class, default => ReceiveSaleReturn::class
            };
            $this->accept(app($action)->handle(auth()->user(), $this->saleId, $this->requestKey, $this->confirmedInput));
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
            $this->failure = 'Chưa xác định được kết quả. Giữ nguyên nội dung để tra kết quả hoặc thử lại cùng yêu cầu.';
        }
    }

    public function lookupResult(): void
    {
        abort_if($this->confirmedInput === [], 422, 'Chưa có nội dung xác nhận để tra kết quả.');
        $this->pending = true;
        $this->failure = '';
        try {
            $this->accept(app(RequestResultLookup::class)->handle(auth()->user(), ['operation' => $this->operation(), 'request_key' => $this->requestKey, 'site_id' => $this->siteId]));
        } catch (DomainError $exception) {
            $this->failure = $exception->errorCode === 'REQUEST_RESULT_NOT_FOUND' ? 'Chưa tìm thấy kết quả. Giữ nguyên yêu cầu và thử lại cùng nội dung.' : $exception->getMessage();
        } catch (Throwable $exception) {
            report($exception);
            $this->failure = 'Chưa tra được kết quả. Nội dung và mã yêu cầu vẫn được giữ.';
        }
    }

    protected function resolvePending(): void
    {
        $this->pending = false;
        $this->dispatch('crm-command-resolved', source: $this->getId());
    }

    private function validationErrors(ValidationException $exception): void
    {
        foreach ($exception->errors() as $field => $messages) {
            foreach ($messages as $message) {
                $this->addError('form.'.$field, $message);
            }
        }
    }

    protected function assertSelectedSite(): void
    {
        abort_unless(session('crm.site_id') === $this->siteId, 422, 'Chọn đúng điểm bán gốc trước khi xác nhận.');
    }

    protected function operation(): string
    {
        return match ($this->kind) {
            'VOID' => 'sales.void', 'PRICE' => 'sales.price-correction.post', default => 'sales.return.receive'
        };
    }

    /** @return array<string, mixed> */
    abstract protected function input(): array;

    /** @param array<string, mixed> $result */
    private function accept(array $result): void
    {
        $this->redirectRoute($this->kind === 'RETURN' ? 'crm.returns.show' : 'crm.sale-corrections.show',
            [$this->kind === 'RETURN' ? 'return' : 'correction' => $result['document_id']], navigate: true);
    }

    public function render(): View
    {
        $entry = app(SaleQuery::class)->show(auth()->user(), $this->saleId);

        return view('livewire.sales.corrections.form', ['kind' => $this->kind, 'entry' => $entry,
            'siteMatches' => session('crm.site_id') === $this->siteId,
            'reasons' => $this->kind === 'RETURN' && $entry['permissions']['wastage_create']
                ? Reason::query()->where('type', 'WASTE')->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']) : collect(),
        ])->layout('layouts::app');
    }
}
