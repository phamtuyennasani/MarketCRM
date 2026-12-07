<?php

declare(strict_types=1);

namespace App\Support\Commands;

use App\Models\AuditLog;
use App\Models\GoodsReceiptLine;
use App\Models\RequestResult;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Support\Clock\Clock;
use App\Support\Crm\PlanDetailSource;
use App\Support\Decimal\Quantity;
use App\Support\Errors\DomainError;
use App\Support\Errors\RequestInProgress;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use JsonException;
use OverflowException;

/** Office-only original direct receipt result; neither posts nor reconstructs the original input hash. */
final readonly class OfficeDirectReceiptResultLookup
{
    public const string OPERATION = 'purchasing.admin-receipt.post';

    private const array RESULT_KEYS = ['document_id', 'code', 'status', 'receipt_channel', 'delivery_ref', 'version', 'total_qty',
        'plan_id', 'plan_status', 'plan_version', 'lot_ids', 'stock_event_id', 'shift_id', 'business_period_id', 'posted_at'];

    public function __construct(private Access $access, private ReadSnapshot $snapshot, private PlanDetailSource $source,
        private CanonicalPayload $canonical, private Clock $clock) {}

    /** @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    public function read(User $actor, array $filters): array
    {
        foreach (array_keys($filters) as $field) {
            if (! in_array($field, ['operation', 'request_key', 'site_id'], true)) {
                throw ValidationException::withMessages([$field => 'Trường tra cứu kết quả nhập trực tiếp không được hỗ trợ.']);
            }
        }
        $values = Validator::make($filters, ['operation' => ['required', 'string', Rule::in([self::OPERATION])],
            'request_key' => ['required', 'string', 'regex:/\A[\x21-\x7e]{1,128}\z/D'], 'site_id' => ['required', 'uuid']])->validate();
        $values['site_id'] = strtolower($values['site_id']);
        $this->authorize($actor, $values['site_id']);
        $captured = $this->snapshot->run(function (Connection $db) use ($actor, $values): ?array {
            $claim = RequestResult::on($db->getName())->where('actor_user_id', $actor->id)->where('operation', self::OPERATION)
                ->where('request_key', $values['request_key'])->where('site_id', $values['site_id'])->first();
            if ($claim === null) {
                return null;
            }
            if (! preg_match('/\A[0-9a-f]{64}\z/D', $claim->payload_hash)) {
                return null;
            }
            if ($claim->posted_at === null) {
                return $claim->result_payload === null && $claim->result_reference === null ? ['pending' => true] : null;
            }
            $safe = $this->typedResult($claim);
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
            try {
                // This source accepts a supplied snapshot connection: do not nest
                // its public read model or open another ReadSnapshot here.
                $facts = $this->source->capture($db, 'RECEIPT', $safe['document_id'], $values['site_id'], false,
                    $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z'));
            } catch (DomainError|ModelNotFoundException) {
                return null;
            }
            $receipt = $facts['receipt'];
            $plan = $facts['plan'];
            if ($receipt === null || ($facts['proofs'][$receipt->id]['kind'] ?? null) !== 'OFFICE_DIRECT'
                || $receipt->received_by !== $actor->id || $plan->created_by !== $actor->id
                || $plan->status !== 'RECEIVED' || $plan->version !== 1 || $receipt->version !== 1 || $receipt->plan_version_before !== 1 || $receipt->has_discrepancy
                || $facts['lines']->count() !== $receipt->lines->count()) {
                return null;
            }
            $byLine = $facts['lines']->keyBy('id');
            foreach ($receipt->lines as $line) {
                $planned = $byLine->get($line->purchase_plan_line_id);
                if ($planned === null || $planned->planned_qty !== $line->accepted_qty || $planned->received_qty !== $line->accepted_qty
                    || $line->remaining_before_qty !== $line->accepted_qty || $line->over_received_qty !== '0.000' || $line->discrepancy_note !== null) {
                    return null;
                }
            }
            $event = $db->table('stock_events')->where('source_document_type', 'GOODS_RECEIPT')->where('type', 'SUPPLIER_RECEIPT')
                ->where('source_document_id', $receipt->id)->first(['id', 'idempotency_key']);
            if ($event === null || $event->idempotency_key !== hash('sha256', 'SUPPLIER_RECEIPT|'.$values['request_key'])) {
                return null;
            }
            $expected = ['document_id' => $receipt->id, 'code' => $receipt->code, 'status' => 'POSTED', 'receipt_channel' => 'OFFICE',
                'delivery_ref' => $receipt->delivery_ref, 'version' => 1, 'total_qty' => $receipt->total_qty,
                'plan_id' => $plan->id, 'plan_status' => 'RECEIVED', 'plan_version' => 1,
                'lot_ids' => $receipt->lines->sortBy('line_no')->values()->map(static fn (GoodsReceiptLine $line): string => $line->lot->id)->all(),
                'stock_event_id' => $event->id, 'shift_id' => null, 'business_period_id' => null,
                'posted_at' => $receipt->posted_at->utc()->format('Y-m-d\TH:i:s.u\Z')];
            if (! $this->matches($safe, $expected)) {
                return null;
            }

            return ['pending' => false, 'result' => $safe];
        });
        // Historical recovery needs native receipt-read only. Losing write,
        // supplier/cost visibility, or Admin classification does not remove it.
        $this->authorize($actor, $values['site_id']);
        if ($captured === null) {
            throw $this->missing();
        }
        if ($captured['pending']) {
            throw new RequestInProgress(self::OPERATION, $values['request_key']);
        }

        return [...$captured['result'], 'operation' => self::OPERATION, 'request_key' => $values['request_key'], 'site_id' => $values['site_id']];
    }

    /** @return array<string,mixed>|null */
    private function typedResult(RequestResult $claim): ?array
    {
        $value = $claim->getAttribute('result_payload');
        if (! is_array($value) || count($value) !== count(self::RESULT_KEYS) || array_diff(self::RESULT_KEYS, array_keys($value)) !== []) {
            return null;
        }
        foreach (['document_id', 'plan_id', 'stock_event_id'] as $field) {
            if (! is_string($value[$field]) || ! Str::isUuid($value[$field])) {
                return null;
            }
        }
        if ($claim->result_reference !== $value['document_id'] || $value['status'] !== 'POSTED' || $value['receipt_channel'] !== 'OFFICE'
            || $value['version'] !== 1 || $value['plan_status'] !== 'RECEIVED' || $value['plan_version'] !== 1
            || $value['shift_id'] !== null || $value['business_period_id'] !== null
            || ! is_string($value['code']) || ! preg_match('/\A[A-Z0-9][A-Z0-9_-]{0,59}\z/D', $value['code'])
            || ($value['delivery_ref'] !== null && (! is_string($value['delivery_ref']) || ! preg_match('/\A[\x21-\x7e]{1,120}\z/D', $value['delivery_ref'])))
            || ! is_string($value['total_qty']) || ! is_string($value['posted_at']) || ! $this->instant($value['posted_at'])
            || ! is_array($value['lot_ids']) || ! array_is_list($value['lot_ids']) || count($value['lot_ids']) < 1 || count($value['lot_ids']) > 200) {
            return null;
        }
        $seen = [];
        foreach ($value['lot_ids'] as $lot) {
            if (! is_string($lot) || ! Str::isUuid($lot) || isset($seen[$lot])) {
                return null;
            }
            $seen[$lot] = true;
        }
        try {
            $qty = Quantity::of($value['total_qty']);
            if (! $qty->isPositive() || $qty->toString() !== $value['total_qty']) {
                return null;
            }
        } catch (InvalidArgumentException|OverflowException) {
            return null;
        }

        return $value;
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

    /** @param array<string,mixed> $expected */
    private function matches(mixed $value, array $expected): bool
    {
        try {
            return is_array($value) && $this->canonical->hash($value) === $this->canonical->hash($expected);
        } catch (InvalidArgumentException|JsonException) {
            return false;
        }
    }

    private function authorize(User $actor, string $siteId): void
    {
        if (! User::query()->whereKey($actor->id)->where('is_active', true)->exists()) {
            throw new AuthorizationException('Tài khoản không hoạt động.');
        }
        $this->access->authorize($actor, 'goods-receipts.view', $siteId);
    }

    private function missing(): DomainError
    {
        return new DomainError('REQUEST_RESULT_NOT_FOUND', 'Chưa có kết quả xác định. Giữ nguyên mã yêu cầu để tra lại hoặc gửi lại cùng lệnh.', 404);
    }
}
