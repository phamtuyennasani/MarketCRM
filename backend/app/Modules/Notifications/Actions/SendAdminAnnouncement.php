<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Actions;

use App\Models\NotificationAnnouncement;
use App\Models\Site;
use App\Models\User;
use App\Modules\Audit\AuditWriter;
use App\Modules\Identity\Access;
use App\Modules\Identity\StaffSitePolicy;
use App\Modules\Notifications\Sources\AnnouncementSourceResolver;
use App\Support\Clock\Clock;
use App\Support\Commands\CommandContext;
use App\Support\Commands\CommandRunner;
use DateTimeZone;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Office Admin broadcast announcement: sends a system-wide, multi-site, or targeted-user
 * announcement into user inboxes and triggers FCM push deliveries through the outbox pipeline.
 */
final class SendAdminAnnouncement
{
    public const string OPERATION = 'notifications.announcement.send';

    public function __construct(
        private CommandRunner $commands,
        private Access $access,
        private StaffSitePolicy $staffSitePolicy,
        private RecordNotificationEvent $events,
        private AuditWriter $audit,
        private Clock $clock,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function handle(User $actor, string $requestKey, array $input): array
    {
        $data = $this->validate($input);
        $context = new CommandContext($actor->id, self::OPERATION, $requestKey, null);

        return $this->commands->run($context, $data, function () use ($actor, $data, $context): array {
            if ($this->staffSitePolicy->requiresSingleSiteForUser($actor)) {
                throw new AuthorizationException('Tài khoản nhân viên sạp không có quyền gửi thông báo tổng.');
            }
            $this->access->authorize($actor, 'identity.manage');

            [$targetSiteIds, $targetUserIds, $recipientIds] = $this->resolveTargets($actor, $data);
            if ($targetSiteIds === [] || $recipientIds === []) {
                throw ValidationException::withMessages(['scope_type' => 'Không có người nhận đang hoạt động trong phạm vi đã chọn.']);
            }

            $now = $this->clock->now()->setTimezone(new DateTimeZone('UTC'));
            $localDate = $now->setTimezone(new DateTimeZone((string) config('crm.business_timezone', 'Asia/Ho_Chi_Minh')))->format('Ymd');
            $code = 'TB-'.$localDate.'-'.strtoupper(substr((string) Str::uuid(), -10));

            $announcement = NotificationAnnouncement::query()->create([
                'code' => $code,
                'scope_type' => $data['scope_type'],
                'site_ids' => $targetSiteIds,
                'target_user_ids' => $targetUserIds,
                'title' => $data['title'],
                'body' => $data['body'],
                'version' => 1,
                'created_by' => $actor->id,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $expiresAt = $now->modify('+'.$data['expires_in_hours'].' hours');
            $eventKey = hash('sha256', AnnouncementSourceResolver::TYPE.'|'.$announcement->id.'|1');
            $event = $this->events->record(
                $eventKey,
                AnnouncementSourceResolver::TYPE,
                'announcement',
                ['id' => $announcement->id, 'version' => 1],
                $targetSiteIds,
                recipientIds: $recipientIds,
                expiresAt: $expiresAt,
            );

            $result = [
                'document_id' => $announcement->id,
                'code' => $announcement->code,
                'scope_type' => $announcement->scope_type,
                'site_ids' => $targetSiteIds,
                'recipient_count' => count($recipientIds),
                'event_id' => $event->id,
                'title' => $announcement->title,
                'body' => $announcement->body,
                'expires_at' => $expiresAt->format('Y-m-d\TH:i:s.u\Z'),
                'created_by' => $actor->id,
                'created_at' => $now->format('Y-m-d\TH:i:s.u\Z'),
            ];
            $this->audit->record($context, self::OPERATION, after: $result, documentId: $announcement->id);

            return $result;
        }, fn () => $this->access->authorize($actor, 'identity.manage'));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: list<string>, 1: list<string>|null, 2: list<string>}
     */
    private function resolveTargets(User $actor, array $data): array
    {
        $activeAdminSiteIds = array_values(array_map(
            static fn (mixed $id): string => (string) $id,
            $this->access->sites($actor, activeOnly: true)->modelKeys(),
        ));
        if ($activeAdminSiteIds === []) {
            $activeAdminSiteIds = array_values(array_map(
                static fn (mixed $id): string => (string) $id,
                Site::query()->where('is_active', true)->orderBy('id')->pluck('id')->all(),
            ));
        }
        sort($activeAdminSiteIds, SORT_STRING);

        if ($data['scope_type'] === 'ALL_SITES') {
            $targetSites = $activeAdminSiteIds;
            $recipients = $this->recipientsForSites($targetSites, null);

            return [$targetSites, null, $recipients];
        }

        if ($data['scope_type'] === 'SELECTED_SITES') {
            $requested = array_values(array_unique($data['site_ids']));
            sort($requested, SORT_STRING);
            $valid = array_values(array_map(
                static fn (mixed $id): string => (string) $id,
                Site::query()->whereIn('id', $requested)->where('is_active', true)->orderBy('id')->pluck('id')->all(),
            ));
            if (count($valid) !== count($requested)) {
                throw ValidationException::withMessages(['site_ids' => 'Có sạp không tồn tại hoặc đang ngừng hoạt động.']);
            }
            $recipients = $this->recipientsForSites($valid, null);

            return [$valid, null, $recipients];
        }

        // SELECTED_USERS
        $requestedUsers = array_values(array_unique($data['user_ids']));
        sort($requestedUsers, SORT_STRING);
        $users = User::query()->whereIn('id', $requestedUsers)->where('is_active', true)->with(['sites' => fn ($q) => $q->where('sites.is_active', true)])->orderBy('id')->get();
        if ($users->count() !== count($requestedUsers)) {
            throw ValidationException::withMessages(['user_ids' => 'Có tài khoản không tồn tại hoặc đã bị khóa.']);
        }
        $siteSet = [];
        $recipients = [];
        foreach ($users as $user) {
            $matched = false;
            foreach ($user->sites as $site) {
                if ($this->access->allows($user, 'notifications.view', $site->id)) {
                    $siteSet[$site->id] = true;
                    $matched = true;
                }
            }
            if ($matched) {
                $recipients[] = $user->id;
            }
        }
        $targetSites = array_keys($siteSet);
        sort($targetSites, SORT_STRING);
        sort($recipients, SORT_STRING);

        return [$targetSites, $requestedUsers, $recipients];
    }

    /**
     * @param  list<string>  $siteIds
     * @param  list<string>|null  $onlyUserIds
     * @return list<string>
     */
    private function recipientsForSites(array $siteIds, ?array $onlyUserIds): array
    {
        if ($siteIds === []) {
            return [];
        }
        $query = User::query()
            ->where('is_active', true)
            ->whereHas('sites', fn ($q) => $q->whereIn('sites.id', $siteIds))
            ->orderBy('id');
        if ($onlyUserIds !== null) {
            $query->whereIn('id', $onlyUserIds);
        }

        $recipients = [];
        foreach ($query->cursor() as $user) {
            foreach ($siteIds as $siteId) {
                if ($this->access->allows($user, 'notifications.view', $siteId)) {
                    $recipients[] = $user->id;
                    break;
                }
            }
        }
        sort($recipients, SORT_STRING);

        return array_values(array_unique($recipients));
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{scope_type: string, site_ids: list<string>, user_ids: list<string>, title: string, body: string, expires_in_hours: int}
     */
    private function validate(array $input): array
    {
        $allowed = ['scope_type', 'site_ids', 'user_ids', 'title', 'body', 'expires_in_hours'];
        if (array_diff(array_keys($input), $allowed) !== []) {
            throw ValidationException::withMessages(['data' => 'Dữ liệu chứa trường không được phép.']);
        }
        $values = Validator::make($input, [
            'scope_type' => ['sometimes', 'string', Rule::in(['ALL_SITES', 'SELECTED_SITES', 'SELECTED_USERS'])],
            'site_ids' => ['required_if:scope_type,SELECTED_SITES', 'array', 'max:200'],
            'site_ids.*' => ['required', 'uuid'],
            'user_ids' => ['required_if:scope_type,SELECTED_USERS', 'array', 'max:500'],
            'user_ids.*' => ['required', 'uuid'],
            'title' => ['required', 'string', 'min:3', 'max:160'],
            'body' => ['required', 'string', 'min:3', 'max:4000'],
            'expires_in_hours' => ['sometimes', 'integer', 'min:1', 'max:168'],
        ])->validate();

        $title = $this->sanitizePlainText((string) $values['title']);
        $body = $this->sanitizePlainText((string) $values['body']);
        if (mb_strlen($title) < 3) {
            throw ValidationException::withMessages(['title' => 'Tiêu đề thông báo cần ít nhất 3 ký tự văn bản thuần.']);
        }
        if (mb_strlen($body) < 3) {
            throw ValidationException::withMessages(['body' => 'Nội dung thông báo cần ít nhất 3 ký tự văn bản thuần.']);
        }

        return [
            'scope_type' => (string) ($values['scope_type'] ?? 'ALL_SITES'),
            'site_ids' => array_values(array_map(static fn (mixed $v): string => (string) $v, $values['site_ids'] ?? [])),
            'user_ids' => array_values(array_map(static fn (mixed $v): string => (string) $v, $values['user_ids'] ?? [])),
            'title' => $title,
            'body' => $body,
            'expires_in_hours' => (int) ($values['expires_in_hours'] ?? 24),
        ];
    }

    private function sanitizePlainText(string $value): string
    {
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', strip_tags($value));

        return trim($clean ?? '');
    }
}
