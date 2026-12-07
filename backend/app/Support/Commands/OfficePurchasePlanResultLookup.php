<?php

declare(strict_types=1);

namespace App\Support\Commands;

use App\Models\AuditLog;
use App\Models\PurchasePlan;
use App\Models\RequestResult;
use App\Models\User;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Purchasing\PurchasingAccess;
use App\Support\Errors\DomainError;
use App\Support\Errors\RequestInProgress;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Office-only historical save/send/close-short results; never executes or continues a command. */
final readonly class OfficePurchasePlanResultLookup
{
    public const array OPERATIONS = ['purchasing.purchase-plan.save', 'purchasing.purchase-plan.send', 'purchasing.purchase-plan.close-short'];

    public function __construct(private PurchasingAccess $reads, private ReadSnapshot $snapshot, private CanonicalPayload $canonical) {}

    /** @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    public function read(User $actor, array $filters): array
    {
        foreach (array_keys($filters) as $field) {
            if (! in_array($field, ['operation', 'request_key', 'site_id'], true)) {
                throw ValidationException::withMessages([$field => 'Trường tra cứu kết quả kế hoạch không được hỗ trợ.']);
            }
        }
        $values = Validator::make($filters, ['operation' => ['required', 'string', Rule::in(self::OPERATIONS)],
            'request_key' => ['required', 'string', 'regex:/\A[\x21-\x7e]{1,128}\z/D'], 'site_id' => ['required', 'uuid']])->validate();
        $values['site_id'] = strtolower($values['site_id']);
        $this->authorize($actor, $values['site_id']);
        $captured = $this->snapshot->run(function (Connection $db) use ($actor, $values): ?array {
            $claim = RequestResult::on($db->getName())->where('actor_user_id', $actor->id)->where('operation', $values['operation'])
                ->where('request_key', $values['request_key'])->where('site_id', $values['site_id'])->first();
            if ($claim === null) {
                return null;
            }
            if ($claim->posted_at === null || $claim->result_payload === null) {
                return ['pending' => true];
            }
            $safe = $this->typedResult($claim, $values['operation']);
            if ($safe === null || ! preg_match('/\A[0-9a-f]{64}\z/D', $claim->payload_hash)) {
                return null;
            }
            $plan = PurchasePlan::on($db->getName())->whereKey($safe['document_id'])->where('site_id', $values['site_id'])->first();
            if ($plan === null || $plan->version < $safe['version']) {
                return null;
            }
            $audits = AuditLog::on($db->getName())->where('actor_user_id', $actor->id)->where('site_id', $values['site_id'])
                ->where('operation', $values['operation'])->where('request_key', $values['request_key'])->limit(3)->get();
            $action = $values['operation'] === self::OPERATIONS[0] ? 'purchasing.purchase-plan.saved' : $values['operation'];
            $business = $audits->where('action', $action);
            $completed = $audits->where('action', 'command.completed');
            if ($audits->count() !== 2 || $business->count() !== 1 || $completed->count() !== 1) {
                return null;
            }
            $saved = $business->first();
            $done = $completed->first();
            if ($saved->document_id !== $plan->id || $done->document_id !== $plan->id
                || ! $this->matches($saved->getAttribute('after_data'), $safe)
                || ! $this->matches($done->getAttribute('after_data'), ['document_id' => $plan->id])
                || $done->getAttribute('before_data') !== []) {
                return null;
            }
            if ($values['operation'] === self::OPERATIONS[0] && $safe['version'] === 1) {
                if ($saved->getAttribute('before_data') !== [] || $plan->created_by !== $actor->id) {
                    return null;
                }
            } else {
                $before = $saved->getAttribute('before_data');
                $allowedBefore = $values['operation'] === self::OPERATIONS[2] ? ['SENT', 'PARTIAL'] : ['DRAFT'];
                if (! is_array($before) || ! in_array($before['status'] ?? null, $allowedBefore, true)
                    || ! $this->matches($before, ['document_id' => $plan->id, 'status' => $before['status'], 'version' => $safe['version'] - 1])) {
                    return null;
                }
            }

            return ['pending' => false, 'result' => $safe];
        });
        // Recheck the native current read alternatives on primary after every
        // snapshot outcome, including pending and malformed historical proof.
        $this->authorize($actor, $values['site_id']);
        if ($captured === null) {
            throw $this->missing();
        }
        if ($captured['pending']) {
            throw new RequestInProgress($values['operation'], $values['request_key']);
        }
        $safe = $captured['result'];
        $current = PurchasePlan::query()->whereKey($safe['document_id'])->where('site_id', $values['site_id'])->first();
        if ($current === null) {
            throw $this->missing();
        }
        $this->reads->plan($actor, $current);
        $this->authorize($actor, $values['site_id']);

        return [...$safe, 'operation' => $values['operation'], 'request_key' => $values['request_key'], 'site_id' => $values['site_id']];
    }

    /** @return array{document_id:string,status:string,version:int}|null */
    private function typedResult(RequestResult $claim, string $operation): ?array
    {
        $value = $claim->getAttribute('result_payload');
        $reference = $claim->result_reference;
        if (! is_array($value) || count($value) !== 3 || ! is_string($reference) || ! Str::isUuid($reference)
            || ($value['document_id'] ?? null) !== $reference || ! is_int($value['version'] ?? null)
            || $value['version'] < 1 || $value['version'] > 4294967295
            || ($value['status'] ?? null) !== match ($operation) {
                self::OPERATIONS[0] => 'DRAFT', self::OPERATIONS[1] => 'SENT', default => 'CLOSED_SHORT'
            }
            || ($operation !== self::OPERATIONS[0] && $value['version'] < 2)) {
            return null;
        }

        return ['document_id' => $reference, 'status' => $value['status'], 'version' => $value['version']];
    }

    /** @param array<string,string|int> $expected */
    private function matches(mixed $value, array $expected): bool
    {
        if (! is_array($value) || count($value) !== count($expected)) {
            return false;
        }
        foreach ($expected as $key => $scalar) {
            if (! array_key_exists($key, $value) || $value[$key] !== $scalar) {
                return false;
            }
        }

        return $this->canonical->hash($value) === $this->canonical->hash($expected);
    }

    private function authorize(User $actor, string $siteId): void
    {
        if (! User::query()->whereKey($actor->id)->where('is_active', true)->exists()) {
            throw new AuthorizationException('Tài khoản không hoạt động.');
        }
        $this->reads->planSite($actor, $siteId);
    }

    private function missing(): DomainError
    {
        return new DomainError('REQUEST_RESULT_NOT_FOUND', 'Chưa có kết quả xác định. Giữ nguyên mã yêu cầu để tra lại hoặc gửi lại cùng lệnh.', 404);
    }
}
