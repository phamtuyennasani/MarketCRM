<?php

namespace App\Livewire\Inventory\Opening;

use App\Livewire\Shifts\HandlesCommandFailure;
use App\Modules\Inventory\Actions\PostOpeningBalance;
use App\Modules\Inventory\Queries\OpeningQuery;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Show extends Component
{
    use HandlesCommandFailure;

    #[Locked]
    public string $openingId;

    #[Locked]
    public string $requestKey = '';

    #[Locked]
    public int $expectedVersion = 0;

    public bool $confirmOpen = false;

    public function mount(string $opening): void
    {
        $this->openingId = $opening;
        app(OpeningQuery::class)->show(auth()->user(), $opening);
    }

    public function preparePost(): void
    {
        $entry = app(OpeningQuery::class)->show(auth()->user(), $this->openingId);
        abort_unless($entry['permissions']['post'], 403);
        if ($this->confirmOpen) {
            return;
        }
        $this->expectedVersion = $entry['version'];
        $this->requestKey = (string) Str::uuid();
        $this->confirmOpen = true;
    }

    public function post(): void
    {
        $this->submitCommand(function (): void {
            app(PostOpeningBalance::class)->handle(auth()->user(), $this->requestKey, ['opening_balance_id' => $this->openingId, 'version' => $this->expectedVersion]);
            $this->notice = 'Đã chốt tồn đầu và chuyển điểm sang Sẵn sàng vận hành.';
            $this->confirmOpen = false;
        });
    }

    public function render(): View
    {
        return view('livewire.inventory.opening.show', ['entry' => app(OpeningQuery::class)->show(auth()->user(), $this->openingId)])->layout('layouts::app');
    }
}
