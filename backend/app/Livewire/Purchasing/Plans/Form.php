<?php

namespace App\Livewire\Purchasing\Plans;

use App\Livewire\Shifts\HandlesCommandFailure;
use App\Models\Product;
use App\Models\Site;
use App\Models\Supplier;
use App\Modules\Identity\Access;
use App\Modules\Purchasing\PurchasePlanCommands;
use App\Modules\Purchasing\PurchasingAccess;
use App\Modules\Purchasing\Queries\PurchasePlanQuery;
use App\Support\Clock\BusinessCalendar;
use App\Support\Commands\RequestResultLookup;
use App\Support\Errors\DomainError;
use App\Support\Errors\RequestInProgress;
use App\Support\Http\FormSiteSelection;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Throwable;

class Form extends Component
{
    use HandlesCommandFailure;

    #[Locked]
    public ?string $planId = null;

    #[Locked]
    public string $siteId = '';

    #[Locked]
    public string $requestKey = '';

    #[Locked]
    public ?int $expectedVersion = null;

    /** @var array<string, mixed> */
    public array $form = [];

    #[Locked]
    public bool $pending = false;

    /** @var array<string, mixed> */
    #[Locked]
    public array $lastInput = [];

    public function mount(?string $plan = null): void
    {
        $this->requestKey = (string) Str::uuid();
        $this->planId = $plan;
        if ($plan !== null) {
            $entry = app(PurchasePlanQuery::class)->show(auth()->user(), $plan);
            abort_unless($entry['permissions']['edit'], 403, 'Phiếu chỉ được sửa khi còn nháp và có quyền đọc thông tin đang lưu.');
            $this->siteId = $entry['site_id'];
            $this->expectedVersion = $entry['version'];
            $this->form = array_intersect_key($entry, array_flip(['code', 'supplier_id', 'expected_date', 'notes']));
            $this->form['lines'] = [];
            foreach ($entry['lines'] as $line) {
                $this->form['lines'][] = array_intersect_key($line, array_flip(['product_id', 'planned_qty', 'expected_date', 'optional_expected_cost', 'proposed_sale_price', 'notes']));
            }
        } else {
            $creationSites = FormSiteSelection::sites(auth()->user(), ['purchase-plans.manage', 'suppliers.view']);
            abort_if($creationSites->isEmpty(), 403);
            $this->siteId = FormSiteSelection::resolve($creationSites);
            $this->form = ['code' => 'DK-'.strtoupper(substr((string) Str::uuid(), -12)), 'supplier_id' => '', 'expected_date' => app(BusinessCalendar::class)->today(), 'notes' => '', 'lines' => []];
            if ($this->siteId !== '') {
                $this->authorizeEditing();
            } else {
                abort_unless(app(Access::class)->sites(auth()->user())->contains(fn ($site) => app(Access::class)->allows(auth()->user(), 'purchase-plans.manage', $site->id) && app(Access::class)->allows(auth()->user(), 'suppliers.view', $site->id)), 403);
            }
            $this->addLine();
        }
    }

    public function addLine(): void
    {
        abort_if($this->pending, 409, 'Cần tra kết quả trước khi sửa phiếu.');
        $this->form['lines'][] = ['product_id' => '', 'planned_qty' => '', 'expected_date' => $this->form['expected_date'] ?? '', 'optional_expected_cost' => null, 'proposed_sale_price' => null, 'notes' => ''];
    }

    public function removeLine(int $index): void
    {
        abort_if($this->pending, 409, 'Cần tra kết quả trước khi sửa phiếu.');
        unset($this->form['lines'][$index]);
        $this->form['lines'] = array_values($this->form['lines']);
    }

