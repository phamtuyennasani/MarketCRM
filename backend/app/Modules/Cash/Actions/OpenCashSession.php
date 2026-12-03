<?php

declare(strict_types=1);

namespace App\Modules\Cash\Actions;

use App\Models\CashSession;
use App\Models\CashSource;
use App\Models\CashSourceUse;
use App\Models\RequestResult;
use App\Models\Shift;
use App\Models\User;
use App\Modules\Cash\CashAccess;
use App\Modules\Cash\CashLocks;
use App\Modules\Cash\Data\CashData;
use App\Support\Clock\Clock;
use App\Support\Decimal\Money;
use App\Support\Errors\DomainError;
use Illuminate\Support\Str;
use OverflowException;

final class OpenCashSession
{
    public function __construct(private CashAccess $access, private CashLocks $locks, private PostCashEvent $events, private Clock $clock) {}

    /**
     * Called by OpenShift inside its outer CommandRunner after calendar/site/period/shift locks.
     * B13 exposes no independent command that can activate cash or force a shift's mode.
     *
     * @param  array<string,mixed>  $input
     */
    public function open(User $actor, Shift $shift, array $input, string $requestResultId): CashSession
    {
        $this->access->assertFull();
        $data = CashData::opening($input);
        $this->locks->transaction();
        $this->access->authorize($actor, 'cash.view', $shift->site_id);
        $this->access->authorize($actor, 'cash.sessions.open', $shift->site_id);
        $this->locks->site($shift->site_id);
        $shift = $this->locks->shift($shift->site_id, $shift->id);
        $this->access->authorize($actor, 'cash.view', $shift->site_id);
        $this->access->authorize($actor, 'cash.sessions.open', $shift->site_id);
        $request = RequestResult::query()->whereKey($requestResultId)->firstOrFail();
        if ($request->actor_user_id !== $actor->id || $request->site_id !== $shift->site_id || $request->operation !== 'shifts.open'
            || $request->posted_at !== null || $request->result_reference !== null || $request->result_payload !== null) {
            throw new DomainError('CASH_OPENING_COMMAND_INVALID', 'Mở quỹ phải thuộc đúng lệnh mở ca đang thực hiện.');
        }
        $this->locks->assignedActor($shift->responsible_user_id, $shift->site_id);
        if (CashSession::query()->where('shift_id', $shift->id)->exists()) {
            throw new DomainError('CASH_SESSION_EXISTS', 'Ca đã có phiên quỹ.');
        }
        $session = CashSession::query()->create([
            'site_id' => $shift->site_id, 'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id,
            'expected_operating_mode' => 'STOCK_AND_CASH', 'responsible_user_id' => $shift->responsible_user_id,
            'state' => 'POSTING', 'opening_amount' => $data['opening_amount'], 'posted_balance' => '0', 'last_sequence' => 0, 'version' => 1,
            'opening_event_id' => null, 'opened_by' => $actor->id, 'opened_at' => $this->clock->now(),
        ]);
        $sources = $this->locks->sources($shift->site_id, $data['cash_source_ids']);
        $total = Money::of('0');
        try {
            foreach ($sources as $source) {
                if (! in_array($source->source_kind, ['MANAGER_FUNDING_RECEIPT', 'HANDOVER_RECEIPT'], true) || ! Money::of($source->confirmed_amount)->isPositive()
                    || ($source->source_kind === 'HANDOVER_RECEIPT' && $source->receiver_id !== $actor->id)) {
                    throw new DomainError('CASH_OPENING_SOURCE_INVALID', 'Quỹ dương chỉ nhận nguồn tiền thực nhận đã xác nhận.');
                }
                if (CashSourceUse::query()->where('cash_source_id', $source->id)->exists()) {
                    throw new DomainError('CASH_SOURCE_USED', 'Nguồn tiền đã được sử dụng.');
                }
                $total = $total->plus(Money::of($source->confirmed_amount));
            }
        } catch (OverflowException) {
            throw new DomainError('CASH_AMOUNT_LIMIT', 'Tổng nguồn quỹ vượt giới hạn lưu.', 422);
        }
        if ($total->compareTo(Money::of($data['opening_amount'])) !== 0) {
            throw new DomainError('CASH_OPENING_AMOUNT_MISMATCH', 'Tiền đầu ca phải bằng tổng nguồn đã xác nhận được chọn.');
        }
        if ($sources->isEmpty()) {
            $source = CashSource::query()->create([
                'site_id' => $shift->site_id, 'code' => 'ZERO-'.Str::uuid(), 'source_kind' => 'ZERO_OPENING_COUNT', 'confirmed_amount' => '0',
                'giver_id' => null, 'receiver_id' => $actor->id, 'confirmed_by' => $actor->id, 'confirmed_at' => $this->clock->now(),
                'evidence_note' => 'Người mở ca xác nhận đã kiểm đếm tiền đầu ca bằng0.', 'status' => 'CONFIRMED', 'version' => 1,
                'intended_shift_id' => $shift->id, 'intended_business_period_id' => $shift->business_period_id, 'request_result_id' => $requestResultId,
            ]);
            $sources->push($source);
        }
        foreach ($sources as $source) {
            CashSourceUse::query()->create([
                'cash_source_id' => $source->id, 'site_id' => $session->site_id, 'cash_session_id' => $session->id,
                'shift_id' => $session->shift_id, 'business_period_id' => $session->business_period_id,
                'purpose' => 'OPENING', 'amount' => $source->confirmed_amount, 'status' => 'POSTING', 'cash_event_id' => null,
                'actor_id' => $actor->id, 'posted_at' => $this->clock->now(),
            ]);
        }
        $event = $this->events->post($actor, $session, 'OPENING', 'CASH_SESSION', $session->id, $data['opening_amount']);
        $session->refresh()->fill(['state' => 'OPEN', 'opening_event_id' => $event->id])->save();

        return $session;
    }
}
