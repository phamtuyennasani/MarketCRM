<?php

declare(strict_types=1);

namespace App\Modules\Payments;

use App\Models\RequestResult;
use App\Models\Shift;
use App\Models\User;
use App\Modules\Cash\CashAccess;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\CashClose\Services\CashCountSources;
use App\Modules\Payments\Refunds\Queries\RefundRows;
use App\Modules\Payments\Refunds\Services\CashProjectionHistory;
use App\Modules\Payments\Services\ShiftOpeningClaim;
use App\Modules\Shifts\ShiftPolicy;
use App\Support\Commands\CanonicalPayload;
use App\Support\Errors\DomainError;

final class ShiftOpeningResultLookup
{
    public function __construct(private ReadSnapshot $snapshots, private RefundRows $rows, private CashCountSources $sources,
        private CashProjectionHistory $history, private ShiftOpeningClaim $claims, private CashAccess $access,
        private ShiftPolicy $shifts, private CanonicalPayload $canonical) {}

    /** @param array<string,mixed> $result
     * @return array<string,mixed>
     */
    public function read(User $actor, Shift $shift, RequestResult $request, array $result): array
    {
        $this->shifts->authorizeView($actor, $shift);
        $this->access->result($actor, $shift->site_id, 'cash.sessions.open');
        if (! is_array($result['cash_session'] ?? null) || ! is_string($result['cash_session']['cash_session_id'] ?? null)) {
            throw $this->missing();
        }
        $safe = $this->snapshots->run(function () use ($actor, $shift, $request, $result): array {
            $connection = 'mysql_report';
            $shiftRow = $this->rows->row('shifts', $shift->id, $connection);
            $cash = $this->rows->row('cash_sessions', $result['cash_session']['cash_session_id'], $connection);
            $claim = $this->rows->row('request_results', $request->id, $connection);
            if ($claim['actor_user_id'] !== $actor->id || $claim['site_id'] !== $shift->site_id
                || $cash['shift_id'] !== $shift->id || $cash['site_id'] !== $shift->site_id
                || $cash['opened_by'] !== $actor->id || $cash['expected_operating_mode'] !== 'STOCK_AND_CASH'
                || $cash['business_period_id'] !== $shiftRow['business_period_id']) {
                throw $this->missing();
            }
            $event = $this->rows->row('cash_events', $cash['opening_event_id'], $connection);
            $this->sources->verify($cash, [$event], $connection, false);
            $uses = $this->rows->read('cash_source_uses', $connection, ['cash_session_id' => $cash['id'], 'purpose' => 'OPENING']);
            $ids = $cash['opening_amount'] === '0' ? [] : array_column($uses, 'cash_source_id');
            $prefix = $this->history->prefix($cash['id'], 1, '1', $connection);
            $this->claims->verifyCommitted($claim, $shiftRow, $cash, $prefix, $ids);
            $expected = $this->claims->publicResult($shiftRow, $cash, $prefix);
            if ($this->canonical->hash($expected) !== $this->canonical->hash($result)
                || $this->canonical->hash($claim['result_payload']) !== $this->canonical->hash($result)) {
                throw $this->missing();
            }

            return $expected;
        });
        $this->shifts->authorizeView($actor, $shift);
        $this->access->result($actor, $shift->site_id, 'cash.sessions.open');

        return $safe;
    }

    private function missing(): DomainError
    {
        return new DomainError('REQUEST_RESULT_NOT_FOUND', 'Kết quả mở ca không chứng minh đúng phiên quỹ gốc. Giữ mã yêu cầu để kiểm tra.', 404);
    }
}
