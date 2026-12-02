<?php

namespace App\Modules\Purchasing\Notifications;

use App\Models\GoodsReceipt;
use App\Models\PurchasePlan;
use App\Models\Site;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Notifications\Sources\SourceResolver;
use Illuminate\Auth\Access\AuthorizationException;
use InvalidArgumentException;

final class PurchasingSourceResolver implements SourceResolver
{
    public function __construct(private string $type, private Access $access)
    {
        if (! in_array($type, [PurchasingNotifications::SENT, PurchasingNotifications::COMPLETED, PurchasingNotifications::DISCREPANCY], true)) {
            throw new InvalidArgumentException('Unsupported purchasing notification source.');
        }
    }

    /**
     * @param  array<string, mixed>  $sourceRef
     * @param  list<string>  $siteIds
     * @return list<string>
     */
    public function recipientIds(array $sourceRef, array $siteIds): array
    {
        $source = $this->source($sourceRef, $siteIds);
        if (! $source) {
            return [];
        }
        $recipients = [];
        foreach (User::query()->where('is_active', true)->whereHas('sites', fn ($query) => $query->whereKey($source->site_id))->orderBy('id')->cursor() as $user) {
            if (! $this->access->allows($user, 'notifications.view', $source->site_id) || ! $this->canView($user, $sourceRef, $siteIds)) {
                continue;
            }
            $eligible = match ($this->type) {
                PurchasingNotifications::SENT => $this->access->allows($user, 'goods-receipts.view', $source->site_id)
                    || $this->access->allows($user, 'goods-receipts.create', $source->site_id),
                PurchasingNotifications::DISCREPANCY => $this->access->allows($user, 'purchase-plans.manage', $source->site_id),
                default => true,
            };
            if ($eligible) {
                $recipients[] = $user->id;
            }
        }

        return $recipients;
    }

    /**
     * @param  array<string, mixed>  $sourceRef
     * @param  list<string>  $siteIds
     */
    public function canView(User $user, array $sourceRef, array $siteIds): bool
    {
        $source = $this->source($sourceRef, $siteIds);
        if (! $source || ! $user->sites()->whereKey($source->site_id)->exists()) {
            return false;
        }
        $permissions = match ($this->type) {
            PurchasingNotifications::SENT => ['purchase-plans.view', 'goods-receipts.view', 'goods-receipts.create'],
            PurchasingNotifications::COMPLETED => ['purchase-plans.view'],
            PurchasingNotifications::DISCREPANCY => ['goods-receipts.view'],
            default => [],
        };
        foreach ($permissions as $permission) {
            if ($this->access->allows($user, $permission, $source->site_id)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $sourceRef
     * @param  list<string>  $siteIds
     * @return array{title: string, body: string, route: string}
     */
    public function describe(User $user, array $sourceRef, array $siteIds): array
    {
        if (! $this->canView($user, $sourceRef, $siteIds)) {
            throw new AuthorizationException('Bạn không có quyền xem nguồn thông báo mua hàng.');
        }
        $source = $this->source($sourceRef, $siteIds);
        if (! $source) {
            throw new AuthorizationException('Nguồn thông báo mua hàng không còn tồn tại.');
        }
        $code = preg_replace('/[\x00-\x1F\x7F]/u', '', strip_tags($source->code));

        return match ($this->type) {
            PurchasingNotifications::SENT => ['title' => 'Phiếu dự kiến đã gửi', 'body' => 'Phiếu '.$code.' đã được gửi tới điểm nhận hàng.', 'route' => '/crm/purchase-plans/'.$source->id],
            PurchasingNotifications::COMPLETED => ['title' => 'Phiếu dự kiến đã nhận đủ', 'body' => 'Đã hoàn tất nhận hàng cho phiếu '.$code.'.', 'route' => '/crm/purchase-plans/'.$source->id],
            PurchasingNotifications::DISCREPANCY => ['title' => 'Nhận hàng có chênh lệch', 'body' => 'Phiếu nhận '.$code.' có số lượng cần đối chiếu.', 'route' => '/crm/goods-receipts/'.$source->id],
            default => throw new InvalidArgumentException('Unsupported purchasing notification source.'),
        };
    }

    /** @param array<string, mixed> $sourceRef */
    public function isActionable(array $sourceRef): bool
    {
        $source = $this->source($sourceRef);

        return $this->type === PurchasingNotifications::SENT && $source instanceof PurchasePlan && in_array($source->status, ['SENT', 'PARTIAL'], true);
    }

    /** @param array<string, mixed> $sourceRef */
    public function isDeliverable(array $sourceRef): bool
    {
        return $this->type === PurchasingNotifications::SENT
            ? $this->isActionable($sourceRef) : $this->source($sourceRef) !== null;
    }

    /**
     * @param  array<string, mixed>  $sourceRef
     * @param  list<string>|null  $siteIds
     */
    private function source(array $sourceRef, ?array $siteIds = null): PurchasePlan|GoodsReceipt|null
    {
        if (count($sourceRef) !== 2 || ! is_string($sourceRef['id'] ?? null) || ! is_int($sourceRef['version'] ?? null) || $sourceRef['version'] < 1) {
            return null;
        }
        $source = $this->type === PurchasingNotifications::DISCREPANCY
            ? GoodsReceipt::query()->find($sourceRef['id']) : PurchasePlan::query()->find($sourceRef['id']);
        if (! $source || $sourceRef['version'] > $source->version || ! Site::query()->whereKey($source->site_id)->exists()
            || ($siteIds !== null && $siteIds !== [$source->site_id])) {
            return null;
        }
        if ($source instanceof GoodsReceipt) {
            return $source->status === 'POSTED' && $source->has_discrepancy
                && $source->plan()->where('site_id', $source->site_id)->exists() ? $source : null;
        }

        return match ($this->type) {
            PurchasingNotifications::SENT => $source->sent_at !== null ? $source : null,
            PurchasingNotifications::COMPLETED => $source->status === 'RECEIVED' && $source->completed_at !== null ? $source : null,
            default => null,
        };
    }
}
