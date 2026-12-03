<?php

namespace App\Livewire\Sales;

use App\Livewire\Shifts\HandlesCommandFailure;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Shift;
use App\Models\Site;
use App\Modules\Catalog\CatalogAccess;
use App\Modules\Catalog\CatalogKind;
use App\Modules\Catalog\SaveCatalogEntry;
use App\Modules\Identity\Access;
use App\Modules\Sales\Actions\PostSale;
use App\Modules\Sales\Actions\PreviewSale;
use App\Modules\Sales\SalesAccess;
use App\Support\Commands\RequestResultLookup;
use App\Support\Errors\DomainError;
use App\Support\Errors\RequestInProgress;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Throwable;

class Create extends Component
{
    use HandlesCommandFailure;

    #[Locked]
    public string $siteId = '';

    #[Locked]
    public ?string $expectedShiftId = null;

    #[Locked]
    public string $operatingMode = 'STOCK_ONLY';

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

    public bool $customerFormOpen = false;

    /** @var array<string, mixed> */
    public array $customerForm = [];

    #[Locked]
    public string $customerRequestKey = '';

    /** @var array<string, mixed> */
    #[Locked]
    public array $customerInput = [];

    /** @var list<array<string, mixed>> */
    #[Locked]
    public array $customerDuplicates = [];

    #[Locked]
    public bool $customerPending = false;

    public string $customerFailure = '';

    public function mount(): void
    {
        $selected = session('crm.site_id');
        $this->siteId = is_string($selected) ? $selected : '';
        $this->requestKey = (string) Str::uuid();
        $this->form = ['sale_kind' => 'RETAIL', 'customer_id' => '', 'code' => '', 'notes' => '', 'groups' => []];
        if ($this->siteId !== '') {
            app(Access::class)->authorize(auth()->user(), 'sales.create', $this->siteId);
            $this->expectedShiftId = $this->openShiftId();
        } else {
            abort_unless(app(Access::class)->sites(auth()->user())->contains(fn ($site) => app(Access::class)->allows(auth()->user(), 'sales.create', $site->id)), 403);
        }
        $this->addGroup();
    }

    public function updated(string $property): void
    {
        $this->guardEditing();
        if ($this->moneyMode() && in_array($property, ['form.customer_id', 'form.sale_kind'], true)
            && is_string($this->form['customer_id'] ?? null) && $this->form['customer_id'] !== '') {
            app(Access::class)->authorize(auth()->user(), 'customers.view', $this->siteId);
            $kind = Customer::query()->whereKey($this->form['customer_id'])->value('type');
            if (in_array($kind, ['RETAIL', 'WHOLESALE'], true)) {
                $this->form['sale_kind'] = $kind;
            }
        }
        if (str_starts_with($property, 'form.')) {
            $this->clearPreview();
        }
        if (str_starts_with($property, 'customerForm.') && $property !== 'customerForm.confirm_duplicate_phone') {
            $this->customerDuplicates = [];
            unset($this->customerForm['confirm_duplicate_phone']);
        }
    }

    public function addGroup(): void
    {
        $this->guardEditing();
        $this->form['groups'][] = ['product_id' => '', 'total_qty' => '', 'unit_price' => ''];
        $this->clearPreview();
    }

    public function removeGroup(int $index): void
    {
        $this->guardEditing();
        unset($this->form['groups'][$index]);
        $this->form['groups'] = array_values($this->form['groups']);
        $this->clearPreview();
    }

    public function refreshShift(): void
    {
        $this->guardEditing();
        $this->expectedShiftId = $this->openShiftId();
        $this->clearPreview();
        $this->notice = 'Đã đọc lại ca tại điểm. Nội dung đơn vẫn được giữ; xem phân bổ trước khi xác nhận.';
    }

    public function viewAllocation(): void
    {
        $this->guardEditing();
        $this->clearPreview();
        $this->submitCommand(function (): void {
            if (session('crm.site_id') !== $this->siteId) {
                throw new DomainError('WORK_SITE_CHANGED', 'Điểm làm việc đã đổi. Chọn lại đúng điểm trước khi xem và xác nhận đơn đang giữ.');
            }
            $input = array_intersect_key($this->form, array_flip(['sale_kind', 'customer_id', 'code', 'notes', 'groups',
                ...($this->moneyMode() ? ['amount_tendered'] : [])]));
            foreach (['customer_id', 'code'] as $field) {
                if (($input[$field] ?? '') === '') {
                    $input[$field] = null;
                }
            }
            $input['site_id'] = $this->siteId;
            $input['expected_shift_id'] = $this->expectedShiftId;
            $result = app(PreviewSale::class)->handle(auth()->user(), $input);
            $this->preview = $result;
            $this->confirmedInput = [...$input, 'preview_token' => $result['preview_token']];
            $this->requestKey = (string) Str::uuid();
            $this->needsReview = false;
        });
    }

