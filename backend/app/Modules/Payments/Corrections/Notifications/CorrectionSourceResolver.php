<?php

declare(strict_types=1);

namespace App\Modules\Payments\Corrections\Notifications;

use App\Models\SettlementCorrection;
use App\Models\SettlementCorrectionRoot;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Notifications\Sources\SourceResolver;
use Illuminate\Auth\Access\AuthorizationException;
use InvalidArgumentException;

final class CorrectionSourceResolver implements SourceResolver
{
    public function __construct(private string $type, private Access $access)
    {
        if (! in_array($type, [CorrectionNotifications::REQUESTED, CorrectionNotifications::POSTED, CorrectionNotifications::REJECTED], true)) {
            throw new InvalidArgumentException('Unsupported correction notification source.');
        }
    }

    public function recipientIds(array $sourceRef, array $siteIds): array
    {
        // Called inside the producer before the owning Runner finalizes its claim.
        $source = CorrectionNotificationSource::read($this->type, $sourceRef, $siteIds, pendingClaim: true);
        if ($source === null) {
            return [];
        }
        $ids = [];
        foreach (User::query()->where('is_active', true)->whereHas('sites', fn ($query) => $query->whereKey($source->site_id))
            ->orderBy('id')->cursor() as $user) {
            if ($this->authorized($user, $source)) {
                $ids[] = $user->id;
            }
        }

        return $ids;
    }

    public function canView(User $user, array $sourceRef, array $siteIds): bool
    {
        $source = CorrectionNotificationSource::read($this->type, $sourceRef, $siteIds);

        return $source !== null && $this->authorized($user, $source);
    }

    public function describe(User $user, array $sourceRef, array $siteIds): array
    {
        $source = CorrectionNotificationSource::read($this->type, $sourceRef, $siteIds);
        if ($source === null || ! $this->authorized($user, $source)) {
            throw new AuthorizationException('Bạn không còn quyền xem thông báo sửa phiếu thu tại điểm này.');
        }

        return ['title' => match ($this->type) {
            CorrectionNotifications::REQUESTED => 'Có yêu cầu sửa phiếu thu cần duyệt',
            CorrectionNotifications::POSTED => 'Yêu cầu sửa phiếu thu đã được duyệt',
            default => 'Yêu cầu sửa phiếu thu đã bị từ chối',
        }, 'body' => 'Mở hồ sơ để xem căn cứ, phiên bản và kết quả xử lý.',
            'route' => '/crm/settlement-corrections/'.$source->id];
    }

    public function isActionable(array $sourceRef): bool
    {
        $source = CorrectionNotificationSource::read($this->type, $sourceRef);

        return $this->type === CorrectionNotifications::REQUESTED && $source?->status === 'PENDING_APPROVAL'
            && SettlementCorrectionRoot::query()->whereKey($source->root_id)->where('source_version', $source->source_version)->exists();
    }

    public function isDeliverable(array $sourceRef): bool
    {
        return $this->type === CorrectionNotifications::REQUESTED
            ? $this->isActionable($sourceRef) : CorrectionNotificationSource::read($this->type, $sourceRef) !== null;
    }

    private function authorized(User $user, SettlementCorrection $source): bool
    {
        if (! $this->access->allows($user, 'payments.view', $source->site_id)
            || ! $this->access->allows($user, 'notifications.view', $source->site_id)) {
            return false;
        }

        return ($this->type !== CorrectionNotifications::REQUESTED && $user->id === $source->requested_by)
            || $this->access->allows($user, 'payments.correct', $source->site_id);
    }
}
