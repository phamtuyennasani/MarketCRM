<?php

declare(strict_types=1);

namespace App\Support\Commands;

use App\Models\AuditLog;
use App\Models\BusinessPeriod;
use App\Models\RequestResult;
use App\Models\User;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Shifts\PeriodPolicy;
use App\Support\Errors\DomainError;
use App\Support\Errors\RequestInProgress;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Recovery for the global Office draft writer. It never executes a command. */
final readonly class OfficePeriodCreateResultLookup
{
    public const string OPERATION = 'shifts.period.create';

    public function __construct(private PeriodPolicy $policy, private ReadSnapshot $snapshot) {}

    /** @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    public function read(User $actor, array $filters): array
    {
        foreach (array_keys($filters) as $field) {
            if (! in_array($field, ['operation', 'request_key'], true)) {
                throw ValidationException::withMessages([$field => 'Tra cứu tạo kỳ dùng phạm vi toàn hệ thống, không nhận sạp hoặc trường khác.']);
            }
        }
        $values = Validator::make($filters, [
            'operation' => ['required', 'string', Rule::in([self::OPERATION])],
            'request_key' => ['required', 'string', 'regex:/\A[\x21-\x7e]{1,128}\z/D'],
        ])->validate();
        $this->active($actor);
        $this->policy->authorizeList($actor);

        $result = $this->snapshot->run(function (Connection $db) use ($actor, $values): array {
            $claim = RequestResult::on($db->getName())->where('operation', self::OPERATION)
                ->where('request_key', $values['request_key'])->where('actor_user_id', $actor->id)->whereNull('site_id')->first();
            if ($claim === null) {
                throw $this->missing();
            }
            if ($claim->posted_at === null || $claim->result_payload === null) {
                // A pending global claim has no document with which to establish a scoped read.
                $this->policy->authorizeManage($actor);
                throw new RequestInProgress(self::OPERATION, $values['request_key']);
            }
            $reference = $claim->result_reference;
            if (! is_string($reference) || ! Str::isUuid($reference)) {
                throw $this->missing();
            }
            $period = BusinessPeriod::on($db->getName())->whereKey($reference)->where('created_by', $actor->id)->first();
            if ($period === null) {
                throw $this->missing();
            }
            $this->policy->authorizeView($actor, $period);

            // Creation is always DRAFT v1. Later activation/cancellation must not
            // turn recovery into a new command result or disclose additional fields.
            $safe = ['document_id' => $period->id, 'status' => 'DRAFT', 'version' => 1];
            if (! $this->matches($claim->getAttribute('result_payload'), $safe)) {
                throw $this->missing();
            }
            $audits = AuditLog::on($db->getName())->where('actor_user_id', $actor->id)->whereNull('site_id')
                ->where('operation', self::OPERATION)->where('request_key', $values['request_key'])
                ->where('document_id', $period->id)->whereIn('action', ['shifts.period.created', 'command.completed'])->get();
            $created = $audits->where('action', 'shifts.period.created');
            $completed = $audits->where('action', 'command.completed');
            if ($created->count() !== 1 || $completed->count() !== 1) {
                throw $this->missing();
            }
            $creation = ['code' => $period->code, 'label' => $period->label,
                'start_date' => '[REDACTED]', 'end_date' => '[REDACTED]',
                'timezone' => $period->timezone, 'status' => 'DRAFT', 'version' => 1];
            // Native AuditWriter redacts Carbon objects; do not broaden that audit contract.
            $after = $created->first()->getAttribute('after_data');
            if (! is_array($after)) {
                throw $this->missing();
            }
            if (! $this->matches($after, $creation)
                || $completed->first()->getAttribute('after_data') !== ['document_id' => $period->id]) {
                throw $this->missing();
            }

            return $safe;
        });

        // Permission reads on the primary connection must happen after the report snapshot.
        $this->active($actor);
        $period = BusinessPeriod::query()->whereKey($result['document_id'])->where('created_by', $actor->id)->first();
        if ($period === null) {
            throw $this->missing();
        }
        $this->policy->authorizeView($actor, $period);

        return [...$result, 'operation' => self::OPERATION, 'request_key' => $values['request_key'], 'site_id' => null];
    }

    private function active(User $actor): void
    {
        if (! User::query()->whereKey($actor->id)->where('is_active', true)->exists()) {
            throw new AuthorizationException('Tài khoản không hoạt động.');
        }
    }

    /** Stored JSON is untrusted proof: compare exact keys and scalar types, independent of key order.
     * @param  array<string,int|string>  $expected
     */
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

        return true;
    }

    private function missing(): DomainError
    {
        return new DomainError('REQUEST_RESULT_NOT_FOUND', 'Chưa có kết quả xác định. Giữ nguyên mã yêu cầu để tra lại hoặc gửi lại cùng lệnh.', 404);
    }
}
