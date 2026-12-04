<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Queries;

use App\Models\NotificationAnnouncement;
use App\Models\NotificationDelivery;
use App\Models\NotificationEvent;
use App\Models\NotificationInbox;
use App\Models\Site;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Notifications\Sources\AnnouncementSourceResolver;
use App\Support\Http\PageParameters;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class AnnouncementQuery
{
    public function __construct(
        private Access $access,
        private AnnouncementSourceResolver $resolver,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array{data: list<array<string, mixed>>, total: int, filters: array<string, mixed>}
     */
    public function index(User $actor, array $input, PageParameters $page): array
    {
        $this->access->authorize($actor, 'identity.manage');
        $filtered = array_diff_key($input, array_flip(['page', 'per_page']));
        if (array_diff(array_keys($filtered), ['scope_type', 'site_id', 'search']) !== []) {
            throw ValidationException::withMessages(['filters' => 'Bộ lọc không được hỗ trợ.']);
        }
        $filters = Validator::make($filtered, [
            'scope_type' => ['nullable', 'string', Rule::in(['ALL_SITES', 'SELECTED_SITES', 'SELECTED_USERS'])],
            'site_id' => ['nullable', 'uuid'],
            'search' => ['nullable', 'string', 'max:100'],
        ])->validate();

        $query = NotificationAnnouncement::query()->with('creator');
        if (isset($filters['scope_type'])) {
            $query->where('scope_type', $filters['scope_type']);
        }
        if (isset($filters['site_id'])) {
            $query->whereJsonContains('site_ids', $filters['site_id']);
        }
        if (isset($filters['search']) && trim((string) $filters['search']) !== '') {
            $needle = '%'.str_replace(['=', '%', '_'], ['==', '=%', '=_'], trim((string) $filters['search'])).'%';
            $query->where(function ($q) use ($needle): void {
                $q->whereRaw("CONVERT(code USING utf8mb4) LIKE ? ESCAPE '='", [$needle])
                    ->orWhereRaw("title LIKE ? ESCAPE '='", [$needle]);
            });
        }

        $rows = $query->orderByDesc('created_at')->orderByDesc('id')->paginate($page->perPage, ['*'], 'page', $page->page);

        return [
            'data' => array_values($rows->getCollection()->map(fn (NotificationAnnouncement $row): array => $this->serialize($row, includeStats: true))->all()),
            'total' => $rows->total(),
            'filters' => [
                'scope_type' => $filters['scope_type'] ?? null,
                'site_id' => $filters['site_id'] ?? null,
                'search' => $filters['search'] ?? null,
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function show(User $actor, string $id): array
    {
        $announcement = NotificationAnnouncement::query()->with('creator')->findOrFail($id);
        $isAdmin = $this->access->allows($actor, 'identity.manage');
        if (! $isAdmin && ! $this->resolver->canView($actor, ['id' => $announcement->id, 'version' => $announcement->version], $announcement->site_ids)) {
            throw new AuthorizationException('Bạn không có quyền xem thông báo tổng này.');
        }

        return $this->serialize($announcement, includeStats: $isAdmin);
    }

    /** @return array<string, mixed> */
    private function serialize(NotificationAnnouncement $row, bool $includeStats): array
    {
        $sites = Site::query()->whereIn('id', $row->site_ids)->orderBy('code')->get(['id', 'code', 'name'])
            ->map(static fn (Site $s): array => $s->only(['id', 'code', 'name']))->values()->all();

        $result = [
            'id' => $row->id,
            'code' => $row->code,
            'scope_type' => $row->scope_type,
            'site_ids' => $row->site_ids,
            'sites' => $sites,
            'title' => $row->title,
            'body' => $row->body,
            'version' => $row->version,
            'created_by' => $row->creator->only(['id', 'name', 'username']),
            'created_at' => $row->created_at->utc()->format('Y-m-d\TH:i:s.u\Z'),
        ];

        if ($includeStats) {
            $eventKey = hash('sha256', AnnouncementSourceResolver::TYPE.'|'.$row->id.'|'.$row->version);
            $event = NotificationEvent::query()->where('event_key', $eventKey)->first();
            $inboxIds = $event !== null ? NotificationInbox::query()->where('event_id', $event->id)->pluck('id') : collect();
            $readCount = $event !== null ? NotificationInbox::query()->where('event_id', $event->id)->whereNotNull('read_at')->count() : 0;
            $deliveries = $inboxIds->isEmpty()
                ? collect()
                : NotificationDelivery::query()->whereIn('inbox_id', $inboxIds)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

            $result['delivery_summary'] = [
                'event_id' => $event?->id,
                'event_status' => $event?->status,
                'recipient_count' => $event !== null ? count($event->recipient_ids) : 0,
                'inbox_count' => $inboxIds->count(),
                'read_count' => $readCount,
                'push_total' => (int) $deliveries->sum(),
                'push_accepted' => (int) ($deliveries['PROVIDER_ACCEPTED'] ?? 0),
                'push_pending' => (int) (($deliveries['PENDING'] ?? 0) + ($deliveries['RETRY'] ?? 0) + ($deliveries['SENDING'] ?? 0)),
                'push_failed' => (int) (($deliveries['FAILED'] ?? 0) + ($deliveries['CONFIGURATION_ERROR'] ?? 0) + ($deliveries['EXPIRED'] ?? 0)),
            ];
        }

        return $result;
    }
}
