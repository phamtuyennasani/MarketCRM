<?php

declare(strict_types=1);

namespace App\Modules\Payments\Notifications;

use App\Models\PaymentReceipt;
use App\Models\Site;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Notifications\Sources\SourceResolver;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;

/**
 * Resolves site managers/supervisors (leaders & admins overseeing the site)
 * for payment receipt notifications without leaking customer or monetary values
 * in push notifications.
 */
final class PaymentReceiptSourceResolver implements SourceResolver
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
        $receipt = $this->find($sourceRef, $siteIds);
        if ($receipt === null) {
            return [];
        }
        if (! Site::query()->whereKey($receipt->site_id)->where('is_active', true)->exists()) {
            return [];
        }

        $recipients = [];
        foreach (User::query()
            ->where('is_active', true)
            ->whereHas('sites', fn ($query) => $query->whereKey($receipt->site_id))
            ->orderBy('id')
            ->cursor() as $user) {
            if ($this->authorizedManager($user, $receipt->site_id)) {
                $recipients[] = $user->id;
            }
        }

        return $recipients;
    }

    public function canView(User $user, array $sourceRef, array $siteIds): bool
    {
        $receipt = $this->find($sourceRef, $siteIds);
        if ($receipt === null) {
            return false;
        }

        return $this->authorizedManager($user, $receipt->site_id);
    }

    public function describe(User $user, array $sourceRef, array $siteIds): array
    {
        if (! $this->canView($user, $sourceRef, $siteIds)) {
            throw new AuthorizationException('Bạn không còn quyền xem thông báo phiếu thu tại điểm bán này.');
        }
        $receipt = $this->find($sourceRef, $siteIds);
        if ($receipt === null) {
            throw new AuthorizationException('Phiếu thu không còn tồn tại.');
        }
        $siteCode = Site::query()->whereKey($receipt->site_id)->value('code');
        $siteLabel = is_string($siteCode) && $siteCode !== '' ? $this->plainText($siteCode) : 'điểm bán';
        $code = $this->plainText($receipt->code);

        $title = $receipt->kind === 'DEBT_COLLECTION'
            ? 'Phiếu thu nợ mới tại sạp '.$siteLabel
            : 'Phiếu thu bán hàng mới tại sạp '.$siteLabel;

        return [
            'title' => $title,
            'body' => 'Phiếu thu '.$code.' đã được ghi sổ. Mở chi tiết để kiểm tra chứng từ và sổ quỹ.',
            'route' => '/crm/payment-receipts/'.$receipt->id,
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
            || ! $this->access->allows($user, 'payments.view', $siteId)) {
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
    private function find(array $sourceRef, ?array $siteIds): ?PaymentReceipt
    {
        $id = $sourceRef['id'] ?? null;
        $version = $sourceRef['version'] ?? null;
        if (! is_string($id) || ! Str::isUuid($id) || $version !== 1) {
            return null;
        }
        $receipt = PaymentReceipt::query()->whereKey($id)->where('status', 'POSTED')->first();
        if ($receipt === null) {
            return null;
        }
        if ($siteIds !== null && $siteIds !== [$receipt->site_id]) {
            return null;
        }

        return $receipt;
    }

    private function plainText(string $value): string
    {
        $clean = preg_replace('/[\x00-\x1F\x7F]/u', '', strip_tags($value));

        return trim($clean ?? '');
    }
}