    public function save(): void
    {
        if (! $this->pending) {
            $input = array_intersect_key($this->form, array_flip(['code', 'supplier_id', 'expected_date', 'notes', 'lines']));
            $input['site_id'] = $this->siteId;
            if ($this->expectedVersion !== null) {
                $input['version'] = $this->expectedVersion;
            }
            $this->lastInput = $input;
        }
        $this->pending = true;
        $this->resetValidation();
        $this->failure = '';
        try {
            $result = app(PurchasePlanCommands::class)->save(auth()->user(), $this->requestKey, $this->lastInput, $this->planId);
            $this->redirectRoute('crm.purchase-plans.show', ['plan' => $result['document_id']], navigate: true);
        } catch (ValidationException $exception) {
            $this->pending = false;
            $this->dispatch('crm-command-resolved', source: $this->getId());
            foreach ($exception->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $this->addError('form.'.$field, $message);
                }
            }
        } catch (DomainError $exception) {
            $this->pending = $exception instanceof RequestInProgress || $exception->errorCode === 'REQUEST_KEY_CONFLICT';
            if (! $this->pending) {
                $this->dispatch('crm-command-resolved', source: $this->getId());
            }
            $this->failure = $exception->getMessage();
        } catch (Throwable $exception) {
            report($exception);
            $this->failure = 'Chưa xác định được kết quả lưu. Giữ nguyên nội dung để tra kết quả hoặc thử lại cùng yêu cầu.';
        }
    }

    public function lookupResult(): void
    {
        // A lost first response may leave the browser without lastInput. Its form
        // remains locked, so capture that same request before lookup or retry.
        if ($this->lastInput === []) {
            $this->lastInput = array_intersect_key($this->form, array_flip(['code', 'supplier_id', 'expected_date', 'notes', 'lines']));
            $this->lastInput['site_id'] = $this->siteId;
            if ($this->expectedVersion !== null) {
                $this->lastInput['version'] = $this->expectedVersion;
            }
        }
        $this->pending = true;
        $this->failure = '';
        try {
            $result = app(RequestResultLookup::class)->handle(auth()->user(), ['operation' => 'purchasing.purchase-plan.save', 'request_key' => $this->requestKey, 'site_id' => $this->siteId]);
            $this->redirectRoute('crm.purchase-plans.show', ['plan' => $result['document_id']], navigate: true);
        } catch (DomainError $exception) {
            $this->failure = $exception->errorCode === 'REQUEST_RESULT_NOT_FOUND' ? 'Chưa tìm thấy kết quả lưu. Tiếp tục giữ nguyên yêu cầu và thử lại cùng nội dung.' : $exception->getMessage();
        } catch (Throwable $exception) {
            report($exception);
            $this->failure = 'Chưa tra được kết quả. Nội dung và mã yêu cầu vẫn được giữ.';
        }
    }

    public function reloadForReview(): void
    {
        abort_if($this->pending, 409, 'Cần xác định kết quả cũ trước khi đọc lại.');
        if ($this->planId !== null) {
            $this->mount($this->planId);
        } else {
            $this->requestKey = (string) Str::uuid();
        }
        $this->lastInput = [];
        $this->resetValidation();
        $this->failure = '';
        $this->notice = 'Đã đọc lại phiếu. Kiểm tra nội dung trước khi lưu với mã yêu cầu mới.';
    }

    private function authorizeEditing(): void
    {
        $access = app(Access::class);
        $access->authorize(auth()->user(), 'purchase-plans.manage', $this->siteId);
        $access->authorize(auth()->user(), 'suppliers.view', $this->siteId);
    }

    public function render(): View
    {
        $actor = auth()->user();
        $access = app(Access::class);
        $creationSites = FormSiteSelection::sites($actor, ['purchase-plans.manage', 'suppliers.view']);
        abort_if($this->siteId === '' && $creationSites->isEmpty(), 403);
        if ($this->siteId !== '') {
            if ($this->pending) {
                app(PurchasingAccess::class)->planSite($actor, $this->siteId);
            } else {
                $this->authorizeEditing();
                if ($this->planId !== null) {
                    $entry = app(PurchasePlanQuery::class)->show($actor, $this->planId);
                    abort_unless($entry['permissions']['edit'], 403, 'Bạn không còn đủ quyền sửa thông tin đang lưu trong phiếu.');
                }
            }
        }
        $site = $this->siteId !== '' ? Site::query()->whereKey($this->siteId)->firstOrFail() : null;
        $supplierId = $this->form['supplier_id'] ?? null;
        $productIds = array_filter(array_column($this->form['lines'] ?? [], 'product_id'), is_string(...));
        $suppliers = $site && $access->allows($actor, 'suppliers.view', $site->id) ? Supplier::query()->where(fn ($query) => $query->where('is_active', true)->when(is_string($supplierId) && $supplierId !== '', fn ($query) => $query->orWhere('id', $supplierId)))->orderBy('name')->get(['id', 'code', 'name', 'is_active']) : collect();
        $products = $site ? Product::query()->where(fn ($query) => $query->where('is_active', true)->orWhereIn('id', $productIds))->orderBy('name')->get(['id', 'code', 'name', 'is_active']) : collect();

        return view('livewire.purchasing.plans.form', ['selectedSite' => $site, 'creationSites' => $creationSites, 'suppliers' => $suppliers, 'products' => $products,
            'canViewCosts' => $site && $access->allows($actor, 'costs.view', $site->id),
            'canManageCosts' => $site && $access->allows($actor, 'costs.view', $site->id) && $access->allows($actor, 'costs.manage', $site->id)])->layout('layouts::app');
    }
}
