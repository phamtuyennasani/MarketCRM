<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Notifications;

use App\Models\ShiftCloseSnapshot;
use App\Models\Site;
use App\Models\StockCount;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Notifications\Sources\SourceResolver;
use Illuminate\Auth\Access\AuthorizationException;
use InvalidArgumentException;

final class InventoryNotificationSourceResolver implements SourceResolver
{
    public function __construct(private string $type, private Access $access)
    {
        if (! in_array($type, [StockCountNotifications::SUBMITTED, StockCountNotifications::APPROVED, StockCountNotifications::RETURNED, StockCountNotifications::CLOSED], true)) {
            throw new InvalidArgumentException('Unsupported inventory notification source.');
        }
    }

    /** @param array<string, mixed> $sourceRef
     * @param  list<string>  $siteIds
     * @return list<string>
     */
    public function recipientIds(array $sourceRef, array $siteIds): array
    {
        $source = $this->source($sourceRef, $siteIds);
        if (! $source) {
            return [];
        }
        $submitter = $source instanceof StockCount ? $source->submitted_by : $source->count?->submitted_by;
        $recipients = [];
        foreach (User::query()->where('is_active', true)->whereHas('sites', fn ($query) => $query->whereKey($source->site_id))->orderBy('id')->cursor() as $user) {
            if (! $this->access->allows($user, 'notifications.view', $source->site_id) || ! $this->canView($user, $sourceRef, $siteIds)) {
                continue;
            }
            $approver = $this->access->allows($user, 'inventory.adjust', $source->site_id);
            $resultManager = $approver || $this->access->allows($user, 'shifts.close', $source->site_id);
            if (($this->type === StockCountNotifications::SUBMITTED && $approver)
                || ($this->type === StockCountNotifications::RETURNED && $user->id === $submitter)
                || (in_array($this->type, [StockCountNotifications::APPROVED, StockCountNotifications::CLOSED], true) && ($resultManager || $user->id === $submitter))) {
                $recipients[] = $user->id;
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

        return $source !== null && $this->access->allows($user, 'stock.view', $source->site_id)
            && $this->access->allows($user, 'shifts.view', $source->site_id);
    }

    /** @param array<string, mixed> $sourceRef
     * @param  list<string>  $siteIds
     * @return array{title: string, body: string, route: string}
     */
    public function describe(User $user, array $sourceRef, array $siteIds): array
    {
        if (! $this->canView($user, $sourceRef, $siteIds)) {
            throw new AuthorizationException('Bạn không có quyền xem nguồn kiểm kê hoặc ca tại điểm này.');
        }

        // No notes, quantities, images, identities or costs are embedded here.
        return match ($this->type) {
            StockCountNotifications::SUBMITTED => ['title' => 'Kiểm kê chờ duyệt', 'body' => 'Một phiên kiểm kê đã được gửi để duyệt.', 'route' => '/crm/stock-counts/'.$sourceRef['id']],
            StockCountNotifications::APPROVED => ['title' => 'Kiểm kê đã được duyệt', 'body' => 'Phiên kiểm kê đã được duyệt. Mở chứng từ để xem trạng thái hiện tại.', 'route' => '/crm/stock-counts/'.$sourceRef['id']],
            StockCountNotifications::RETURNED => ['title' => 'Kiểm kê cần bổ sung', 'body' => 'Phiên kiểm kê đã được trả lại để bổ sung.', 'route' => '/crm/stock-counts/'.$sourceRef['id']],
            StockCountNotifications::CLOSED => ['title' => 'Ca đã chốt thành công', 'body' => 'Biên bản chốt ca đã được lưu.', 'route' => '/crm/shifts/'.$this->source($sourceRef)?->shift_id.'/close-report'],
            default => throw new InvalidArgumentException('Unsupported inventory notification source.'),
        };
    }

    /** @param array<string, mixed> $sourceRef */
    public function isActionable(array $sourceRef): bool
    {
        $source = $this->source($sourceRef);
        if (! $source instanceof StockCount) {
            return false;
        }

        return ($this->type === StockCountNotifications::SUBMITTED && $source->status === 'SUBMITTED' && $source->version === $sourceRef['version'])
            || ($this->type === StockCountNotifications::RETURNED && $source->status === 'DRAFT' && $source->version === $sourceRef['version']);
    }

    /** @param array<string, mixed> $sourceRef */
    public function isDeliverable(array $sourceRef): bool
    {
        return in_array($this->type, [StockCountNotifications::SUBMITTED, StockCountNotifications::RETURNED], true)
            ? $this->isActionable($sourceRef) : $this->source($sourceRef) !== null;
    }

    /** @param array<string, mixed> $sourceRef
     * @param  list<string>|null  $siteIds
     */
    private function source(array $sourceRef, ?array $siteIds = null): StockCount|ShiftCloseSnapshot|null
    {
        if (count($sourceRef) !== 2 || ! is_string($sourceRef['id'] ?? null) || ! is_int($sourceRef['version'] ?? null) || $sourceRef['version'] < 1) {
            return null;
        }
        $source = $this->type === StockCountNotifications::CLOSED
            ? ShiftCloseSnapshot::query()->find($sourceRef['id']) : StockCount::query()->find($sourceRef['id']);
        if (! $source || $sourceRef['version'] > $source->version || ($siteIds !== null && $siteIds !== [$source->site_id])
            || ! Site::query()->whereKey($source->site_id)->exists()) {
            return null;
        }
        if ($source instanceof ShiftCloseSnapshot) {
            return $sourceRef['version'] === $source->version
                && $source->shift()->where('status', 'CLOSED')->where('site_id', $source->site_id)->exists()
                && $source->count()->where('site_id', $source->site_id)->where('shift_id', $source->shift_id)->where('status', 'POSTED')->exists() ? $source : null;
        }
        if (! $source->shift()->where('site_id', $source->site_id)->exists()) {
            return null;
        }

        return match ($this->type) {
            StockCountNotifications::SUBMITTED => $source->submitted_at !== null ? $source : null,
            StockCountNotifications::APPROVED => $source->approved_at !== null && $source->approved_version === $sourceRef['version']
                && in_array($source->status, ['APPROVED', 'POSTING', 'POSTED'], true) ? $source : null,
            StockCountNotifications::RETURNED => $source->returned_at !== null ? $source : null,
            default => null,
        };
    }
}
