<?php

namespace App\Livewire\Shifts;

use App\Models\BusinessPeriod;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Shifts\Actions\OpenShift;
use App\Modules\Shifts\ShiftPolicy;
use App\Modules\Shifts\ShiftQuery;
use App\Modules\Shifts\ShiftResource;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use HandlesCommandFailure, WithPagination;

    public string $status = '';

    public bool $formOpen = false;

    #[Locked]
    public string $requestKey = '';

    /** @var array<string, mixed> */
    public array $form = [];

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
        $this->form = ['site_id' => session('crm.site_id') ?? '', 'business_period_id' => BusinessPeriod::query()->where('status', 'ACTIVE')->value('id') ?? '', 'responsible_user_id' => auth()->id()];
        $this->requestKey = (string) Str::uuid();
        $this->resetValidation();
        $this->failure = '';
        $this->formOpen = true;
    }

    public function save(): void
    {
        $this->submitCommand(function (): void {
            app(OpenShift::class)->handle(auth()->user(), $this->requestKey, $this->form);
            $this->notice = 'Đã mở ca. Ca sử dụng kỳ và chế độ kho do máy chủ xác nhận.';
            $this->formOpen = false;
            $this->form = [];
            $this->requestKey = '';
            $this->resetPage();
        });
    }

    public function cancelForm(): void
    {
        $this->formOpen = false;
        $this->form = [];
        $this->resetValidation();
    }

    public function render(): View
    {
        $actor = auth()->user();
        $access = app(Access::class);
        $sites = $access->sites($actor)->filter(fn ($site) => $access->allows($actor, 'shifts.open', $site->id));
        $query = app(ShiftQuery::class);
        $rows = $query->builder($actor, $query->filters(['status' => $this->status ?: null]))->paginate(20);
        $siteId = $this->form['site_id'] ?? null;
        $people = $this->formOpen && is_string($siteId) && $sites->contains('id', $siteId)
            ? User::query()->where('is_active', true)->whereHas('sites', fn ($query) => $query->whereKey($siteId))->orderBy('name')->get(['id', 'name']) : collect();

        return view('livewire.shifts.index', ['records' => $rows, 'entries' => $rows->getCollection()->map(fn ($shift) => ShiftResource::make($shift))->keyBy('id'), 'sites' => $sites, 'activePeriod' => BusinessPeriod::query()->where('status', 'ACTIVE')->first(), 'people' => $people])->layout('layouts::app');
    }
}
