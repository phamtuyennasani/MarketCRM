<?php

namespace App\Livewire\Shifts\Periods;

use App\Livewire\Shifts\HandlesCommandFailure;
use App\Models\BusinessPeriod;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CancelBusinessPeriod;
use App\Modules\Shifts\Actions\CloseBusinessPeriod;
use App\Modules\Shifts\Actions\SkipPeriodSite;
use App\Modules\Shifts\PeriodPolicy;
use App\Modules\Shifts\PeriodResource;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Show extends Component
{
    use HandlesCommandFailure;

    #[Locked]
    public string $periodId;

    #[Locked]
    public string $operation = '';

    #[Locked]
    public string $requestKey = '';

    #[Locked]
    public int $expectedVersion = 0;

    #[Locked]
    public ?string $siteId = null;

    /** @var array<string, mixed> */
    public array $form = ['reason' => ''];

    public function mount(string $period): void
    {
        $record = BusinessPeriod::query()->findOrFail($period);
        app(PeriodPolicy::class)->authorizeView(auth()->user(), $record);
        $this->periodId = $record->id;
    }

    public function prepare(string $operation, ?string $siteId = null): void
    {
        app(PeriodPolicy::class)->authorizeManage(auth()->user());
        abort_unless(in_array($operation, ['activate', 'cancel', 'close', 'skip'], true), 404);
        if ($this->operation === $operation && $this->siteId === $siteId) {
            return;
        }
        $this->operation = $operation;
        $this->siteId = $siteId;
        $this->expectedVersion = BusinessPeriod::query()->findOrFail($this->periodId)->version;
        $this->requestKey = (string) Str::uuid();
        $this->form = ['reason' => ''];
        $this->resetValidation();
        $this->failure = '';
    }

    public function confirm(): void
    {
        app(PeriodPolicy::class)->authorizeManage(auth()->user());
        $this->submitCommand(function (): void {
            $data = ['business_period_id' => $this->periodId, 'version' => $this->expectedVersion];
            $actor = auth()->user();
            match ($this->operation) {
                'activate' => app(ActivateBusinessPeriod::class)->handle($actor, $this->requestKey, $data),
                'cancel' => app(CancelBusinessPeriod::class)->handle($actor, $this->requestKey, $data),
                'close' => app(CloseBusinessPeriod::class)->handle($actor, $this->requestKey, $data),
                'skip' => app(SkipPeriodSite::class)->handle($actor, $this->requestKey, [...$data, 'site_id' => $this->siteId, 'reason' => $this->form['reason'] ?? '']),
                default => abort(422),
            };
            $this->notice = 'Đã ghi nhận thao tác trên kỳ.';
            $this->operation = '';
            $this->requestKey = '';
        });
    }

    public function cancelForm(): void
    {
        $this->operation = '';
        $this->resetValidation();
    }

    public function render(): View
    {
        return view('livewire.shifts.periods.show', ['entry' => app(PeriodResource::class)->make(auth()->user(), BusinessPeriod::query()->findOrFail($this->periodId))])->layout('layouts::app');
    }
}
