<?php

namespace Tests\Support;

use App\Models\CashSession;
use App\Models\RequestResult;
use App\Models\Shift;
use App\Models\User;
use App\Modules\Cash\Actions\OpenCashSession;
use App\Modules\Cash\CashAccess;
use App\Modules\Cash\Data\CashData;
use App\Modules\Cash\Queries\CashQuery;
use App\Modules\Shifts\CalendarLocks;
use App\Support\Clock\Clock;
use App\Support\Commands\CommandContext;
use App\Support\Commands\CommandRunner;
use App\Support\Errors\DomainError;

/** Test-only caller for the internal B13 primitive; public cash activation remains a B19 workflow. */
final class CashOpeningCommand
{
    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function handle(User $actor, string $key, string $siteId, string $periodId, array $input): array
    {
        $input = CashData::opening($input);
        $context = new CommandContext($actor->id, 'shifts.open', $key, $siteId);

        return app(CommandRunner::class)->run($context, ['period_id' => $periodId, 'opening' => $input], function () use ($actor, $context, $siteId, $periodId, $input): array {
            app(CalendarLocks::class)->acquire([$siteId]);
            if (Shift::query()->where('site_id', $siteId)->whereIn('status', ['OPEN', 'COUNTING'])->exists()) {
                throw new DomainError('SITE_HAS_ACTIVE_SHIFT', 'Điểm đã có ca mở.');
            }
            if (Shift::query()->where('site_id', $siteId)->where('business_period_id', $periodId)->exists()) {
                throw new DomainError('SITE_PERIOD_ALREADY_USED', 'Điểm/kỳ đã được sử dụng.');
            }
            $shift = Shift::query()->create(['site_id' => $siteId, 'business_period_id' => $periodId, 'status' => 'OPEN',
                'operating_mode' => 'STOCK_AND_CASH', 'responsible_user_id' => $actor->id, 'opened_by' => $actor->id, 'opened_at' => app(Clock::class)->now(), 'version' => 1]);
            $request = RequestResult::query()->where('operation', $context->operation)->where('request_key', $context->requestKey)->firstOrFail();
            $session = app(OpenCashSession::class)->open($actor, $shift, $input, $request->id);

            return [...CashQuery::sessionResult($session), 'document_id' => $shift->id];
        }, fn (array $result) => app(CashAccess::class)->result($actor, CashSession::query()->findOrFail($result['cash_session_id'])->site_id, 'cash.sessions.open'));
    }
}
