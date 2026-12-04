<?php

namespace App\Livewire\Payments;

use App\Modules\Identity\Access;
use App\Support\Commands\RequestResultLookup;
use App\Support\Errors\DomainError;
use App\Support\Errors\RequestInProgress;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Throwable;

abstract class FinancialCommandForm extends Component
{
    #[Locked]
    public string $siteId = '';

    /** @var array<string,mixed> */
    public array $form = [];

    /** @var array<string,mixed> */
    #[Locked]
    public array $confirmedInput = [];

    #[Locked]
    public string $requestKey = '';

    #[Locked]
    public bool $pending = false;

    /** @var array<string,mixed> */
    #[Locked]
    public array $result = [];

    public string $failure = '';

    abstract protected function operation(): string;

    /** @return array<string,mixed> */
    abstract protected function input(): array;

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    abstract protected function execute(string $key, array $input): array;

    protected function assertReadAccess(): void
    {
        $permission = str_starts_with($this->operation(), 'cash.') ? 'cash.view' : 'payments.view';
        if ($this->siteId === '') {
            abort_if(app(Access::class)->siteAccess(auth()->user(), activeOnly: false)->sitesWith([$permission])->isEmpty(), 403);

            return;
        }
        app(Access::class)->authorize(auth()->user(), $permission, $this->siteId);
    }

    protected function assertSite(): void
    {
        abort_if($this->siteId === '', 422, 'Chọn sạp tại biểu mẫu trước khi xác nhận.');
        $this->assertReadAccess();
        abort_if(isset($this->confirmedInput['site_id']) && $this->confirmedInput['site_id'] !== $this->siteId,
            409, 'Sạp của nội dung đã kiểm tra không khớp biểu mẫu.');
    }

    public function updated(string $property): void
    {
        if (str_starts_with($property, 'form.')) {
            abort_if($this->pending, 409, 'Tra kết quả hoặc thử lại yêu cầu đang chờ trước khi sửa.');
            $this->confirmedInput = [];
            $this->result = [];
        }
    }

    public function review(): void
    {
        $this->assertReadAccess();
        $this->assertSite();
        abort_if($this->pending, 409, 'Yêu cầu trước chưa có kết quả xác định.');
        $this->resetValidation();
        $this->failure = '';
        $this->result = [];
        $this->confirmedInput = $this->input();
        $this->requestKey = (string) Str::uuid();
    }

    public function cancelReview(): void
    {
        $this->assertReadAccess();
        abort_if($this->pending, 409, 'Không bỏ yêu cầu đang chờ kết quả.');
        $this->confirmedInput = [];
        $this->requestKey = '';
    }

    public function post(): void
    {
        $this->assertReadAccess();
        abort_if($this->confirmedInput === [] || $this->requestKey === '', 422, 'Kiểm tra nội dung trước khi xác nhận.');
        $this->failure = '';
        $this->resetValidation();
        $this->assertSite();
        $this->pending = true;
        try {
            // The locked resource/form site and immutable reviewed payload own
            // every retry; the action rechecks current rights and idempotency.
            $this->result = $this->execute($this->requestKey, $this->confirmedInput);
            $this->pending = false;
            $this->confirmedInput = [];
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());
            $this->pending = false;
            $this->confirmedInput = [];
        } catch (DomainError $e) {
            $this->failure = $e->getMessage();
            if ($e->httpStatus < 500 && ! $e instanceof RequestInProgress
                && ! in_array($e->errorCode, ['REQUEST_RESULT_NOT_FOUND', 'REQUEST_KEY_CONFLICT'], true)) {
                $this->pending = false;
                $this->confirmedInput = [];
            }
        } catch (AuthorizationException $e) {
            $this->failure = $e->getMessage();
            // Rights may change while a committed response is being lost. Keep
            // the exact request until current-authorized lookup/replay resolves it.
            $this->pending = true;
        } catch (Throwable $e) {
            report($e);
            $this->failure = 'Chưa rõ kết quả. Thử lại đúng yêu cầu đã giữ; không tạo yêu cầu mới.';
        }
    }

    /** Always read-only, including after a lost response. */
    public function lookupResult(): void
    {
        $this->assertReadAccess();
        abort_if($this->confirmedInput === [] || $this->requestKey === '', 422, 'Chưa có yêu cầu để tra kết quả.');
        $this->pending = true;
        $this->failure = '';
        try {
            $this->result = app(RequestResultLookup::class)->handle(auth()->user(), ['operation' => $this->operation(),
                'request_key' => $this->requestKey, 'site_id' => $this->siteId]);
            $this->pending = false;
            $this->confirmedInput = [];
        } catch (DomainError|AuthorizationException $error) {
            $this->failure = $error->getMessage();
        } catch (Throwable $error) {
            report($error);
            $this->failure = 'Chưa tra được kết quả. Nội dung và mã yêu cầu vẫn được giữ.';
        }
    }
}
