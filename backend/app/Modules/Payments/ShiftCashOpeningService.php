<?php

declare(strict_types=1);

namespace App\Modules\Payments;

use App\Models\CashSession;
use App\Models\RequestResult;
use App\Models\Shift;
use App\Models\User;
use App\Modules\Cash\Actions\OpenCashSession;
use App\Modules\Cash\CashAccess;
use App\Modules\Cash\Data\CashData;
use App\Modules\Cash\Queries\CashQuery;
use App\Modules\Payments\Contracts\ShiftCashOpening;
use App\Support\Commands\CanonicalPayload;
use App\Support\Commands\CommandContext;
use App\Support\Errors\DomainError;
use Illuminate\Validation\ValidationException;

final class ShiftCashOpeningService implements ShiftCashOpening
{
    public function __construct(private OpenCashSession $opening, private CashAccess $access,
        private ShiftOpeningResultLookup $results, private CanonicalPayload $canonical) {}

    public function canonicalInput(User $actor, array $input): array
    {
        if (! array_key_exists('opening', $input)) {
            return $input;
        }
        if (! is_array($input['opening'])) {
            throw ValidationException::withMessages(['opening' => 'Cần thông tin tiền đầu ca và các nguồn đã nhận.']);
        }
        $opening = $input['opening'];
        if (is_array($opening['cash_source_ids'] ?? null)) {
            $opening['cash_source_ids'] = array_map(fn (mixed $id): mixed => is_string($id) ? strtolower($id) : $id, $opening['cash_source_ids']);
        }

        return ['business_period_id' => strtolower($input['business_period_id']), 'site_id' => strtolower($input['site_id']),
            'responsible_user_id' => strtolower($input['responsible_user_id'] ?? $actor->id),
            'opening' => CashData::opening($opening)];
    }

    public function opened(User $actor, Shift $shift, array $input, CommandContext $context): ?array
    {
        $this->assertForMode($shift->operating_mode, $input);
        if ($shift->operating_mode === 'STOCK_ONLY') {
            return null;
        }
        if (! is_array($input['opening'] ?? null)) {
            throw ValidationException::withMessages(['opening' => 'Ca có quỹ phải xác nhận tiền đầu ca, kể cả số0.']);
        }
        $request = RequestResult::query()->where('operation', $context->operation)->where('request_key', $context->requestKey)
            ->where('actor_user_id', $actor->id)->where('site_id', $shift->site_id)->firstOrFail();
        $session = $this->opening->open($actor, $shift, $input['opening'], $request->id);

        return CashQuery::sessionResult($session);
    }

    public function assertForMode(string $mode, array $input): void
    {
        if ($mode === 'STOCK_ONLY') {
            if (array_key_exists('opening', $input)) {
                throw ValidationException::withMessages(['opening' => 'Ca chỉ kho không nhận thông tin mở quỹ.']);
            }

            return;
        }
        if ($mode !== 'STOCK_AND_CASH') {
            throw new DomainError('SHIFT_MODE_INVALID', 'Chế độ ca không hợp lệ.', 409);
        }
        if (! is_array($input['opening'] ?? null)) {
            throw ValidationException::withMessages(['opening' => 'Ca có quỹ phải xác nhận tiền đầu ca, kể cả số0.']);
        }
    }

    public function authorizeResult(User $actor, Shift $shift, array $result, CommandContext $context): void
    {
        if ($shift->operating_mode === 'STOCK_ONLY') {
            app(StockOnlyShiftOpening::class)->authorizeResult($actor, $shift, $result, $context);

            return;
        }
        $this->access->result($actor, $shift->site_id, 'cash.sessions.open');
        $request = RequestResult::query()->where('operation', $context->operation)->where('request_key', $context->requestKey)
            ->where('actor_user_id', $actor->id)->where('site_id', $shift->site_id)->firstOrFail();
        if ($request->posted_at !== null) {
            $this->results->read($actor, $shift, $request, $result);

            return;
        }
        // The report connection cannot observe this new, uncommitted session.
        // On replay/lookup the committed origin is verified in a separate RR.
        $cash = $result['cash_session'] ?? null;
        if (! is_array($cash) || ! is_string($cash['cash_session_id'] ?? null)) {
            throw new DomainError('REQUEST_RESULT_NOT_FOUND', 'Kết quả mở ca thiếu phiên quỹ.', 404);
        }
        $session = CashSession::query()->whereKey($cash['cash_session_id'])->where('shift_id', $shift->id)
            ->where('site_id', $shift->site_id)->where('opened_by', $actor->id)->first();
        if ($session === null || $session->state !== 'OPEN' || $session->version !== 1 || $session->last_sequence !== '1'
            || $this->canonical->hash($cash) !== $this->canonical->hash(CashQuery::sessionResult($session))) {
            throw new DomainError('REQUEST_RESULT_NOT_FOUND', 'Kết quả mở ca không khớp phiên quỹ đã tạo.', 404);
        }
    }
}
