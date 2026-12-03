<?php

declare(strict_types=1);

namespace App\Modules\Transfers\Notifications;

use App\Models\TransferCompensation;
use App\Models\TransferCompensationConfirmation;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Notifications\Sources\SourceResolver;
use App\Modules\Transfers\Services\TransferCompensationFacts;
use Illuminate\Auth\Access\AuthorizationException;
use InvalidArgumentException;

final class TransferCompensationSourceResolver implements SourceResolver
{
    public function __construct(private string $type, private Access $access, private TransferCompensationFacts $facts)
    {
        if (! in_array($type, [TransferCompensationNotifications::CREATED, TransferCompensationNotifications::CONFIRMED,
            TransferCompensationNotifications::POSTED, TransferCompensationNotifications::CANCELLED], true)) {
            throw new InvalidArgumentException('Unsupported compensation notification.');
        }
    }

    public function recipientIds(array $sourceRef, array $siteIds): array
    {
        $source = $this->source($sourceRef, $siteIds);
        if ($source === null) {
            return [];
        }
        $case = $source instanceof TransferCompensation ? $source : $source->compensation;
        $sites = $source instanceof TransferCompensationConfirmation
            ? [$source->endpoint === 'SOURCE' ? $case->destination_site_id : $case->source_site_id]
            : [$case->source_site_id, $case->destination_site_id];
        $ids = [];
        foreach (User::query()->where('is_active', true)->whereHas('sites', fn ($query) => $query->whereIn('sites.id', $sites))->orderBy('id')->cursor() as $user) {
            foreach ($sites as $site) {
                if ($this->access->allows($user, 'transfers.view', $site) && $this->access->allows($user, 'notifications.view', $site)
                    && $this->access->allows($user, 'transfers.reconcile', $site)) {
                    $ids[] = $user->id;
                    break;
                }
            }
        }

        return $ids;
    }

    public function canView(User $user, array $sourceRef, array $siteIds): bool
    {
        $source = $this->source($sourceRef, $siteIds);
        if ($source === null) {
            return false;
        }
        $case = $source instanceof TransferCompensation ? $source : $source->compensation;
        foreach ([$case->source_site_id, $case->destination_site_id] as $site) {
            if ($this->access->allows($user, 'transfers.view', $site) && $this->access->allows($user, 'notifications.view', $site)) {
                return true;
            }
        }

        return false;
    }

    public function describe(User $user, array $sourceRef, array $siteIds): array
    {
        if (! $this->canView($user, $sourceRef, $siteIds)) {
            throw new AuthorizationException('Bạn không có quyền xem hồ sơ bù sai số.');
        }
        $source = $this->source($sourceRef, $siteIds);
        $case = $source instanceof TransferCompensation ? $source : $source->compensation;

        return ['title' => match ($this->type) {
            TransferCompensationNotifications::CREATED => 'Có hồ sơ bù sai số cần hai đầu xác nhận',
            TransferCompensationNotifications::CONFIRMED => 'Một đầu đã xác nhận căn cứ bù sai số',
            TransferCompensationNotifications::POSTED => 'Đã ghi đủ chuỗi bù và điều chuyển bổ sung',
            default => 'Đã hủy hồ sơ bù sai số đang chờ',
        }, 'body' => 'Mở hồ sơ để kiểm tra căn cứ, trạng thái chờ và các bút ghi liên kết.',
            'route' => '/crm/transfers/'.$case->transfer_id.'/compensations/'.$case->id];
    }

    public function isActionable(array $sourceRef): bool
    {
        $source = $this->source($sourceRef);
        if ($source === null) {
            return false;
        }
        $case = $source instanceof TransferCompensation ? $source : $source->compensation;
        if ($case->status !== 'WAITING') {
            return false;
        }
        if ($source instanceof TransferCompensationConfirmation) {
            $facts = $this->facts->read($case->transfer, $case);

            return $facts['confirmations'][$source->endpoint]?->id === $source->id && $facts['confirmation_valid'][$source->endpoint];
        }

        return true;
    }

    public function isDeliverable(array $sourceRef): bool
    {
        return in_array($this->type, [TransferCompensationNotifications::POSTED, TransferCompensationNotifications::CANCELLED], true)
            ? $this->source($sourceRef) !== null : $this->isActionable($sourceRef);
    }

    /**
     * @param  array<string, mixed>  $sourceRef
     * @param  list<string>|null  $siteIds
     */
    private function source(array $sourceRef, ?array $siteIds = null): TransferCompensation|TransferCompensationConfirmation|null
    {
        if (count($sourceRef) !== 2 || ! is_string($sourceRef['id'] ?? null) || ($sourceRef['version'] ?? null) !== 1) {
            return null;
        }
        $source = $this->type === TransferCompensationNotifications::CONFIRMED
            ? TransferCompensationConfirmation::query()->find($sourceRef['id'])
            : TransferCompensation::query()->find($sourceRef['id']);
        if ($source === null) {
            return null;
        }
        $case = $source instanceof TransferCompensation ? $source : $source->compensation;
        $sites = [$case->source_site_id, $case->destination_site_id];
        sort($sites, SORT_STRING);
        if (($siteIds !== null && $siteIds !== $sites) || $case->transfer->dispatched_at === null
            || ($this->type === TransferCompensationNotifications::POSTED && $case->status !== 'POSTED')
            || ($this->type === TransferCompensationNotifications::CANCELLED && $case->status !== 'CANCELLED')) {
            return null;
        }

        return $source;
    }
}
