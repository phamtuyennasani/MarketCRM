<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Notifications;

use App\Models\RefundObligation;
use App\Models\ReturnFinancialResolution;
use App\Models\Site;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Notifications\Sources\SourceResolver;
use Brick\Math\BigInteger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class RefundSourceResolver implements SourceResolver
{
    public function __construct(private string $type, private Access $access)
    {
        if (! in_array($type, [RefundNotifications::REQUESTED, RefundNotifications::APPROVED, RefundNotifications::AVAILABLE], true)) {
            throw new InvalidArgumentException('Unsupported refund notification source.');
        }
    }

    public function recipientIds(array $sourceRef, array $siteIds): array
    {
        // Producer supplies its fully proven immutable recipient snapshot. Standalone
        // resolution is postcommit only; never guess a pending CommandContext here.
        $source = RefundNotificationSource::read($this->type, $sourceRef, $siteIds);

        return $source === null ? [] : $this->recipients($source);
    }

    /** The producer resolves recipients against its exact proven current transition.
     * @return list<string>
     */
    public function recipients(ReturnFinancialResolution|RefundObligation $source): array
    {
        if (! Site::query()->whereKey($source->site_id)->where('is_active', true)->exists()) {
            return [];
        }
        $ids = [];
        foreach (User::query()->where('is_active', true)->whereHas('sites', fn ($query) => $query->whereKey($source->site_id))
            ->orderBy('id')->cursor() as $actor) {
            if ($this->authorized($actor, $source)) {
                $ids[] = $actor->id;
            }
        }

        return $ids;
    }

    public function canView(User $user, array $sourceRef, array $siteIds): bool
    {
        if (! $this->mayReadReference($user, $sourceRef, $siteIds)) {
            return false;
        }
        $source = RefundNotificationSource::read($this->type, $sourceRef, $siteIds);

        return $source !== null && $this->authorized($user, $source);
    }

    public function describe(User $user, array $sourceRef, array $siteIds): array
    {
        if (! $this->mayReadReference($user, $sourceRef, $siteIds)) {
            throw new AuthorizationException('Bạn không còn quyền xem thông báo xử lý trả hoặc hoàn tại điểm này.');
        }
        $source = RefundNotificationSource::read($this->type, $sourceRef, $siteIds);
        if ($source === null || ! $this->authorized($user, $source)) {
            throw new AuthorizationException('Bạn không còn quyền xem thông báo xử lý trả hoặc hoàn tại điểm này.');
        }

        return ['title' => match ($this->type) {
            RefundNotifications::REQUESTED => 'Có hồ sơ trả hoặc đảo cần duyệt tài chính',
            RefundNotifications::APPROVED => 'Hồ sơ tài chính trả hoặc đảo đã được duyệt',
            default => 'Có nghĩa vụ hoàn tiền đã được duyệt',
        }, 'body' => 'Mở hồ sơ để xem căn cứ, người xử lý và trạng thái hiện tại.',
            'route' => $source instanceof RefundObligation ? '/crm/refund-obligations/'.$source->id : '/crm/return-financial-resolutions/'.$source->id];
    }

    public function isActionable(array $sourceRef): bool
    {
        $source = RefundNotificationSource::read($this->type, $sourceRef);
        if ($source === null) {
            return false;
        }

        return match ($this->type) {
            RefundNotifications::REQUESTED => $source->status === 'PENDING_REVIEW',
            RefundNotifications::AVAILABLE => $source instanceof RefundObligation && BigInteger::of($source->remaining_amount)->isGreaterThan($source->reserved_amount),
            default => false,
        };
    }

    public function isDeliverable(array $sourceRef): bool
    {
        return $this->type === RefundNotifications::APPROVED
            ? RefundNotificationSource::read($this->type, $sourceRef) !== null : $this->isActionable($sourceRef);
    }

    private function authorized(User $actor, ReturnFinancialResolution|RefundObligation $source): bool
    {
        if (! $this->access->allows($actor, 'payments.view', $source->site_id)
            || ! $this->access->allows($actor, 'notifications.view', $source->site_id)) {
            return false;
        }
        if ($source instanceof RefundObligation) {
            return $this->access->allows($actor, 'refund.pay', $source->site_id);
        }
        if (! $this->access->allows($actor, 'sales.view', $source->site_id)) {
            return false;
        }

        return ($this->type === RefundNotifications::APPROVED && $actor->id === $source->created_by)
            || $this->access->allows($actor, 'refund.approve', $source->site_id);
    }

    /** Read only identity and ACL facts before the actor may cause any financial proof read.
     * @param  array<string,mixed>  $ref
     * @param  list<string>  $sites
     */
    private function mayReadReference(User $actor, array $ref, array $sites): bool
    {
        if (config('crm.schema_profile') !== 'full' || ! is_string($ref['id'] ?? null) || ! Str::isUuid($ref['id'])) {
            return false;
        }
        $scope = $this->type === RefundNotifications::AVAILABLE
            ? RefundObligation::query()->whereKey($ref['id'])->first(['id', 'site_id'])
            : ReturnFinancialResolution::query()->whereKey($ref['id'])->first(['id', 'site_id', 'created_by']);

        return $scope !== null && $sites === [$scope->site_id] && $this->authorized($actor, $scope);
    }
}
