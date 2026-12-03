<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Notifications;

use App\Models\User;
use App\Modules\Inventory\Services\OverdueLotCosts;
use App\Modules\Notifications\Sources\SourceResolver;
use App\Support\Clock\Clock;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Str;

final class CostReminderSourceResolver implements SourceResolver
{
    public const string TYPE = 'lot-cost.overdue';

    public const string TIMEZONE = 'Asia/Ho_Chi_Minh';

    // The registry lives for the worker lifetime. Resolve per-run services so
    // its clock and current authorization never come from an earlier run.
    public function __construct(private Container $services) {}

    /** @param list<string> $siteIds
     * @return array{id:string,version:int,local_date:string,site_ids:list<string>}
     */
    public static function reference(string $userId, string $date, array $siteIds): array
    {
        sort($siteIds, SORT_STRING);

        return ['id' => $userId, 'version' => 1, 'local_date' => $date, 'site_ids' => $siteIds];
    }

    public static function eventKey(string $userId, string $date): string
    {
        return hash('sha256', self::TYPE.'|'.$userId.'|'.$date);
    }

    public function recipientIds(array $sourceRef, array $siteIds): array
    {
        $source = $this->source($sourceRef, $siteIds);
        if ($source === null || ! $this->isActionable($sourceRef)) {
            return [];
        }

        return [$source['user']->id];
    }

    public function canView(User $user, array $sourceRef, array $siteIds): bool
    {
        $source = $this->source($sourceRef, $siteIds);

        return $source !== null && $user->id === $source['user']->id
            && $this->costs()->siteIds($user, $source['site_ids'], activeOnly: false) !== [];
    }

    public function describe(User $user, array $sourceRef, array $siteIds): array
    {
        if (! $this->canView($user, $sourceRef, $siteIds)) {
            throw new AuthorizationException('Bạn không còn quyền xem nhắc giá ở phạm vi này.');
        }

        $site = $sourceRef['local_date'] === $this->services->make(Clock::class)->now()->setTimezone(new DateTimeZone(self::TIMEZONE))->format('Y-m-d')
            ? $this->costs()->firstOverdueSiteId($user, $sourceRef['site_ids']) : null;

        return ['title' => 'Lô chờ bổ sung giá nhập',
            'body' => $site !== null
                ? 'Có lô quá ngày hẹn chưa được chốt giá. Mở danh sách để kiểm tra các lô còn phù hợp với quyền hiện tại.'
                : 'Nhắc giá này đã hết hiệu lực hoặc các lô trong phạm vi không còn cần bổ sung giá.',
            'route' => $site === null ? null : '/crm/lot-costs?site_id='.$site];
    }

    public function isActionable(array $sourceRef): bool
    {
        $source = $this->source($sourceRef);

        return $source !== null && $source['local_date'] === $this->services->make(Clock::class)->now()->setTimezone(new DateTimeZone(self::TIMEZONE))->format('Y-m-d')
            && $this->costs()->hasOverdue($source['user'], $source['site_ids']);
    }

    public function isDeliverable(array $sourceRef): bool
    {
        return $this->isActionable($sourceRef);
    }

    /**
     * @param  array<string,mixed>  $reference
     * @param  list<string>|null  $siteIds
     * @return array{user:User,local_date:string,site_ids:list<string>}|null
     */
    private function source(array $reference, ?array $siteIds = null): ?array
    {
        if (count($reference) !== 4 || ! is_string($reference['id'] ?? null) || ! Str::isUuid($reference['id'])
            || ($reference['version'] ?? null) !== 1 || ! is_string($reference['local_date'] ?? null)
            || ! preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/D', $reference['local_date'])
            || ! is_array($reference['site_ids'] ?? null) || ! array_is_list($reference['site_ids']) || $reference['site_ids'] === []) {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $reference['local_date'], new DateTimeZone(self::TIMEZONE));
        $errors = DateTimeImmutable::getLastErrors();
        if (! $date || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            || $date->format('Y-m-d') !== $reference['local_date'] || $reference['local_date'] < '1000-01-01' || $reference['local_date'] > '9999-12-31') {
            return null;
        }
        $scope = [];
        foreach ($reference['site_ids'] as $site) {
            if (! is_string($site) || ! Str::isUuid($site) || in_array($site, $scope, true)) {
                return null;
            }
            $scope[] = $site;
        }
        sort($scope, SORT_STRING);
        if ($siteIds !== null) {
            sort($siteIds, SORT_STRING);
            if ($siteIds !== $scope) {
                return null;
            }
        }
        $user = User::query()->whereKey($reference['id'])->where('is_active', true)->first();

        return $user === null ? null : ['user' => $user, 'local_date' => $reference['local_date'], 'site_ids' => $scope];
    }

    private function costs(): OverdueLotCosts
    {
        return $this->services->make(OverdueLotCosts::class);
    }
}
