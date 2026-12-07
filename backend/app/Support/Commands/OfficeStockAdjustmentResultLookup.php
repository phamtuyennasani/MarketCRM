<?php

declare(strict_types=1);

namespace App\Support\Commands;

use App\Models\AdminStockAdjustment;
use App\Models\AdminStockAdjustmentLine;
use App\Models\AuditLog;
use App\Models\RequestResult;
use App\Models\User;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Support\Crm\StockAdjustmentCreateAccess;
use App\Support\Decimal\Quantity;
use App\Support\Errors\DomainError;
use App\Support\Errors\RequestInProgress;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use JsonException;
use OverflowException;

/** Original immutable Admin adjustment ACK, with Office-only admission and no writes. */
final readonly class OfficeStockAdjustmentResultLookup
{
    public const string OPERATION = 'inventory.admin-adjustment.post';

    private const array RESULT_KEYS = ['document_id', 'code', 'site_id', 'status', 'version', 'reference_adjustment_id', 'stock_event_id', 'posted_by', 'posted_at', 'lines'];

    private const array LINE_KEYS = ['line_no', 'lot_id', 'product_id', 'condition', 'qty_before', 'qty_delta', 'qty_after', 'lot_balance_version_before', 'source_basis', 'notes'];

    public function __construct(private StockAdjustmentCreateAccess $access, private ReadSnapshot $snapshot, private CanonicalPayload $canonical) {}

    /** @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    public function read(User $actor, array $filters): array
    {
        foreach (array_keys($filters) as $field) {
            if (! in_array($field, ['operation', 'request_key', 'site_id'], true)) {
                throw ValidationException::withMessages([$field => 'Trường tra cứu kết quả điều chỉnh tồn không được hỗ trợ.']);
            }
        }
        $values = Validator::make($filters, ['operation' => ['required', 'string', Rule::in([self::OPERATION])],
            'request_key' => ['required', 'string', 'regex:/\A[\x21-\x7e]{1,128}\z/D'], 'site_id' => ['required', 'uuid']])->validate();
        $values['site_id'] = strtolower($values['site_id']);
        $this->access->readResult($actor, $values['site_id']);
        $captured = $this->snapshot->run(function (Connection $db) use ($actor, $values): ?array {
            $claim = RequestResult::on($db->getName())->where('actor_user_id', $actor->id)->where('operation', self::OPERATION)
                ->where('request_key', $values['request_key'])->where('site_id', $values['site_id'])->first();
            if ($claim === null || ! preg_match('/\A[0-9a-f]{64}\z/D', $claim->payload_hash)) {
                return null;
            }
            if ($claim->posted_at === null) {
                return $claim->result_payload === null && $claim->result_reference === null ? ['pending' => true] : null;
            }
            $safe = $this->typedResult($claim, $actor->id, $values['site_id']);
            if ($safe === null) {
                return null;
            }
            $audits = AuditLog::on($db->getName())->where('actor_user_id', $actor->id)->where('site_id', $values['site_id'])
                ->where('operation', self::OPERATION)->where('request_key', $values['request_key'])->limit(3)->get();
            $business = $audits->where('action', self::OPERATION);
            $completed = $audits->where('action', 'command.completed');
            if ($audits->count() !== 2 || $business->count() !== 1 || $completed->count() !== 1) {
                return null;
            }
            $posted = $business->first();
            $done = $completed->first();
            if ($posted->document_id !== $safe['document_id'] || $done->document_id !== $safe['document_id']
                || $posted->getAttribute('before_data') !== [] || $done->getAttribute('before_data') !== []
                || ! $this->matches($posted->getAttribute('after_data'), $safe)
                || ! $this->matches($done->getAttribute('after_data'), ['document_id' => $safe['document_id']])) {
                return null;
            }
            $doc = AdminStockAdjustment::on($db->getName())->whereKey($safe['document_id'])->where('site_id', $values['site_id'])
                ->where('posted_by', $actor->id)->first();
            if ($doc === null || $doc->status !== 'POSTED' || $doc->version !== 1 || $doc->code !== $safe['code']
                || $doc->reference_adjustment_id !== $safe['reference_adjustment_id']
                || $doc->posted_at->utc()->format('Y-m-d\TH:i:s.u\Z') !== $safe['posted_at']) {
                return null;
            }
            if ($doc->reference_adjustment_id !== null && ! $db->table('admin_stock_adjustments')->where('id', $doc->reference_adjustment_id)
                ->where('site_id', $values['site_id'])->exists()) {
                return null;
            }
            $lines = AdminStockAdjustmentLine::on($db->getName())->where('admin_stock_adjustment_id', $doc->id)->orderBy('line_no')->limit(201)->get();
            if ($lines->count() !== count($safe['lines'])) {
                return null;
            }
            $expected = [];
            foreach ($lines as $line) {
                if ($line->site_id !== $values['site_id']) {
                    return null;
                }
                $expected[] = ['line_no' => $line->line_no, 'lot_id' => $line->lot_id, 'product_id' => $line->product_id, 'condition' => $line->condition,
                    'qty_before' => $line->qty_before, 'qty_delta' => $line->qty_delta, 'qty_after' => $line->qty_after,
                    'lot_balance_version_before' => $line->lot_balance_version_before, 'source_basis' => $line->source_basis, 'notes' => $line->notes];
            }
            if (! $this->matches($safe['lines'], $expected)) {
                return null;
            }
            $events = $db->table('stock_events')->where('source_document_type', 'ADMIN_STOCK_ADJUSTMENT')->where('source_document_id', $doc->id)->limit(2)->get();
            if ($events->count() !== 1) {
                return null;
            }
            $event = $events->first();
            if ($event->id !== $safe['stock_event_id'] || $event->type !== 'ADMIN_STOCK_ADJUSTMENT' || $event->actor_id !== $actor->id
                || $event->idempotency_key !== hash('sha256', 'ADMIN_STOCK_ADJUSTMENT|'.$values['request_key'])) {
                return null;
            }
            $movements = $db->table('stock_movements as movement')->leftJoin('stock_locations as location', 'location.id', '=', 'movement.location_id')
                ->leftJoin('lots as lot', 'lot.id', '=', 'movement.lot_id')->where('movement.event_id', $event->id)->orderBy('movement.line_no')->limit(201)
                ->get(['movement.line_no', 'movement.event_type', 'movement.site_id', 'movement.location_type', 'movement.lot_id', 'movement.condition',
                    'movement.qty_delta', 'movement.shift_id', 'movement.business_period_id', 'location.type as actual_location_type',
                    'location.site_id as actual_site_id', 'lot.product_id']);
            if ($movements->count() !== count($expected)) {
                return null;
            }
            foreach ($movements as $index => $movement) {
                $line = $expected[$index];
                if ((int) $movement->line_no !== $line['line_no'] || $movement->event_type !== 'ADMIN_STOCK_ADJUSTMENT'
                    || $movement->site_id !== $values['site_id'] || $movement->actual_site_id !== $values['site_id']
                    || $movement->location_type !== 'SITE' || $movement->actual_location_type !== 'SITE'
                    || $movement->lot_id !== $line['lot_id'] || $movement->product_id !== $line['product_id']
                    || $movement->condition !== $line['condition'] || $movement->qty_delta !== $line['qty_delta']
                    || $movement->shift_id !== null || $movement->business_period_id !== null) {
                    return null;
                }
            }

            return ['pending' => false, 'result' => $safe];
        });
        // The original posting remains recoverable after later stock activity
        // or loss of write/Admin eligibility. Only its current native read grant
        // is needed, including for missing and pending outcomes.
        $this->access->readResult($actor, $values['site_id']);
        if ($captured === null) {
            throw $this->missing();
        }
        if ($captured['pending']) {
            throw new RequestInProgress(self::OPERATION, $values['request_key']);
        }

        return [...$captured['result'], 'operation' => self::OPERATION, 'request_key' => $values['request_key'], 'site_id' => $values['site_id']];
    }

    /** @return array<string,mixed>|null */
    private function typedResult(RequestResult $claim, string $actorId, string $siteId): ?array
    {
        $value = $claim->getAttribute('result_payload');
        if (! is_array($value) || count($value) !== count(self::RESULT_KEYS) || array_diff(self::RESULT_KEYS, array_keys($value)) !== []) {
            return null;
        }
        foreach (['document_id', 'stock_event_id', 'site_id', 'posted_by'] as $field) {
            if (! is_string($value[$field]) || ! Str::isUuid($value[$field])) {
                return null;
            }
        }
        if ($claim->result_reference !== $value['document_id'] || $value['site_id'] !== $siteId || $value['posted_by'] !== $actorId
            || $value['status'] !== 'POSTED' || $value['version'] !== 1 || ! is_string($value['code'])
            || ! preg_match('/\A[A-Z0-9][A-Z0-9_-]{0,59}\z/D', $value['code'])
            || ($value['reference_adjustment_id'] !== null && (! is_string($value['reference_adjustment_id']) || ! Str::isUuid($value['reference_adjustment_id'])))
            || ! is_string($value['posted_at']) || ! $this->instant($value['posted_at'])
            || ! is_array($value['lines']) || ! array_is_list($value['lines']) || count($value['lines']) < 1 || count($value['lines']) > 200) {
            return null;
        }
        $seen = [];
        foreach ($value['lines'] as $index => $line) {
            if (! is_array($line) || count($line) !== count(self::LINE_KEYS) || array_diff(self::LINE_KEYS, array_keys($line)) !== []
                || $line['line_no'] !== $index + 1 || ! is_string($line['lot_id']) || ! Str::isUuid($line['lot_id'])
                || ! is_string($line['product_id']) || ! Str::isUuid($line['product_id'])
                || ! in_array($line['condition'], ['SELLABLE', 'HOLD'], true)
                || ! is_int($line['lot_balance_version_before']) || $line['lot_balance_version_before'] < 0 || $line['lot_balance_version_before'] > 4294967295
                || ! $this->nullableText($line['source_basis'], 500) || ! $this->nullableText($line['notes'], 1000)) {
                return null;
            }
            $key = $line['lot_id'].'|'.$line['condition'];
            if (isset($seen[$key])) {
                return null;
            }
            $seen[$key] = true;
            try {
                foreach (['qty_before', 'qty_delta', 'qty_after'] as $field) {
                    if (! is_string($line[$field]) || Quantity::of($line[$field])->toString() !== $line[$field]) {
                        return null;
                    }
                }
                $before = Quantity::of($line['qty_before']);
                $delta = Quantity::of($line['qty_delta']);
                $after = Quantity::of($line['qty_after']);
                if ($before->isNegative() || $after->isNegative() || $delta->isZero() || $before->plus($delta)->compareTo($after) !== 0
                    || ($delta->isPositive() && $line['source_basis'] === null)) {
                    return null;
                }
            } catch (InvalidArgumentException|OverflowException) {
                return null;
            }
        }

        return $value;
    }

    private function nullableText(mixed $value, int $max): bool
    {
        return $value === null || (is_string($value) && trim($value) === $value && $value !== '' && mb_strlen($value) <= $max);
    }

    private function instant(string $value): bool
    {
        if (! preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}\.[0-9]{6}Z\z/D', $value)) {
            return false;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s.u\Z', $value, new DateTimeZone('UTC'));
        $errors = DateTimeImmutable::getLastErrors();

        return $date !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
            && $date->format('Y-m-d\TH:i:s.u\Z') === $value;
    }

    /** @param array<array-key,mixed> $expected */
    private function matches(mixed $value, array $expected): bool
    {
        try {
            return is_array($value) && $this->canonical->hash($value) === $this->canonical->hash($expected);
        } catch (InvalidArgumentException|JsonException) {
            return false;
        }
    }

    private function missing(): DomainError
    {
        return new DomainError('REQUEST_RESULT_NOT_FOUND', 'Chưa có kết quả xác định. Giữ nguyên mã yêu cầu để tra lại hoặc gửi lại cùng lệnh.', 404);
    }
}
