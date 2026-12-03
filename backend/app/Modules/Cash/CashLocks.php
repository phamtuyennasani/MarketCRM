<?php

declare(strict_types=1);

namespace App\Modules\Cash;

use App\Models\CashSession;
use App\Models\CashSource;
use App\Models\Shift;
use App\Models\Site;
use App\Models\User;
use App\Modules\Payments\PaymentRuntime;
use App\Support\Errors\DomainError;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\Collection;
use LogicException;

final class CashLocks
{
    public function __construct(private DatabaseManager $database, private PaymentRuntime $runtime) {}

    public function site(string $siteId, bool $activeMoney = true): Site
    {
        $this->transaction();
        $this->runtime->assertFull();
        $site = Site::query()->whereKey($siteId)->lockForUpdate()->firstOrFail();
        if (! $site->is_active || ($activeMoney && $site->opening_status !== 'READY_TO_OPERATE')) {
            throw new DomainError('CASH_SITE_NOT_READY', 'Điểm bán chưa sẵn sàng vận hành.');
        }
        if ($activeMoney) {
            $this->runtime->active($siteId);
        }

        return $site;
    }

    public function shift(string $siteId, string $shiftId): Shift
    {
        $shift = Shift::query()->whereKey($shiftId)->lockForUpdate()->firstOrFail();
        if ($shift->site_id !== $siteId || $shift->status !== 'OPEN' || $shift->operating_mode !== 'STOCK_AND_CASH') {
            throw new DomainError('CASH_SHIFT_INVALID', 'Quỹ yêu cầu ca tiền đang mở tại đúng điểm.');
        }

        return $shift;
    }

    public function session(Shift $shift, string $sessionId): CashSession
    {
        $session = CashSession::query()->whereKey($sessionId)->lockForUpdate()->firstOrFail();
        if ($session->site_id !== $shift->site_id || $session->shift_id !== $shift->id || $session->business_period_id !== $shift->business_period_id
            || $session->expected_operating_mode !== 'STOCK_AND_CASH' || $session->state !== 'OPEN') {
            throw new DomainError('CASH_SESSION_NOT_OPEN', 'Phiên quỹ không đang mở hoặc không thuộc đúng ca/kỳ.');
        }

        return $session;
    }

    /** @param list<string> $ids
     * @return Collection<int,CashSource>
     */
    public function sources(string $siteId, array $ids): Collection
    {
        $ids = array_values(array_unique($ids));
        sort($ids, SORT_STRING);
        $sources = CashSource::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
        if ($sources->count() !== count($ids) || $sources->contains(fn (CashSource $source): bool => $source->site_id !== $siteId || $source->status !== 'CONFIRMED')) {
            throw new DomainError('CASH_SOURCE_INVALID', 'Nguồn tiền không hợp lệ tại điểm này.');
        }

        return $sources;
    }

    public function assignedActor(string $actorId, string $siteId): User
    {
        $actor = User::query()->whereKey($actorId)->where('is_active', true)->whereHas('sites', fn ($query) => $query->whereKey($siteId))->first();
        if (! $actor) {
            throw new DomainError('CASH_PARTICIPANT_INVALID', 'Người giao/nhận hoặc chịu trách nhiệm phải đang hoạt động và được phân công đúng điểm.');
        }

        return $actor;
    }

    public function transaction(): void
    {
        if ($this->database->connection()->transactionLevel() < 1) {
            throw new LogicException('Cash writes require an existing business transaction.');
        }
    }
}
