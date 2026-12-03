<?php

declare(strict_types=1);

namespace App\Modules\Payments\CashClose\Notifications;

use App\Models\CashHandover;
use App\Models\CashHandoverLine;
use App\Models\CashHandoverReceipt;
use App\Models\CashHandoverResolution;
use App\Models\Site;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Notifications\Sources\SourceResolver;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class CashHandoverSourceResolver implements SourceResolver
{
    public function __construct(private string $type, private Access $access)
    {
        if (! in_array($type, CashHandoverNotifications::TYPES, true)) {
            throw new InvalidArgumentException('Unsupported handover notification type.');
        }
    }

    public function recipientIds(array $sourceRef, array $siteIds): array
    {
        $proven = CashHandoverNotificationSource::read($this->type, $sourceRef, $siteIds);

        return $proven === null ? [] : $this->recipients($proven);
    }

    /** @param array{source:CashHandover|CashHandoverReceipt|CashHandoverResolution,graph:array<string,mixed>} $proven
     * @return list<string>
     */
    public function recipients(array $proven): array
    {
        $siteId = $proven['source']->site_id;
        if (! Site::query()->whereKey($siteId)->where('is_active', true)->exists()) {
            return [];
        }
        $ids = [];
        foreach (User::query()->where('is_active', true)->whereHas('sites', fn ($q) => $q->whereKey($siteId))->orderBy('id')->cursor() as $actor) {
            if ($this->authorized($actor, $proven)) {
                $ids[] = $actor->id;
            }
        }

        return $ids;
    }

    public function canView(User $user, array $sourceRef, array $siteIds): bool
    {
        if (! $this->mayRead($user, $sourceRef, $siteIds)) {
            return false;
        }
        $proven = CashHandoverNotificationSource::read($this->type, $sourceRef, $siteIds);

        return $proven !== null && $this->authorized($user, $proven);
    }

    public function describe(User $user, array $sourceRef, array $siteIds): array
    {
        if (! $this->canView($user, $sourceRef, $siteIds)) {
            throw new AuthorizationException('Bạn không còn quyền xem thông báo bàn giao này tại điểm.');
        }
        $proven = CashHandoverNotificationSource::read($this->type, $sourceRef, $siteIds);
        if ($proven === null) {
            throw new AuthorizationException('Nguồn thông báo bàn giao không còn hợp lệ.');
        }
        $source = $proven['source'];

        return ['title' => match ($this->type) {
            CashHandoverNotifications::SENT => 'Có chứng từ bàn giao quỹ cần đối chiếu',
            CashHandoverNotifications::RECEIVED => 'Đã ghi nhận một lần nhận tiền bàn giao',
            CashHandoverNotifications::DISCREPANCY => 'Có báo nhận thiếu hoặc tranh chấp bàn giao',
            default => 'Đã ghi nhận xử lý trách nhiệm bàn giao',
        }, 'body' => 'Mở chứng từ để kiểm tra người giao nhận và trạng thái hiện tại.',
            'route' => '/crm/cash-handovers/'.($source instanceof CashHandover ? $source->id : $source->handover_id)];
    }

    public function isActionable(array $sourceRef): bool
    {
        if (! in_array($this->type, [CashHandoverNotifications::SENT, CashHandoverNotifications::DISCREPANCY], true)) {
            return false;
        }
        $proven = CashHandoverNotificationSource::read($this->type, $sourceRef);
        if ($proven === null) {
            return false;
        }
        foreach ($this->lines($proven) as $line) {
            if ($line['outstanding_amount'] !== '0') {
                return true;
            }
        }

        return false;
    }

    public function isDeliverable(array $sourceRef): bool
    {
        return $this->type === CashHandoverNotifications::SENT
            ? $this->isActionable($sourceRef) : CashHandoverNotificationSource::read($this->type, $sourceRef) !== null;
    }

    /** @param array{source:CashHandover|CashHandoverReceipt|CashHandoverResolution,graph:array<string,mixed>} $proven */
    private function authorized(User $actor, array $proven): bool
    {
        $siteId = $proven['source']->site_id;
        if (! $this->access->allows($actor, 'notifications.view', $siteId)) {
            return false;
        }
        if ($this->access->allows($actor, 'cash.view', $siteId) && $this->access->allows($actor, 'cash.handover.resolve', $siteId)) {
            return true;
        }
        if (! $this->access->allows($actor, 'cash.handover', $siteId)) {
            return false;
        }
        foreach ($this->lines($proven) as $line) {
            if (in_array($actor->id, [$line['giver_id'], $line['recipient_id'], $line['custody_holder_id']], true)) {
                return true;
            }
        }

        return false;
    }

    /** @param array{source:CashHandover|CashHandoverReceipt|CashHandoverResolution,graph:array<string,mixed>} $proven
     * @return list<array<string,mixed>>
     */
    private function lines(array $proven): array
    {
        $source = $proven['source'];

        return $source instanceof CashHandover ? $proven['graph']['lines']
            : array_values(array_filter($proven['graph']['lines'], fn (array $line): bool => $line['id'] === $source->handover_line_id));
    }

    /** Scope and ownership are checked before any financial proof can be read.
     * @param  array<string,mixed>  $ref
     * @param  list<string>  $sites
     */
    private function mayRead(User $actor, array $ref, array $sites): bool
    {
        if (config('crm.schema_profile') !== 'full' || ! is_string($ref['id'] ?? null) || ! Str::isUuid($ref['id'])) {
            return false;
        }
        $source = match ($this->type) {
            CashHandoverNotifications::SENT => CashHandover::query()->whereKey($ref['id'])->first(),
            CashHandoverNotifications::RECEIVED => CashHandoverReceipt::query()->whereKey($ref['id'])->first(),
            default => CashHandoverResolution::query()->whereKey($ref['id'])->first(),
        };
        if ($source === null || $sites !== [$source->site_id]) {
            return false;
        }
        $query = CashHandoverLine::query()->where('handover_id', $source instanceof CashHandover ? $source->id : $source->handover_id);
        if (! $source instanceof CashHandover) {
            $query->whereKey($source->handover_line_id);
        }
        $lines = $query->get(['id', 'giver_id', 'recipient_id', 'custody_holder_id'])->map->getAttributes()->all();

        return $this->authorized($actor, ['source' => $source, 'graph' => ['lines' => array_values($lines)]]);
    }
}
