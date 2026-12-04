<?php

namespace App\Modules\Notifications;

use App\Models\NotificationInbox;
use App\Models\User;
use App\Modules\Notifications\Sources\SourceRegistry;
use App\Support\Clock\Clock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class NotificationInboxService
{
    public function __construct(private NotificationAccess $access, private SourceRegistry $sources, private Clock $clock) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function listing(User $user, array $filters = []): array
    {
        $this->access->authorize($user);
        $filters = Validator::make($filters, [
            'category' => ['sometimes', Rule::in(config('notifications.categories'))],
            'site_id' => ['sometimes', 'uuid'], 'read' => ['sometimes', Rule::in(['read', 'unread'])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'], 'cursor' => ['sometimes', 'string', 'max:2048'],
        ])->validate();
        $perPage = (int) ($filters['per_page'] ?? 25);
        $scope = array_intersect_key($filters, array_flip(['category', 'site_id', 'read']));
        ksort($scope);
        $scopeHash = hash('sha256', json_encode($scope, JSON_THROW_ON_ERROR));
        $through = $this->sequence($user);
        $before = PHP_INT_MAX;
        if (isset($filters['cursor'])) {
            $cursor = $this->decode($filters['cursor']);
            if (($cursor['user'] ?? null) !== $user->id || ($cursor['scope'] ?? null) !== $scopeHash
                || ! is_int($cursor['through'] ?? null) || ! is_int($cursor['before'] ?? null) || $cursor['through'] > $through) {
                throw ValidationException::withMessages(['cursor' => ['Cur­sor không hợp lệ.']]);
            }
            $through = $cursor['through'];
            $before = $cursor['before'];
        }
        $rows = [];
        foreach (NotificationInbox::query()->with('event')->where('user_id', $user->id)->where('recipient_sequence', '<=', $through)
            ->where('recipient_sequence', '<', $before)->orderByDesc('recipient_sequence')->cursor() as $inbox) {
            if (! $this->access->inbox($user, $inbox) || (isset($scope['category']) && $inbox->category !== $scope['category'])
                || (isset($scope['site_id']) && ! in_array($scope['site_id'], $inbox->event->site_ids, true))
                || (($scope['read'] ?? null) === 'read' && $inbox->read_at === null)
                || (($scope['read'] ?? null) === 'unread' && $inbox->read_at !== null)) {
                continue;
            }
            $rows[] = $inbox;
            if (count($rows) > $perPage) {
                break;
            }
        }
        $hasMore = count($rows) > $perPage;
        $rows = array_slice($rows, 0, $perPage);
        $last = $rows[array_key_last($rows)] ?? null;

        return [
            'data' => array_map(fn ($inbox) => $this->present($user, $inbox), $rows),
            'next_cursor' => $hasMore && $last !== null ? $this->encode(['user' => $user->id, 'scope' => $scopeHash, 'through' => $through, 'before' => $last->recipient_sequence]) : null,
            'through_sequence' => $through, 'watermark' => $this->watermark($user, $through),
            'unread_count' => $this->unreadCount($user),
        ];
    }

    /** @return array<string, mixed> */
    public function detail(User $user, string $id): array
    {
        $inbox = NotificationInbox::query()->with('event')->findOrFail($id);
        abort_unless($this->access->inbox($user, $inbox), 404);

        return $this->present($user, $inbox);
    }

    public function unreadCount(User $user): int
    {
        $this->access->authorize($user);
        $count = 0;
        foreach (NotificationInbox::query()->with('event')->where('user_id', $user->id)->whereNull('read_at')->cursor() as $inbox) {
            if ($this->access->inbox($user, $inbox)) {
                $count++;
            }
        }

        return $count;
    }

    /** @return array<string, mixed> */
    public function readOne(User $user, string $id): array
    {
        return DB::transaction(function () use ($user, $id): array {
            $inbox = NotificationInbox::query()->with('event')->whereKey($id)->lockForUpdate()->firstOrFail();
            abort_unless($this->access->inbox($user, $inbox), 404);
            if ($inbox->read_at === null) {
                $inbox->forceFill(['read_at' => $this->clock->now()])->save();
            }

            return $this->present($user, $inbox);
        }, 3);
    }

    public function readAll(User $user, int $throughSequence, string $watermark): int
    {
        if ($throughSequence < 0 || $throughSequence > $this->sequence($user) || ! hash_equals($this->watermark($user, $throughSequence), $watermark)) {
            throw ValidationException::withMessages(['watermark' => ['Mốc đọc thông báo không hợp lệ.']]);
        }

        return DB::transaction(function () use ($user, $throughSequence): int {
            $count = 0;
            foreach (NotificationInbox::query()->with('event')->where('user_id', $user->id)->whereNull('read_at')->where('recipient_sequence', '<=', $throughSequence)->orderBy('recipient_sequence')->lockForUpdate()->get() as $inbox) {
                if ($this->access->inbox($user, $inbox)) {
                    $inbox->forceFill(['read_at' => $this->clock->now()])->save();
                    $count++;
                }
            }

            return $count;
        }, 3);
    }

    /**
     * Present an inbox entry for private real-time broadcast after verifying current ACL.
     *
     * @return array{notification: array<string, mixed>, unread_count: int}|null
     */
    public function presentForBroadcast(User $user, NotificationInbox $inbox): ?array
    {
        $inbox->loadMissing('event');
        if (! $this->access->inbox($user, $inbox)) {
            return null;
        }

        return [
            'notification' => [
                ...$this->present($user, $inbox),
                'type' => $inbox->event->type,
            ],
            'unread_count' => $this->unreadCount($user),
        ];
    }

    /** @return array<string, mixed> */
    private function present(User $user, NotificationInbox $inbox): array
    {
        $resolver = $this->sources->require($inbox->event->type);
        $description = $resolver->describe($user, $inbox->source_ref, $inbox->event->site_ids);
        $source = [];
        foreach (['title', 'body'] as $field) {
            $source[$field] = strip_tags($description[$field]);
        }
        $route = $description['route'];
        // Do not let a resolver turn a notification into an arbitrary redirect.
        $source['route'] = is_string($route) && preg_match('~\A/(?!/)[a-zA-Z0-9/_?=&.%-]*\z~D', $route) && ! str_contains(rawurldecode($route), '//') && ! str_contains(rawurldecode($route), '\\') ? $route : null;

        return ['id' => $inbox->id, 'recipient_sequence' => $inbox->recipient_sequence, 'category' => $inbox->category,
            'created_at' => $inbox->created_at->format('Y-m-d\TH:i:s.u\Z'),
            'read_at' => $inbox->read_at?->format('Y-m-d\TH:i:s.u\Z'),
            'resolved_at' => ($inbox->resolved_at ?? (! $resolver->isActionable($inbox->source_ref) ? $this->clock->now() : null))?->format('Y-m-d\TH:i:s.u\Z'),
            'site_ids' => $inbox->event->site_ids, 'source' => $source];
    }

    private function sequence(User $user): int
    {
        return (int) (DB::table('notification_cursors')->where('user_id', $user->id)->value('last_sequence') ?? 0);
    }

    private function watermark(User $user, int $sequence): string
    {
        return hash_hmac('sha256', 'notification-watermark:'.$user->id.':'.$sequence, (string) config('app.key'));
    }

    /** @param array<string, mixed> $data */
    private function encode(array $data): string
    {
        $body = rtrim(strtr(base64_encode(json_encode($data, JSON_THROW_ON_ERROR)), '+/', '-_'), '=');

        return $body.'.'.hash_hmac('sha256', $body, (string) config('app.key'));
    }

    /** @return array<array-key, mixed> */
    private function decode(string $cursor): array
    {
        $parts = explode('.', $cursor);
        if (count($parts) === 2 && hash_equals(hash_hmac('sha256', $parts[0], (string) config('app.key')), $parts[1])) {
            $decoded = json_decode(base64_decode(strtr($parts[0], '-_', '+/'), true) ?: '', true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
        throw ValidationException::withMessages(['cursor' => ['Cursor không hợp lệ.']]);
    }
}
