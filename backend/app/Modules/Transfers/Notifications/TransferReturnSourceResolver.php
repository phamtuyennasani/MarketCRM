<?php

declare(strict_types=1);

namespace App\Modules\Transfers\Notifications;

use App\Models\TransferResolution;
use App\Models\TransferReturnClosure;
use App\Models\TransferReturnConfirmation;
use App\Models\TransferReturnReceipt;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Notifications\Sources\SourceResolver;
use App\Modules\Transfers\Services\TransferLineState;
use Illuminate\Auth\Access\AuthorizationException;
use InvalidArgumentException;

final class TransferReturnSourceResolver implements SourceResolver
{
    public function __construct(private string $type, private Access $access, private TransferLineState $state)
    {
        if (! in_array($type, [TransferReturnNotifications::REQUESTED, TransferReturnNotifications::RECEIVED,
            TransferReturnNotifications::CONFIRMED, TransferReturnNotifications::CLOSED], true)) {
            throw new InvalidArgumentException('Unsupported return notification source.');
        }
    }

    public function recipientIds(array $sourceRef, array $siteIds): array
    {
        $source = $this->source($sourceRef, $siteIds);
        if ($source === null) {
            return [];
        }
        $resolution = $source instanceof TransferResolution ? $source : $source->resolution;
        $transfer = $resolution->transfer;
        $sites = match ($this->type) {
            TransferReturnNotifications::REQUESTED => [$transfer->source_site_id],
            TransferReturnNotifications::RECEIVED, TransferReturnNotifications::CONFIRMED => [$transfer->destination_site_id],
            default => [$transfer->source_site_id, $transfer->destination_site_id],
        };
        $permission = $this->type === TransferReturnNotifications::REQUESTED ? 'transfers.receive' : 'transfers.reconcile';
        $ids = [];
        foreach (User::query()->where('is_active', true)->whereHas('sites', fn ($query) => $query->whereIn('sites.id', $sites))->orderBy('id')->cursor() as $user) {
            foreach ($sites as $site) {
                if ($this->access->allows($user, 'transfers.view', $site) && $this->access->allows($user, 'notifications.view', $site)
                    && $this->access->allows($user, $permission, $site)) {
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
        $resolution = $source instanceof TransferResolution ? $source : $source->resolution;
        $transfer = $resolution->transfer;
        foreach ([$transfer->source_site_id, $transfer->destination_site_id] as $site) {
            if ($this->access->allows($user, 'transfers.view', $site) && $this->access->allows($user, 'notifications.view', $site)) {
                return true;
            }
        }

        return false;
    }

    public function describe(User $user, array $sourceRef, array $siteIds): array
    {
        if (! $this->canView($user, $sourceRef, $siteIds)) {
            throw new AuthorizationException('Bạn không có quyền xem chứng từ trả nguồn.');
        }
        $source = $this->source($sourceRef, $siteIds);
        $resolution = $source instanceof TransferResolution ? $source : $source->resolution;

        return ['title' => match ($this->type) {
            TransferReturnNotifications::REQUESTED => 'Có hàng đang trả về nguồn',
            TransferReturnNotifications::RECEIVED => 'Nguồn đã nhận một đợt hàng trả',
            TransferReturnNotifications::CONFIRMED => 'Nguồn đã xác minh phần chưa nhận',
            default => 'Đã đóng phần còn lại của phiếu trả',
        }, 'body' => 'Mở hồ sơ điều chuyển để kiểm tra chứng từ và bước xử lý tiếp theo.',
            'route' => '/crm/transfers/'.$resolution->transfer_id];
    }

    public function isActionable(array $sourceRef): bool
    {
        $source = $this->source($sourceRef);
        if ($source instanceof TransferResolution) {
            return in_array($source->status, ['PENDING_RECEIPT', 'PARTIALLY_RECEIVED'], true) && $source->reserved_qty !== '0.000';
        }
        if ($source instanceof TransferReturnConfirmation) {
            $resolution = $source->resolution;
            $shift = $source->shift;
            $confirmer = $source->confirmer;

            return in_array($resolution->status, ['PENDING_RECEIPT', 'PARTIALLY_RECEIVED'], true)
                && $source->resolution_version === $resolution->version && $shift->status === 'OPEN' && $shift->version === $source->shift_version
                && $this->access->allows($confirmer, 'transfers.reconcile', $resolution->source_site_id)
                && $this->access->allows($confirmer, 'transfers.view', $resolution->source_site_id)
                && $resolution->sourceSite->is_active && $resolution->sourceSite->opening_status === 'READY_TO_OPERATE'
                && hash_equals($source->source_fingerprint, $this->state->read($resolution->transfer)['source_fingerprint']);
        }

        return false;
    }

    public function isDeliverable(array $sourceRef): bool
    {
        return in_array($this->type, [TransferReturnNotifications::RECEIVED, TransferReturnNotifications::CLOSED], true)
            ? $this->source($sourceRef) !== null : $this->isActionable($sourceRef);
    }

    /**
     * @param  array<string,mixed>  $sourceRef
     * @param  list<string>|null  $siteIds
     */
    private function source(array $sourceRef, ?array $siteIds = null): TransferResolution|TransferReturnReceipt|TransferReturnConfirmation|TransferReturnClosure|null
    {
        if (count($sourceRef) !== 2 || ! is_string($sourceRef['id'] ?? null) || ($sourceRef['version'] ?? null) !== 1) {
            return null;
        }
        $source = match ($this->type) {
            TransferReturnNotifications::REQUESTED => TransferResolution::query()->find($sourceRef['id']),
            TransferReturnNotifications::RECEIVED => TransferReturnReceipt::query()->where('status', 'POSTED')->find($sourceRef['id']),
            TransferReturnNotifications::CONFIRMED => TransferReturnConfirmation::query()->find($sourceRef['id']),
            TransferReturnNotifications::CLOSED => TransferReturnClosure::query()->find($sourceRef['id']),
            default => throw new InvalidArgumentException('Unsupported return notification source.'),
        };
        if ($source === null) {
            return null;
        }
        $resolution = $source instanceof TransferResolution ? $source : $source->resolution;
        $transfer = $resolution->transfer;
        $expected = [$transfer->source_site_id, $transfer->destination_site_id];
        sort($expected, SORT_STRING);
        if ($resolution->type !== 'RETURN_TO_SOURCE' || $transfer->dispatched_at === null
            || $expected[0] === $expected[1] || ($siteIds !== null && $siteIds !== $expected)) {
            return null;
        }

        return $source;
    }
}
