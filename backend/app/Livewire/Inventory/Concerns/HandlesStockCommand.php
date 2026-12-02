<?php

namespace App\Livewire\Inventory\Concerns;

use App\Support\Commands\RequestResultLookup;
use App\Support\Errors\DomainError;
use App\Support\Errors\RequestInProgress;
use Closure;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Throwable;

trait HandlesStockCommand
{
    #[Locked]
    public string $requestKey = '';

    #[Locked]
    public string $commandOperation = '';

    #[Locked]
    public bool $pending = false;

    /** @var array<string, mixed> */
    #[Locked]
    public array $lastInput = [];

    public string $notice = '';

    public string $failure = '';

    /** @param array<string, mixed> $input
     * @param  Closure(array<string, mixed>): array<string, mixed>  $command
     */
    protected function runStockCommand(string $operation, array $input, Closure $command): void
    {
        abort_if($this->pending && $this->commandOperation !== $operation, 409, 'Cần xác định kết quả trước khi làm thao tác khác.');
        if (! $this->pending) {
            $this->commandOperation = $operation;
            $this->lastInput = $input;
        }
        $this->pending = true;
        $this->failure = '';
        $this->notice = '';
        $this->resetValidation();
        try {
            $this->acceptStockResult($command($this->lastInput));
        } catch (ValidationException $exception) {
            $this->resolveStockCommand();
            foreach ($exception->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $this->addError('form.'.$field, $message);
                }
            }
        } catch (DomainError $exception) {
            if (! ($exception instanceof RequestInProgress) && $exception->errorCode !== 'REQUEST_KEY_CONFLICT') {
                $this->resolveStockCommand();
            }
            $this->failure = $exception->getMessage();
        } catch (Throwable $exception) {
            report($exception);
            $this->failure = 'Chưa xác định được kết quả. Giữ nguyên nội dung để tra kết quả hoặc thử lại cùng yêu cầu.';
        }
    }

    public function lookupResult(): void
    {
        abort_if($this->commandOperation === '', 422, 'Chưa có yêu cầu để tra kết quả.');
        if ($this->lastInput === []) {
            $this->lastInput = $this->stockCommandInput();
        }
        $this->pending = true;
        $this->failure = '';
        try {
            $this->acceptStockResult(app(RequestResultLookup::class)->handle(auth()->user(), [
                'operation' => $this->commandOperation, 'request_key' => $this->requestKey, 'site_id' => $this->siteId,
            ]));
        } catch (DomainError $exception) {
            $this->failure = $exception->errorCode === 'REQUEST_RESULT_NOT_FOUND' ? 'Chưa tìm thấy kết quả. Giữ nguyên yêu cầu và thử lại cùng nội dung.' : $exception->getMessage();
        } catch (Throwable $exception) {
            report($exception);
            $this->failure = 'Chưa tra được kết quả. Nội dung và mã yêu cầu vẫn được giữ.';
        }
    }

    protected function resolveStockCommand(): void
    {
        $this->pending = false;
        $this->lastInput = [];
        $this->requestKey = (string) Str::uuid();
        $this->dispatch('crm-command-resolved', source: $this->getId());
    }

    protected function guardStockEditing(): void
    {
        abort_if($this->pending, 409, 'Cần xác định kết quả trước khi đổi nội dung.');
    }

    /** @param array<string, mixed> $result */
    abstract protected function acceptStockResult(array $result): void;

    /** @return array<string, mixed> */
    abstract protected function stockCommandInput(): array;
}
