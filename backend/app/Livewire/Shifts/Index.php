<?php

namespace App\Livewire\Shifts;

use App\Livewire\Payments\FinancialCommandForm;
use App\Models\BusinessPeriod;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Payments\Contracts\ShiftCashOpening;
use App\Modules\Shifts\Actions\OpenShift;
use App\Modules\Shifts\ShiftOpeningQuery;
use App\Modules\Shifts\ShiftPolicy;
use App\Modules\Shifts\ShiftQuery;
use App\Modules\Shifts\ShiftResource;
use App\Support\Http\FormSiteSelection;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

class Index extends FinancialCommandForm
{
    use WithPagination;

    #[Url(as: 'site_id', except: '')]
    public string $filterSiteId = '';

    public string $status = '';

    public bool $formOpen = false;

    public string $notice = '';

    /** @var array<string, mixed> */
    #[Locked]
    public array $openingContext = [];

    public function mount(): void
    {
        app(ShiftPolicy::class)->authorizeList(auth()->user());
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function openForm(): void
    {
        if ($this->formOpen) {
            return;
        }
        $openingSites = FormSiteSelection::sites(auth()->user(), ['shifts.open']);
        abort_if($openingSites->isEmpty(), 403);
        $siteId = FormSiteSelection::resolve($openingSites, $openingSites->contains('id', $this->filterSiteId) ? $this->filterSiteId : '');
        $this->form = ['site_id' => $siteId, 'business_period_id' => BusinessPeriod::query()->where('status', 'ACTIVE')->value('id') ?? '', 'responsible_user_id' => auth()->id()];
        $this->siteId = $this->form['site_id'];
        $this->openingContext = $this->siteId !== '' ? app(ShiftOpeningQuery::class)->read(auth()->user(), ['site_id' => $this->siteId]) : [];
        $this->form['opening_amount'] = '0';
        $this->form['cash_source_ids'] = [];
        $this->requestKey = (string) Str::uuid();
        $this->confirmedInput = $this->result = [];
        $this->resetValidation();
        $this->failure = '';
        $this->formOpen = true;
    }

    public function save(): void
    {
        // Retain the original one-step CRM method for existing callers. The
        // rendered form uses review/post, with the same frozen payload contract.
        if ($this->confirmedInput === []) {
            $this->assertReadAccess();
            $this->assertSite();
            $this->confirmedInput = $this->input();
        }
        $this->post();
    }

    protected function operation(): string
    {
        return 'shifts.open';
    }

    protected function assertReadAccess(): void
    {
        app(ShiftPolicy::class)->authorizeList(auth()->user());
        if ($this->siteId !== '') {
            app(ShiftPolicy::class)->authorizeSiteView(auth()->user(), $this->siteId);
        }
        if (isset($this->confirmedInput['opening'])) {
            app(Access::class)->authorize(auth()->user(), 'cash.view', $this->siteId);
        }
        if (($this->openingContext['permissions']['cash_view'] ?? false) && ($this->openingContext['cash_opening_required'] ?? false)) {
            app(Access::class)->authorize(auth()->user(), 'cash.view', $this->siteId);
        }
    }

    public function updated(string $property): void
    {
        parent::updated($property);
        if ($property === 'filterSiteId') {
            $this->resetPage();
        }
        if ($property === 'form.site_id') {
            $this->siteId = $this->form['site_id'];
            $this->openingContext = $this->siteId !== '' ? app(ShiftOpeningQuery::class)->read(auth()->user(), ['site_id' => $this->siteId]) : [];
            $this->form['opening_amount'] = '0';
            $this->form['cash_source_ids'] = [];
        }
    }

    protected function input(): array
    {
        if (array_diff(array_keys($this->form), ['site_id', 'business_period_id', 'responsible_user_id', 'opening_amount', 'cash_source_ids']) !== []) {
            throw ValidationException::withMessages(['form' => 'Biểu mẫu chứa trường không được hỗ trợ.']);
        }
        app(ShiftPolicy::class)->authorizeOpen(auth()->user(), $this->siteId);
        $this->openingContext = app(ShiftOpeningQuery::class)->read(auth()->user(), ['site_id' => $this->siteId]);
        if ($this->openingContext['mode'] === 'BLOCKED') {
            throw ValidationException::withMessages(['form.site_id' => match ($this->openingContext['blocked_reason']) {
                'SITE_NOT_READY' => 'Điểm chưa hoàn tất chốt tồn đầu hoặc chưa hoạt động.',
                'PAYMENTS_LEGACY_FROZEN' => 'Điểm đã khóa sổ cũ. Hoàn tất kích hoạt trước khi mở ca kho và tiền.',
                'PAYMENTS_NOT_ENABLED' => 'Môi trường chưa cho phép ghi tiền. Không thể mở lại ca chỉ kho.',
                default => 'Cấu hình chuyển sổ chưa hợp lệ. Cần đối chiếu trước khi mở ca.',
            }]);
        }
        $data = Validator::make($this->form, ['site_id' => ['required', 'uuid'], 'business_period_id' => ['required', 'uuid'], 'responsible_user_id' => ['nullable', 'uuid']])->validate();
        if ($this->openingContext['cash_opening_required']) {
            $data['opening'] = ['opening_amount' => $this->form['opening_amount'], 'cash_source_ids' => $this->form['cash_source_ids']];
        }

        return app(ShiftCashOpening::class)->canonicalInput(auth()->user(), $data);
    }

    protected function execute(string $key, array $input): array
    {
        return app(OpenShift::class)->handle(auth()->user(), $key, $input);
    }

    public function post(): void
    {
        parent::post();
        $this->finishOpen();
    }

    public function lookupResult(): void
    {
        parent::lookupResult();
        $this->finishOpen();
    }

    private function finishOpen(): void
    {
        if (isset($this->result['document_id'])) {
            $this->notice = 'Đã mở ca. Chế độ kho và tiền do máy chủ xác nhận.';
            $this->formOpen = false;
            $this->form = [];
            $this->resetPage();
        }
    }

    public function cancelForm(): void
    {
        abort_if($this->pending, 409, 'Chưa rõ kết quả. Giữ nguyên yêu cầu để tra lại.');
        $this->formOpen = false;
        $this->form = [];
        $this->confirmedInput = [];
        $this->resetValidation();
    }

    public function render(): View
    {
        $this->assertReadAccess();
        $actor = auth()->user();
        $access = app(Access::class);
        $sites = $access->sites($actor)->filter(fn ($site) => $access->allows($actor, 'shifts.open', $site->id));
        $query = app(ShiftQuery::class);
        $filterSites = $access->siteAccess($actor, activeOnly: false)->sitesWith(['shifts.view']);
        abort_if($this->filterSiteId !== '' && ! $filterSites->contains('id', $this->filterSiteId), 403);
        $rows = $query->builder($actor, $query->filters(['site_id' => $this->filterSiteId ?: null, 'status' => $this->status ?: null]))->paginate(20);
        $siteId = $this->form['site_id'] ?? null;
        $people = $this->formOpen && is_string($siteId) && $sites->contains('id', $siteId)
            ? User::query()->where('is_active', true)->whereHas('sites', fn ($query) => $query->whereKey($siteId))->orderBy('name')->get(['id', 'name']) : collect();

        return view('livewire.shifts.index', ['records' => $rows, 'entries' => $rows->getCollection()->map(fn ($shift) => ShiftResource::make($shift, $actor))->keyBy('id'), 'sites' => $sites, 'filterSites' => $filterSites, 'activePeriod' => BusinessPeriod::query()->where('status', 'ACTIVE')->first(), 'people' => $people])->layout('layouts::app');
    }
}
