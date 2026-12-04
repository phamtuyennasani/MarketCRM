<?php

namespace App\Modules\Inventory\Actions;

use App\Models\Lot;
use App\Models\OpeningBalance;
use App\Models\Shift;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\StockEvent;
use App\Models\StockLocation;
use App\Models\StockMovement;
use App\Models\User;
use App\Modules\Inventory\Data\StockEventLine;
use App\Modules\Inventory\Sources\StockSourceRegistry;
use App\Modules\Transfers\Services\InterSiteTransferDisabled;
use App\Support\Clock\Clock;
use App\Support\Decimal\Quantity;
use App\Support\Errors\DomainError;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use LogicException;
use OverflowException;

final class PostStockEvent
{
    /** These persisted sources must prove the complete transfer movement pair. */
    private const array TRANSIT_SOURCES = [
        'TRANSFER_DISPATCH|TRANSFER',
        'TRANSFER_RECEIPT|TRANSFER_RECEIPT',
        'TRANSIT_WASTE|TRANSFER_TRANSIT_WASTE',
        'TRANSFER_RETURN_RECEIPT|TRANSFER_RETURN_RECEIPT',
        'TRANSFER_ADDITIONAL_DISPATCH|TRANSFER_COMPENSATION_POSTING',
        'TRANSFER_ADDITIONAL_RECEIPT|TRANSFER_COMPENSATION_POSTING',
    ];

    public function __construct(private DatabaseManager $database, private StockSourceRegistry $sources, private Clock $clock) {}

