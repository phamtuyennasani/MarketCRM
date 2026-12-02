<?php

namespace App\Livewire\Notifications;

use App\Modules\Identity\Access;
use App\Modules\Notifications\NotificationInboxService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Inbox extends Component
{
    use AuthorizesNotifications;

    public string $category = '';

    public string $siteId = '';

    public string $read = '';

    #[Locked]
    public ?string $cursor = null;

    #[Locked]
    public ?string $nextCursor = null;

    /** @var list<string|null> */
    #[Locked]
    public array $previousCursors = [];

    #[Locked]
    public int $throughSequence = 0;

    #[Locked]
    public string $watermark = '';

    public string $notice = '';

    public function updatedCategory(): void
    {
        $this->resetCursor();
    }

    public function updatedSiteId(): void
    {
        $this->resetCursor();
    }

    public function updatedRead(): void
    {
        $this->resetCursor();
    }

    private function resetCursor(): void
    {
        $this->cursor = null;
        $this->previousCursors = [];
    }

    public function next(): void
    {
        if ($this->nextCursor !== null) {
            $this->previousCursors[] = $this->cursor;
            $this->cursor = $this->nextCursor;
        }
    }

    public function previous(): void
    {
        if ($this->previousCursors !== []) {
            $this->cursor = array_pop($this->previousCursors);
        }
    }

    public function readOne(string $id): void
    {
        $this->authorizeNotifications();
        app(NotificationInboxService::class)->readOne(auth()->user(), $id);
        $this->notice = 'Đã đánh dấu đã đọc.';
    }

    public function readAll(): void
    {
        $this->authorizeNotifications();
        $count = app(NotificationInboxService::class)->readAll(auth()->user(), $this->throughSequence, $this->watermark);
        $this->notice = 'Đã đánh dấu '.$count.' thông báo. Thông báo mới hơn mốc đang xem vẫn chưa đọc.';
    }

    public function render(): View
    {
        $this->authorizeNotifications();
        $listing = app(NotificationInboxService::class)->listing(auth()->user(), array_filter([
            'category' => $this->category,
            'site_id' => $this->siteId,
            'read' => $this->read,
            'cursor' => $this->cursor,
        ], fn ($value) => $value !== '' && $value !== null));
        $this->nextCursor = $listing['next_cursor'];
        $this->throughSequence = $listing['through_sequence'];
        $this->watermark = $listing['watermark'];

        return view('livewire.notifications.inbox', [
            'listing' => $listing,
            'sites' => app(Access::class)->sites(auth()->user()),
        ])->layout('layouts::app');
    }
}
