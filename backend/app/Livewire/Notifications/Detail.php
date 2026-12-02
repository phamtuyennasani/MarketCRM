<?php

namespace App\Livewire\Notifications;

use App\Modules\Notifications\NotificationInboxService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Detail extends Component
{
    use AuthorizesNotifications;

    #[Locked]
    public string $notification;

    public function mount(string $notification): void
    {
        $this->authorizeNotifications();
        $this->notification = $notification;
        app(NotificationInboxService::class)->readOne(auth()->user(), $notification);
    }

    public function render(): View
    {
        $this->authorizeNotifications();

        return view('livewire.notifications.detail', [
            'entry' => app(NotificationInboxService::class)->detail(auth()->user(), $this->notification),
        ])->layout('layouts::app');
    }
}
