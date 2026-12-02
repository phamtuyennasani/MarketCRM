<?php

namespace App\Livewire\Notifications;

use App\Modules\Notifications\NotificationPreferences;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class Preferences extends Component
{
    use AuthorizesNotifications;

    /** @var array<string, bool> */
    public array $preferences = [];

    public string $notice = '';

    public function mount(): void
    {
        $this->authorizeNotifications();
        $this->preferences = app(NotificationPreferences::class)->get(auth()->user());
    }

    public function save(): void
    {
        $this->authorizeNotifications();
        $this->resetValidation();
        try {
            $this->preferences = app(NotificationPreferences::class)->update(auth()->user(), $this->preferences);
            $this->notice = 'Đã lưu tùy chọn thông báo.';
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $this->addError('preferences.'.$field, $message);
                }
            }
        }
    }

    public function render(): View
    {
        $this->authorizeNotifications();

        return view('livewire.notifications.preferences')->layout('layouts::app');
    }
}
