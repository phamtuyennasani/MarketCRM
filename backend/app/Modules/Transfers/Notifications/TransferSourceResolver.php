<?php

declare(strict_types=1);

namespace App\Modules\Transfers\Notifications;

use App\Models\Site;
use App\Models\Transfer;
use App\Models\TransferDiscrepancy;
use App\Models\TransferReceipt;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Notifications\Sources\SourceResolver;
use App\Support\Decimal\Quantity;
use Illuminate\Auth\Access\AuthorizationException;
use InvalidArgumentException;

final class TransferSourceResolver implements SourceResolver
{
    public function __construct(private string $type, private Access $access)
    {
        if (! in_array($type, [TransferNotifications::DISPATCHED, TransferNotifications::RECEIVED, TransferNotifications::DISCREPANCY], true)) {
            throw new InvalidArgumentException('Unsupported transfer notification source.');
        }
    }

    /** @param array<string, mixed> $sourceRef
     * @param  list<string>  $siteIds
     * @return list<string>
     */
    public function recipientIds(array $sourceRef, array $siteIds): array
    {
        $source = $this->source($sourceRef, $siteIds);
        if ($source === null) {
            return [];
        }
        $transfer = $source instanceof Transfer ? $source : $source->transfer;
        $recipients = [];
        foreach (User::query()->where('is_active', true)->whereHas('sites', fn ($query) => $query->whereIn('sites.id', $siteIds))->orderBy('id')->cursor() as $user) {
            foreach ([$transfer->source_site_id, $transfer->destination_site_id] as $site) {
                if (! $this->access->allows($user, 'notifications.view', $site) || ! $this->access->allows($user, 'transfers.view', $site)) {
                    continue;
                }
                $eligible = match ($this->type) {
                    TransferNotifications::DISPATCHED => $site === $transfer->destination_site_id && $this->access->allows($user, 'transfers.receive', $site),
                    TransferNotifications::RECEIVED => ($site === $transfer->source_site_id && $this->access->allows($user, 'transfers.create', $site))
                        || $this->access->allows($user, 'transfers.reconcile', $site),
                    TransferNotifications::DISCREPANCY => $this->access->allows($user, 'transfers.reconcile', $site),
                    default => false,
                };
                if ($eligible) {
                    $recipients[] = $user->id;
                    break;
                }
            }
        }

        return $recipients;
    }

    /** @param array<string, mixed> $sourceRef
     * @param  list<string>  $siteIds
     */
    public function canView(User $user, array $sourceRef, array $siteIds): bool
    {
        $source = $this->source($sourceRef, $siteIds);
        if ($source === null) {
            return false;
        }
        $transfer = $source instanceof Transfer ? $source : $source->transfer;
        foreach ([$transfer->source_site_id, $transfer->destination_site_id] as $site) {
            if ($this->access->allows($user, 'transfers.view', $site) && $this->access->allows($user, 'notifications.view', $site)) {
                return true;
            }
        }

        return false;
    }

    /** @param array<string, mixed> $sourceRef
     * @param  list<string>  $siteIds
     * @return array{title:string,body:string,route:string}
     */
    public function describe(User $user, array $sourceRef, array $siteIds): array
    {
        if (! $this->canView($user, $sourceRef, $siteIds)) {
            throw new AuthorizationException('Bạn không có quyền xem nguồn thông báo điều chuyển.');
        }
        $source = $this->source($sourceRef, $siteIds);
        if ($source === null) {
            throw new AuthorizationException('Nguồn thông báo điều chuyển không còn hợp lệ.');
        }
        $transfer = $source instanceof Transfer ? $source : $source->transfer;
        $route = $source instanceof TransferDiscrepancy ? '/crm/transfer-discrepancies/'.$source->id : '/crm/transfers/'.$transfer->id;

        return match ($this->type) {
            TransferNotifications::DISPATCHED => ['title' => 'Có chuyến điều chuyển đến', 'body' => 'Một phiếu đã xuất, cần kiểm nhận tại điểm đích.', 'route' => $route],
            TransferNotifications::RECEIVED => ['title' => 'Đã ghi nhận một đợt điều chuyển', 'body' => 'Điểm đích đã xác nhận một lần kiểm nhận. Mở phiếu để xem kết quả.', 'route' => $route],
            TransferNotifications::DISCREPANCY => ['title' => 'Điều chuyển cần đối chiếu', 'body' => 'Có khai báo thiếu hoặc thừa cần xác minh theo chứng từ.', 'route' => $route],
            default => throw new InvalidArgumentException('Unsupported transfer notification source.'),
        };
    }

    /** @param array<string, mixed> $sourceRef */
    public function isActionable(array $sourceRef): bool
    {
        $source = $this->source($sourceRef);
        if ($source instanceof TransferDiscrepancy) {
            return $source->status === 'OPEN' && Quantity::of($source->unresolved_qty)->compareTo(Quantity::of('0')) > 0;
        }

        return $source instanceof Transfer && ! in_array($source->status, ['DRAFT', 'CANCELLED', 'COMPLETED'], true);
    }

    /** @param array<string, mixed> $sourceRef */
    public function isDeliverable(array $sourceRef): bool
    {
        return $this->type === TransferNotifications::RECEIVED ? $this->source($sourceRef) !== null : $this->isActionable($sourceRef);
    }

    /** @param array<string, mixed> $sourceRef
     * @param  list<string>|null  $siteIds
     */
    private function source(array $sourceRef, ?array $siteIds = null): Transfer|TransferReceipt|TransferDiscrepancy|null
    {
        if (count($sourceRef) !== 2 || ! is_string($sourceRef['id'] ?? null) || ! is_int($sourceRef['version'] ?? null) || $sourceRef['version'] < 1) {
            return null;
        }
        $source = match ($this->type) {
            TransferNotifications::DISPATCHED => Transfer::query()->find($sourceRef['id']),
            TransferNotifications::RECEIVED => TransferReceipt::query()->find($sourceRef['id']),
            TransferNotifications::DISCREPANCY => TransferDiscrepancy::query()->find($sourceRef['id']),
            default => null,
        };
        if ($source === null) {
            return null;
        }
        $transfer = $source instanceof Transfer ? $source : $source->transfer;
        $sites = [$transfer->source_site_id, $transfer->destination_site_id];
        sort($sites, SORT_STRING);
        if ($sites[0] === $sites[1] || ($siteIds !== null && $siteIds !== $sites) || Site::query()->whereIn('id', $sites)->count() !== 2
            || $transfer->dispatched_at === null || $transfer->dispatched_by === null || in_array($transfer->status, ['DRAFT', 'CANCELLED'], true)) {
            return null;
        }
        if ($source instanceof Transfer) {
            return $sourceRef['version'] === $source->dispatched_version ? $source : null;
        }
        if ($source instanceof TransferReceipt) {
            return $sourceRef['version'] === $source->version && $source->version === 1 && $source->status === 'POSTED'
                && $source->site_id === $transfer->destination_site_id ? $source : null;
        }

        return $sourceRef['version'] === 1 && in_array($source->status, ['OPEN', 'RESOLVED'], true)
            && in_array($source->type, ['SHORT', 'EXCESS'], true) && $source->destination_site_id === $transfer->destination_site_id ? $source : null;
    }
}
