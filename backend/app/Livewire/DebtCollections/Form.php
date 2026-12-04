<?php

namespace App\Livewire\DebtCollections;

use App\Livewire\Concerns\RequiresFieldApp;
use App\Livewire\Payments\FinancialCommandForm;
use App\Models\Customer;
use App\Models\Shift;
use App\Models\Site;
use App\Modules\Identity\Access;
use App\Modules\Payments\Actions\CollectDebt;
use App\Modules\Payments\Actions\PreviewDebtCollection;
use App\Support\Errors\DomainError;
use App\Support\Http\FormSiteSelection;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Throwable;

class Form extends FinancialCommandForm
{
    use RequiresFieldApp;

    #[Locked]
    public ?string $expectedShiftId = null;

    /** @var array<string,mixed> */
    #[Locked]
    public array $preview = [];

    public string $customerSearch = '';

    public function mount(): void
    {
        $sites = FormSiteSelection::sites(auth()->user(), ['payments.view', 'payments.receive', 'customers.view']);
        abort_if($sites->isEmpty(), 403);
        $this->siteId = FormSiteSelection::resolve($sites);
        $this->assertReadAccess();
        $this->form = ['customer_id' => '', 'amount_tendered' => '', 'code' => '', 'notes' => ''];
        $this->expectedShiftId = $this->openShiftId();
    }

    public function updated(string $property): void
    {
        parent::updated($property);
        if (str_starts_with($property, 'form.')) {
            $this->preview = [];
        }
    }

    public function refreshShift(): void
    {
        $this->assertReadAccess();
        $this->assertSite();
        abort_if($this->pending, 409, 'Tra kết quả đang chờ trước khi đọc ca mới.');
        $this->expectedShiftId = $this->openShiftId();
        $this->confirmedInput = $this->preview = [];
    }

    public function review(): void
    {
        $this->assertReadAccess();
        $this->assertSite();
        abort_if($this->pending, 409, 'Giữ yêu cầu đang chờ để tra kết quả.');
        $this->failure = '';
        $this->confirmedInput = $this->result = $this->preview = [];
        $this->resetValidation();
        try {
            $input = $this->input();
            $this->preview = app(PreviewDebtCollection::class)->handle(auth()->user(), $input);
            if ($this->preview['can_post'] === true) {
                $this->confirmedInput = [...$input, 'preview_token' => $this->preview['preview_token']];
                $this->requestKey = (string) Str::uuid();
            } else {
                $this->requestKey = '';
            }
        } catch (ValidationException $error) {
            $this->setErrorBag($error->validator->errors());
        } catch (DomainError|AuthorizationException $error) {
            $this->failure = $error->getMessage();
        } catch (Throwable $error) {
            report($error);
            $this->failure = 'Chưa đọc được bản tính. Nội dung vẫn được giữ để thử lại.';
        }
    }

    public function post(): void
    {
        parent::post();
        $this->clearCollectedAmount();
    }

    public function lookupResult(): void
    {
        parent::lookupResult();
        $this->clearCollectedAmount();
    }

    private function clearCollectedAmount(): void
    {
        if ($this->result !== [] && ! $this->pending) {
            $this->preview = [];
            $this->form['amount_tendered'] = '';
        }
    }

    protected function operation(): string
    {
        return CollectDebt::OPERATION;
    }

    protected function input(): array
    {
        app(Access::class)->authorize(auth()->user(), 'payments.receive', $this->siteId);
        app(Access::class)->authorize(auth()->user(), 'customers.view', $this->siteId);
        if ($this->expectedShiftId === null) {
            throw new DomainError('SHIFT_NOT_OPEN', 'Điểm chưa có ca tiền đang mở. Nội dung thu nợ vẫn được giữ.');
        }

        return ['site_id' => $this->siteId, 'expected_shift_id' => $this->expectedShiftId,
            'customer_id' => $this->form['customer_id'] ?? '', 'amount_tendered' => $this->form['amount_tendered'] ?? '',
            'code' => ($this->form['code'] ?? '') === '' ? null : $this->form['code'], 'notes' => $this->form['notes'] ?? null];
    }

    protected function execute(string $key, array $input): array
    {
        return app(CollectDebt::class)->handle(auth()->user(), $key, $input);
    }

    private function openShiftId(): ?string
    {
        return Shift::query()->where('site_id', $this->siteId)->where('status', 'OPEN')
            ->where('operating_mode', 'STOCK_AND_CASH')->value('id');
    }

    public function render(): View
    {
        $this->assertReadAccess();
        $access = app(Access::class);
        $customerRead = $access->allows(auth()->user(), 'customers.view', $this->siteId);
        $customers = $customerRead ? Customer::query()->where('type', 'WHOLESALE')
            ->where(function ($query): void {
                $query->where(function ($search): void {
                    $term = '%'.str_replace(['=', '%', '_'], ['==', '=%', '=_'], $this->customerSearch).'%';
                    $search->whereRaw("name LIKE ? ESCAPE '='", [$term])->orWhereRaw("code LIKE ? ESCAPE '='", [$term])->orWhereRaw("phone LIKE ? ESCAPE '='", [$term]);
                });
                if (is_string($this->form['customer_id'] ?? null) && $this->form['customer_id'] !== '') {
                    $query->orWhere('id', $this->form['customer_id']);
                }
            })->orderBy('code')->limit(50)->get(['id', 'code', 'name', 'is_active']) : collect();
        if ($customerRead && is_string($this->form['customer_id'] ?? null) && $this->form['customer_id'] !== ''
            && ! $customers->contains('id', $this->form['customer_id'])) {
            $selected = Customer::query()->whereKey($this->form['customer_id'])->where('type', 'WHOLESALE')->first(['id', 'code', 'name', 'is_active']);
            if ($selected !== null) {
                $customers = $customers->take(49)->prepend($selected);
            }
        }

        return view('livewire.debt-collections.form', ['site' => $this->siteId === '' ? null : Site::query()->findOrFail($this->siteId), 'customers' => $customers,
            'creationSites' => FormSiteSelection::sites(auth()->user(), ['payments.view', 'payments.receive', 'customers.view']),
            'canReceive' => $customerRead && $access->allows(auth()->user(), 'payments.receive', $this->siteId)])->layout('layouts::app');
    }
}