    public function postSale(): void
    {
        abort_unless($this->preview !== [] && $this->confirmedInput !== [], 422, 'Cần xem phân bổ trước khi xác nhận bán.');
        abort_if($this->needsReview, 409, 'Cần xem lại phân bổ mới trước khi xác nhận.');
        $wasPending = $this->pending;
        $this->pending = true;
        $this->failure = '';
        $this->resetValidation();
        try {
            if (session('crm.site_id') !== $this->siteId && ! $wasPending) {
                throw new DomainError('WORK_SITE_CHANGED', 'Điểm làm việc đã đổi. Nội dung vẫn được giữ; chọn lại đúng điểm trước khi xác nhận.');
            }
            $result = session('crm.site_id') === $this->siteId
                ? app(PostSale::class)->handle(auth()->user(), $this->requestKey, $this->confirmedInput)
                : app(RequestResultLookup::class)->handle(auth()->user(), ['operation' => 'sales.post', 'request_key' => $this->requestKey, 'site_id' => $this->siteId]);
            $this->redirectRoute('crm.sales.show', ['sale' => $result['document_id']], navigate: true);
        } catch (ValidationException $exception) {
            $this->resolvePending();
            foreach ($exception->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $this->addError('form.'.$field, $message);
                }
            }
        } catch (DomainError $exception) {
            $this->pending = $exception instanceof RequestInProgress
                || in_array($exception->errorCode, ['REQUEST_KEY_CONFLICT', 'REQUEST_RESULT_NOT_FOUND'], true);
            if (! $this->pending) {
                $this->resolvePending();
                $this->needsReview = true;
            }
            $this->failure = $exception->getMessage();
        } catch (Throwable $exception) {
            report($exception);
            $this->failure = 'Chưa xác định được kết quả bán. Giữ nguyên đơn để tra kết quả hoặc thử lại cùng yêu cầu.';
        }
    }

    public function lookupResult(): void
    {
        abort_if($this->confirmedInput === [], 422, 'Chưa có nội dung xác nhận để tra kết quả.');
        $this->pending = true;
        $this->failure = '';
        try {
            $result = app(RequestResultLookup::class)->handle(auth()->user(), ['operation' => 'sales.post', 'request_key' => $this->requestKey, 'site_id' => $this->siteId]);
            $this->redirectRoute('crm.sales.show', ['sale' => $result['document_id']], navigate: true);
        } catch (DomainError $exception) {
            $this->failure = $exception->errorCode === 'REQUEST_RESULT_NOT_FOUND' ? 'Chưa tìm thấy kết quả đơn bán. Giữ nguyên yêu cầu và thử lại cùng nội dung.' : $exception->getMessage();
        } catch (Throwable $exception) {
            report($exception);
            $this->failure = 'Chưa tra được kết quả. Nội dung đơn và mã yêu cầu vẫn được giữ.';
        }
    }

    public function openCustomerForm(): void
    {
        $this->guardEditing();
        $this->authorizeCustomerCreate();
        if ($this->customerFormOpen) {
            return;
        }
        $this->customerFormOpen = true;
        $this->customerRequestKey = (string) Str::uuid();
        $this->customerInput = [];
        $this->customerForm = ['code' => 'KH-'.strtoupper(substr((string) Str::uuid(), -12)), 'name' => '', 'phone' => '', 'address' => '', 'type' => $this->form['sale_kind'] ?? 'RETAIL'];
        $this->customerDuplicates = [];
        $this->customerFailure = '';
    }

    public function closeCustomerForm(): void
    {
        $this->guardEditing();
        $this->customerFormOpen = false;
        $this->customerDuplicates = [];
    }

    public function saveCustomer(): void
    {
        abort_if($this->pending, 409, 'Cần tra kết quả bán trước.');
        abort_unless($this->customerFormOpen, 422);
        app(Access::class)->authorize(auth()->user(), 'customers.view', $this->siteId);
        if (! $this->customerPending) {
            $this->customerInput = array_intersect_key($this->customerForm, array_flip(['code', 'name', 'phone', 'address', 'type', 'confirm_duplicate_phone']));
            $this->customerInput['is_active'] = true;
        }
        $this->customerPending = true;
        $this->customerFailure = '';
        $this->resetValidation();
        try {
            $result = app(SaveCatalogEntry::class)->handle(auth()->user(), CatalogKind::Customers, $this->customerInput, $this->customerRequestKey, null, $this->siteId);
            $this->customerPending = false;
            $this->dispatch('crm-customer-resolved', source: $this->getId());
            $this->form['customer_id'] = $result['document_id'];
            if ($this->moneyMode() && in_array($this->customerInput['type'] ?? null, ['RETAIL', 'WHOLESALE'], true)) {
                $this->form['sale_kind'] = $this->customerInput['type'];
            }
            $this->customerFormOpen = false;
            $this->clearPreview();
            $this->notice = 'Đã tạo và chọn khách hàng. Nội dung sản phẩm vẫn được giữ.';
        } catch (ValidationException $exception) {
            $this->customerPending = false;
            $this->dispatch('crm-customer-resolved', source: $this->getId());
            foreach ($exception->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $this->addError('customerForm.'.$field, $message);
                }
            }
        } catch (DomainError $exception) {
            $this->customerPending = $exception instanceof RequestInProgress || $exception->errorCode === 'REQUEST_KEY_CONFLICT';
            if (! $this->customerPending) {
                $this->dispatch('crm-customer-resolved', source: $this->getId());
            }
            $this->customerDuplicates = $exception->errorCode === 'CUSTOMER_PHONE_DUPLICATE' ? ($exception->details['duplicates'] ?? []) : [];
            $this->customerFailure = $exception->getMessage();
        } catch (Throwable $exception) {
            report($exception);
            $this->customerFailure = 'Chưa xác định được kết quả tạo khách. Giữ nguyên nội dung và thử lại cùng yêu cầu.';
        }
    }

    public function confirmDuplicateCustomer(): void
    {
        $this->guardEditing();
        abort_if($this->customerDuplicates === [], 422);
        $this->customerForm['confirm_duplicate_phone'] = true;
        $this->saveCustomer();
    }

    private function guardEditing(): void
    {
        abort_if($this->pending || $this->customerPending, 409, 'Cần xác định kết quả yêu cầu trước khi thay đổi nội dung.');
    }

    private function clearPreview(): void
    {
        $this->preview = [];
        $this->confirmedInput = [];
        $this->needsReview = false;
    }

    private function resolvePending(): void
    {
        $this->pending = false;
        $this->dispatch('crm-command-resolved', source: $this->getId());
    }

    private function openShiftId(): ?string
    {
        $shift = Shift::query()->where('site_id', $this->siteId)->where('status', 'OPEN')->first(['id', 'operating_mode']);
        $this->operatingMode = $shift?->operating_mode ?? 'STOCK_ONLY';
        if ($this->moneyMode() && ! array_key_exists('amount_tendered', $this->form)) {
            $this->form['amount_tendered'] = '';
        }

        return $shift?->id;
    }

    private function moneyMode(): bool
    {
        return config('crm.schema_profile') === 'full' && $this->operatingMode === 'STOCK_AND_CASH';
    }

    private function authorizeCustomerCreate(): void
    {
        app(Access::class)->authorize(auth()->user(), 'customers.view', $this->siteId);
        abort_unless(app(CatalogAccess::class)->canCreate(auth()->user(), CatalogKind::Customers, $this->siteId), 403);
    }

    public function render(): View
    {
        $actor = auth()->user();
        $access = app(Access::class);
        $site = $this->siteId !== '' ? Site::query()->whereKey($this->siteId)->firstOrFail() : null;
        if ($site) {
            if ($this->moneyMode()) {
                $access->authorize($actor, 'payments.view', $site->id);
            }
            if ($this->pending) {
                app(SalesAccess::class)->site($actor, $site->id);
            } else {
                $access->authorize($actor, 'sales.create', $site->id);
            }
        }
        $canViewCustomers = $site && $access->allows($actor, 'customers.view', $site->id);
        $canCreateCustomers = $canViewCustomers && app(CatalogAccess::class)->canCreate($actor, CatalogKind::Customers, $site->id);
        $selectedCustomer = $this->form['customer_id'] ?? '';
        if (! $this->pending && $selectedCustomer !== '' && ! $canViewCustomers) {
            abort(403, 'Bạn không còn quyền đọc khách hàng đã chọn.');
        }
        $customers = $canViewCustomers ? Customer::query()->where(fn ($query) => $query->where('is_active', true)->when(is_string($selectedCustomer) && $selectedCustomer !== '', fn ($query) => $query->orWhere('id', $selectedCustomer)))->orderBy('name')->get(['id', 'code', 'name', 'type', 'is_active']) : collect();
        $products = $site ? Product::query()->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']) : collect();
        $shift = $site ? Shift::query()->with('period')->where('site_id', $site->id)->whereIn('status', ['OPEN', 'COUNTING'])->first() : null;

        return view('livewire.sales.create', ['selectedSite' => $site, 'currentShift' => $shift, 'customers' => $customers, 'products' => $products,
            'canViewCustomers' => $canViewCustomers, 'canCreateCustomers' => $canCreateCustomers, 'moneyMode' => $this->moneyMode()])->layout('layouts::app');
    }
}
