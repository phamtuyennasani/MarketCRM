<?php

declare(strict_types=1);

namespace App\Modules\Sales\Notifications;

use App\Models\Sale;
use App\Models\Site;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Notifications\Sources\SourceResolver;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;

/**
 * Resolves active site managers/supervisors for newly posted stall sales
 * without exposing customer identities or monetary amounts in push/toast text.
 */
final class SaleSourceResolver implements SourceResolver
{
    /** @var list<string> */
    private const array MANAGER_PERMISSIONS = [
        'reports.view',
        'payments.correct',
        'shifts.close',
        'cash.count.approve',
        'identity.manage',
    ];

    public function __construct(private Access $access) {}

    public function recipientIds(array $sourceRef, array $siteIds): array
    {
        $sale = $this->find($sourceRef, $siteIds);
        if ($sale === null) {
            return [];
        }
        if (! Site::query()->whereKey($sale->site_id)->where('is_active', true)->exists()) {
            return [];
        }

        $recipients = [];
        foreach (User::query()
            ->where('is_active', true)
            ->whereHas('sites', fn ($query) => $query->whereKey($sale->site_id))
            ->orderBy('id')
            ->cursor() as $user) {
            if ($this->authorizedManager($user, $sale->site_id)) {
                $recipients[] = $user->id;
            }
        }

        return $recipients;
    }

    public function canView(User $user, array $sourceRef, array $siteIds): bool
    {
        $sale = $this->find($sourceRef, $siteIds);
        if ($sale === null) {
            return false;
        }

        return $this->authorizedManager($user, $sale->site_id);
    }

    public function describe(User $user, array $sourceRef, array $siteIds): array
    {
        if (! $this->canView($user, $sourceRef, $siteIds)) {
            throw new AuthorizationException('Bạn không còn quyền xem thông báo đơn bán tại điểm bán này.');
        }
        $sale = $this->find($sourceRef, $siteIds);
        if ($sale === null) {
            throw new AuthorizationException('Đơn bán không còn tồn tại.');
        }
        $siteCode = Site::query()->whereKey($sale->site_id)->value('code');
        $siteLabel = is_string($siteCode) && $siteCode !== '' ? $this->plainText($siteCode) : 'điểm bán';
        $code = $this->plainText($sale->code);

        return [
            'title' => 'Đơn bán mới tại sạp '.$siteLabel,
            'body' => 'Đơn '.$code.' vừa được chốt tại sạp. Mở chi tiết để theo dõi.',
            'route' => '/crm/sales/'.$sale->id,
        ];
    }

    public function isActionable(array $sourceRef): bool
    {
        return false;
    }

    public function isDeliverable(array $sourceRef): bool
    {
        return $this->find($sourceRef, null) !== null;
    }

    private function authorizedManager(User $user, string $siteId): bool
    {
        if (! $user->is_active
            || ! $this->access->allows($user, 'notifications.view', $siteId)
            || ! $this->access->allows($user, 'sales.view', $siteId)) {
            return false;
        }

        foreach (self::MANAGER_PERMISSIONS as $permission) {
            if ($this->access->allows($user, $permission, $siteId)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $sourceRef
     * @param  list<string>|null  $siteIds
     */
    private function find(array $sourceRef, ?array $siteIds): ?Sale
    {
        $id = $sourceRef['id'] ?? null;
        $version = $sourceRef['version'] ?? null;
        if (! is_string($id) || ! Str::isUuid($id) || $version !== 1) {
            return null;
        }
        $sale = Sale::query()->whereKey($id)->where('status', 'POSTED')->first();
        if ($sale === null) {
            return null;
        }
        if ($siteIds !== null && $siteIds !== [$sale->site_id]) {
            return null;
        }

        return $sale;
    }

    private function plainText(string $value): string
    {
        $clean = preg_replace('/[\x00-\x1F\x7F]/u', '', strip_tags($value));

        return trim($clean ?? '');
    }
}
