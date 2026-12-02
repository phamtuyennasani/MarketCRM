<?php

namespace App\Livewire\Shifts\Periods;

use App\Livewire\Shifts\HandlesCommandFailure;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use App\Modules\Shifts\PeriodPolicy;
use App\Modules\Shifts\PeriodQuery;
use App\Modules\Shifts\PeriodResource;
use App\Support\Clock\BusinessCalendar;
use Carbon\CarbonImmutable;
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
        app(PeriodPolicy::class)->authorizeList(auth()->user());
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function create(): void
    {
        app(PeriodPolicy::class)->authorizeManage(auth()->user());
        if ($this->formOpen) {
            return;
        }
        $date = app(BusinessCalendar::class)->today();
        $this->form = ['start_date' => $date, 'end_date' => CarbonImmutable::parse($date)->addDay()->format('Y-m-d')];
        $this->requestKey = (string) Str::uuid();
        $this->resetValidation();
        $this->failure = '';
        $this->formOpen = true;
    }

    public function updatedFormStartDate(): void
    {
        if (is_string($this->form['start_date'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $this->form['start_date'])) {
            try {
                $this->form['end_date'] = CarbonImmutable::createFromFormat('!Y-m-d', $this->form['start_date'])->addDay()->format('Y-m-d');
            } catch (\Throwable) {
                // Validation reports an invalid typed date at submission.
            }
        }
    }

    public function save(): void
    {
        $this->submitCommand(function (): void {
            app(CreateBusinessPeriod::class)->handle(auth()->user(), $this->requestKey, $this->form);
            $this->notice = 'Đã tạo kỳ nháp. Chọn kỳ để kiểm tra và kích hoạt.';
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
        $policy = app(PeriodPolicy::class);
        $query = app(PeriodQuery::class);
        $rows = $query->builder(auth()->user(), $query->filters(['status' => $this->status ?: null]))->paginate(15);
        $resource = app(PeriodResource::class);

        return view('livewire.shifts.periods.index', ['records' => $rows, 'entries' => $rows->getCollection()->map(fn ($period) => $resource->make(auth()->user(), $period))->keyBy('id'), 'canManage' => $policy->manages(auth()->user())])->layout('layouts::app');
    }
}
