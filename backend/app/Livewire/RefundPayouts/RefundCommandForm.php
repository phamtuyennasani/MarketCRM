<?php

namespace App\Livewire\RefundPayouts;

use App\Livewire\Payments\FinancialCommandForm;
use App\Models\Customer;
use App\Models\Shift;
use App\Modules\Identity\Access;
use App\Support\Errors\DomainError;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Throwable;

/** Keeps the existing financial transport state machine; preview contains only the public presentation DTO. */
abstract class RefundCommandForm extends FinancialCommandForm
{
    /** @var array<string,mixed> */
    #[Locked]
    public array $preview = [];

    #[Locked]
    public ?string $expectedShiftId = null;

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    abstract protected function previewInput(array $input): array;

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
            $this->failure = 'Chưa đối chiếu được nguồn. Giữ nội dung để kiểm tra lại.';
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

    protected function openShiftId(): ?string
    {
        return Shift::query()->where('site_id', $this->siteId)->where('status', 'OPEN')
            ->where('operating_mode', 'STOCK_AND_CASH')->value('id');
    }

    /** @return array<string,array<string,mixed>> */
    protected function previewParties(): array
    {
        if (! app(Access::class)->allows(auth()->user(), 'customers.view', $this->siteId)) {
            return [];
        }
        $ids = array_unique(array_filter([$this->preview['account']['customer_id'] ?? null,
            $this->preview['recipient']['customer_id'] ?? null,
            $this->preview['physical_confirmation']['recipient']['customer_id'] ?? null]));

        return Customer::query()->whereIn('id', $ids)->get(['id', 'code', 'name'])->keyBy('id')->map->only(['code', 'name'])->all();
    }
}
