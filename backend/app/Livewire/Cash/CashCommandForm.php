<?php

declare(strict_types=1);

namespace App\Livewire\Cash;

use App\Livewire\Payments\FinancialCommandForm;
use App\Modules\Payments\PaymentRuntime;
use App\Support\Errors\DomainError;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Throwable;

/** Uses the existing same-key transport state while allowing a scoped recipient-only read policy. */
abstract class CashCommandForm extends FinancialCommandForm
{
    /** @var array<string,mixed> */
    #[Locked]
    public array $preview = [];

    /** The concrete query must authorize the current actor before proving private financial sources.
     * @return array<string,mixed>
     */
    abstract protected function readContext(): array;

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    abstract protected function previewInput(array $input): array;

    protected function assertReadAccess(): void
    {
        app(PaymentRuntime::class)->assertFull();
        $this->readContext();
    }

    public function updated(string $property): void
    {
        parent::updated($property);
        if (str_starts_with($property, 'form.')) {
            $this->preview = [];
        }
    }

    public function review(): void
    {
        $this->assertReadAccess();
        $this->assertSite();
        abort_if($this->pending, 409, 'Tra kết quả yêu cầu đang chờ trước khi đối chiếu lại.');
        $this->resetValidation();
        $this->failure = '';
        $this->confirmedInput = $this->result = $this->preview = [];
        $this->requestKey = '';
        try {
            $input = $this->input();
            $this->preview = $this->previewInput($input);
            $this->confirmedInput = [...$input, ...(isset($this->preview['preview_token']) ? ['preview_token' => $this->preview['preview_token']] : [])];
            $this->requestKey = (string) Str::uuid();
        } catch (ValidationException $error) {
            $this->setErrorBag($error->validator->errors());
        } catch (DomainError|AuthorizationException $error) {
            $this->failure = $error->getMessage();
        } catch (Throwable $error) {
            report($error);
            $this->failure = 'Chưa đối chiếu được chứng từ. Nội dung được giữ để kiểm tra lại.';
        }
    }

    public function cancelReview(): void
    {
        parent::cancelReview();
        $this->preview = [];
    }

    public function post(): void
    {
        parent::post();
        if (! $this->pending && $this->confirmedInput === []) {
            $this->preview = [];
        }
    }

    public function lookupResult(): void
    {
        parent::lookupResult();
        if (! $this->pending && $this->result !== []) {
            $this->preview = [];
        }
    }
}