    /**
     * Participates in the caller's transaction; every exception must escape to its owner.
     * The outer CommandRunner owns idempotent replay and retry of the entire command.
     *
     * @param  list<array<string, mixed>>  $lines
     */
    public function post(User $actor, string $type, string $sourceType, string $sourceId, string $requestKey, array $lines): StockEvent
    {
        if ($this->database->connection()->transactionLevel() < 1) {
            throw new LogicException('PostStockEvent requires an existing business transaction.');
        }
        if (in_array($type.'|'.$sourceType, self::TRANSIT_SOURCES, true)) {
            InterSiteTransferDisabled::deny();
        }
        if (! User::query()->whereKey($actor->id)->where('is_active', true)->exists()) {
            throw new AuthorizationException('Tài khoản không hoạt động.');
        }
        Validator::make(['type' => $type, 'source_type' => $sourceType, 'source_id' => $sourceId, 'request_key' => $requestKey, 'lines' => $lines], [
            'type' => ['required', 'string', 'max:50', 'regex:/\A[A-Z][A-Z0-9_]*\z/D'],
            'source_type' => ['required', 'string', 'max:80', 'regex:/\A[A-Z][A-Z0-9_]*\z/D'],
            'source_id' => ['required', 'uuid'], 'request_key' => ['required', 'string', 'regex:/\A[\x21-\x7e]{1,128}\z/D'],
            'lines' => ['present', 'array', 'list'],
            'lines.*' => ['required', 'array:site_id,location_id,lot_id,condition,qty_delta,shift_id,business_period_id'],
            'lines.*.site_id' => ['required', 'uuid'], 'lines.*.location_id' => ['required', 'uuid'], 'lines.*.lot_id' => ['required', 'uuid'],
            'lines.*.condition' => ['required', Rule::in(['SELLABLE', 'HOLD'])], 'lines.*.qty_delta' => ['required', 'string'],
            'lines.*.shift_id' => ['nullable', 'uuid'], 'lines.*.business_period_id' => ['nullable', 'uuid'],
        ])->validate();
        $normalized = [];
        foreach ($lines as $index => $line) {
            $normalized[] = StockEventLine::fromValidated($line, $index)->toArray();
        }
        if ($type !== 'OPENING' && $normalized === []) {
            throw ValidationException::withMessages(['lines' => 'Phải có ít nhất một dòng phát sinh kho.']);
        }
        $resolver = $this->sources->resolve($sourceType);
        $sourceSites = $resolver->siteIds($sourceId);
        $siteIds = array_values(array_unique([...$sourceSites, ...array_column($normalized, 'site_id')]));
        sort($siteIds, SORT_STRING);
        $sites = Site::query()->whereIn('id', $siteIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        if ($sites->count() !== count($siteIds) || $siteIds === []) {
            throw new DomainError('STOCK_SITE_NOT_FOUND', 'Không tìm thấy đầy đủ điểm bán của chứng từ nguồn.');
        }
        $shiftIds = array_values(array_unique(array_filter(array_column($normalized, 'shift_id'))));
        sort($shiftIds, SORT_STRING);
        $shifts = Shift::query()->whereIn('id', $shiftIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        foreach ($normalized as $line) {
            if ($type === 'OPENING') {
                if ($line['shift_id'] !== null || $line['business_period_id'] !== null) {
                    throw new DomainError('STOCK_SHIFT_INVALID', 'Tồn đầu không thuộc ca hoặc kỳ kinh doanh.');
                }

                continue;
            }
            $site = $sites->get($line['site_id']);
            if (! $site || ! $site->is_active || $site->opening_status !== 'READY_TO_OPERATE') {
                throw new DomainError('STOCK_SITE_NOT_READY', 'Điểm bán chưa sẵn sàng vận hành.');
            }
            $officeShiftOptional = ($type === 'SUPPLIER_RECEIPT' && $sourceType === 'GOODS_RECEIPT')
                || ($type === 'ADMIN_STOCK_ADJUSTMENT' && $sourceType === 'ADMIN_STOCK_ADJUSTMENT');
            if ($officeShiftOptional && $line['shift_id'] === null && $line['business_period_id'] === null) {
                if (Shift::query()->where('site_id', $line['site_id'])->where('status', 'COUNTING')->lockForUpdate()->exists()) {
                    throw new DomainError('SITE_COUNTING_IN_PROGRESS', 'Sạp đang có phiên kiểm kê chưa hoàn tất; không thể nhập kho hoặc điều chỉnh tồn lúc này.', 409);
                }

                continue;
            }
            $shift = $shifts->get($line['shift_id']);
            // These two dedicated source resolvers prove a persisted, approved
            // count is POSTING for this close actor. No ordinary source can use
            // COUNTING, and no caller-supplied flag can bypass the shift guard.
            $countPosting = ($type === 'WASTE' && $sourceType === 'STOCK_COUNT_WASTE')
                || ($type === 'COUNT_ADJUSTMENT' && $sourceType === 'STOCK_COUNT_ADJUSTMENT');
            $validStatus = $countPosting ? 'COUNTING' : 'OPEN';
            if (! $shift || $shift->status !== $validStatus || $shift->site_id !== $line['site_id'] || $shift->business_period_id !== $line['business_period_id']) {
                throw new DomainError('STOCK_SHIFT_INVALID', 'Ca ghi sổ phải đang mở và thuộc đúng điểm, đúng kỳ.');
            }
        }
        $resolver->authorize($actor, $type, $sourceId, $normalized);
        $currentSourceSites = $resolver->siteIds($sourceId);
        sort($currentSourceSites, SORT_STRING);
        $originalSourceSites = array_values(array_unique($sourceSites));
        sort($originalSourceSites, SORT_STRING);
        if ($currentSourceSites !== $originalSourceSites) {
            throw new DomainError('STOCK_SOURCE_SCOPE_MISMATCH', 'Điểm bán trên chứng từ nguồn đã thay đổi.');
        }
        $eventKey = hash('sha256', $type.'|'.$requestKey);
        if (StockEvent::query()->where('idempotency_key', $eventKey)->exists()) {
            throw new DomainError('STOCK_EVENT_KEY_CONFLICT', 'Sự kiện đã ghi với mã yêu cầu này. Hãy tra lại kết quả lệnh gốc.');
        }
        if (StockEvent::query()->where('type', $type)->where('source_document_type', $sourceType)->where('source_document_id', $sourceId)->exists()) {
            throw new DomainError('STOCK_SOURCE_ALREADY_POSTED', 'Chứng từ nguồn đã phát sinh kho.');
        }
        $locations = StockLocation::query()->whereIn('id', array_unique(array_column($normalized, 'location_id')))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $lots = Lot::query()->whereIn('id', array_unique(array_column($normalized, 'lot_id')))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $keys = [];
        foreach ($normalized as $index => $line) {
            $location = $locations->get($line['location_id']);
            $lot = $lots->get($line['lot_id']);
            if (! $location || ! $lot || ($location->type === 'SITE' && $location->site_id !== $line['site_id'])
                || ($location->type === 'TRANSIT' && (! in_array($type.'|'.$sourceType, self::TRANSIT_SOURCES, true)
                    || $location->site_id !== null || $location->transfer_id === null))
                || ! in_array($location->type, ['SITE', 'TRANSIT'], true)) {
                throw new DomainError('STOCK_LINE_SCOPE_MISMATCH', 'Vị trí hoặc lô hàng không thuộc phạm vi ghi sổ.');
            }
            // This is server-derived after the resolver has proved the source
            // and after locking the location; callers cannot supply the type.
            $normalized[$index]['location_type'] = $location->type;
            if ($sourceType === 'OPENING' && ($lot->origin_type !== 'OPENING' || ! OpeningBalance::query()->whereKey($lot->opening_balance_id)->where('status', 'POSTED')->exists())) {
                throw new DomainError('STOCK_SOURCE_LINES_MISMATCH', 'Lô tồn đầu phải có chứng từ gốc đã ghi sổ.');
            }
            $keys[$this->balanceKey($line)] = $line;
        }
        ksort($keys);
        $balances = [];
        $quantities = [];
        foreach ($keys as $key => $line) {
            $balance = StockBalance::query()->where('location_id', $line['location_id'])->where('lot_id', $line['lot_id'])->where('condition', $line['condition'])->lockForUpdate()->first();
            $balances[$key] = $balance;
            $quantities[$key] = Quantity::of($balance->qty ?? '0.000');
        }
        foreach ($normalized as $index => $line) {
            $key = $this->balanceKey($line);
            try {
                $next = $quantities[$key]->plus(Quantity::of($line['qty_delta']));
            } catch (OverflowException) {
                throw ValidationException::withMessages(['lines.'.$index.'.qty_delta' => 'Số dư kho vượt giới hạn lưu trữ.']);
            }
            if ($next->isNegative()) {
                throw new DomainError('STOCK_INSUFFICIENT', 'Không đủ tồn kho tại vị trí và tình trạng yêu cầu.', 409, ['line_no' => $index + 1]);
            }
            $quantities[$key] = $next;
        }
        $instant = $this->clock->now();
        try {
            $event = StockEvent::query()->create(['type' => $type, 'source_document_type' => $sourceType, 'source_document_id' => $sourceId,
                'actor_id' => $actor->id, 'posted_at' => $instant, 'idempotency_key' => $eventKey]);
        } catch (QueryException $exception) {
            if ((int) ($exception->errorInfo[1] ?? 0) === 1062 && str_contains($exception->getMessage(), 'stock_events_source_unique')) {
                throw new DomainError('STOCK_SOURCE_ALREADY_POSTED', 'Chứng từ nguồn đã phát sinh kho.');
            }
            if ((int) ($exception->errorInfo[1] ?? 0) === 1062 && str_contains($exception->getMessage(), 'stock_events_idempotency_key_unique')) {
                throw new DomainError('STOCK_EVENT_KEY_CONFLICT', 'Sự kiện đã ghi với mã yêu cầu này. Hãy tra lại kết quả lệnh gốc.');
            }
            throw $exception;
        }
        foreach ($normalized as $index => $line) {
            StockMovement::query()->create([...$line, 'event_id' => $event->id, 'event_type' => $type, 'line_no' => $index + 1]);
        }
        foreach ($keys as $key => $line) {
            $balance = $balances[$key] ?? new StockBalance;
            $balance->fill(['location_id' => $line['location_id'], 'lot_id' => $line['lot_id'], 'condition' => $line['condition'],
                'qty' => $quantities[$key]->toString(), 'version' => $balance->exists ? $balance->version + 1 : 1])->save();
        }

        return $event;
    }

    /** @param array<string, mixed> $line */
    private function balanceKey(array $line): string
    {
        return $line['location_id'].'|'.$line['lot_id'].'|'.$line['condition'];
    }
}
