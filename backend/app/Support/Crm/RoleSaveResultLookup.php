<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\AuditLog;
use App\Models\RequestResult;
use App\Models\Role;
use App\Models\User;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Support\Commands\CanonicalPayload;
use App\Support\Errors\DomainError;
use App\Support\Errors\RequestKeyConflict;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use JsonException;

/** Original safe role ACK bound to its native input hash and immutable audits; never replays a write. */
final readonly class RoleSaveResultLookup
{
    public const string OPERATION = 'identity.role.save';

    private const array ROLE_KEYS = ['code', 'name', 'version', 'permission_ids'];

    public function __construct(private RoleManagementAccess $access, private ReadSnapshot $snapshot, private CanonicalPayload $canonical) {}

    /**
     * @param  array<string,mixed>  $input
     * @return array{status:int,body:array<string,mixed>}
     */
    public function read(User $actor, array $input): array
    {
        $this->access->authorize($actor);
        try {
            foreach (array_keys($input) as $field) {
                if (! in_array($field, ['request_key', 'mode', 'target_id', 'expected_version', 'expected_input_hash'], true)) {
                    throw ValidationException::withMessages([(string) $field => 'Tra cứu lưu vai trò không nhận trường này hoặc phạm vi sạp.']);
                }
            }
            if (isset($input['expected_version']) && ((! is_int($input['expected_version']) && ! is_string($input['expected_version']))
                || preg_match('/\A[1-9][0-9]{0,9}\z/D', (string) $input['expected_version']) !== 1)) {
                throw ValidationException::withMessages(['expected_version' => 'Phiên bản cũ phải là số nguyên hợp lệ.']);
            }
            $values = Validator::make($input, [
                'request_key' => ['required', 'string', 'regex:/\A[\x21-\x7e]{1,128}\z/D'],
                'mode' => ['required', 'string', Rule::in(['create', 'update'])],
                'target_id' => [Rule::requiredIf(($input['mode'] ?? null) === 'update'), 'nullable', 'uuid'],
                'expected_version' => [Rule::requiredIf(($input['mode'] ?? null) === 'update'), 'nullable', 'integer', 'min:1', 'max:4294967295'],
                'expected_input_hash' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/D'],
            ])->validate();
            if ($values['mode'] === 'create' && (array_key_exists('target_id', $input) || array_key_exists('expected_version', $input))) {
                throw ValidationException::withMessages(['mode' => 'Tạo vai trò không có mã vai trò đích hoặc phiên bản cũ.']);
            }
            $target = isset($values['target_id']) ? strtolower($values['target_id']) : null;
            $expectedVersion = isset($values['expected_version']) ? (int) $values['expected_version'] : null;
            $captured = $this->snapshot->run(function (Connection $db) use ($actor, $values, $target, $expectedVersion): array {
                $claim = RequestResult::on($db->getName())->where('operation', self::OPERATION)->where('request_key', $values['request_key'])
                    ->where('actor_user_id', $actor->id)->whereNull('site_id')->first();
                if ($claim === null || preg_match('/\A[0-9a-f]{64}\z/D', $claim->payload_hash) !== 1) {
                    return ['state' => 'missing'];
                }
                if (! hash_equals($claim->payload_hash, $values['expected_input_hash'])) {
                    return ['state' => 'conflict'];
                }
                if ($claim->posted_at === null) {
                    return ['state' => $claim->result_payload === null && $claim->result_reference === null ? 'pending' : 'missing'];
                }
                $safe = $this->typedResult($claim, $values['mode'], $target, $expectedVersion);
                if ($safe === null) {
                    return ['state' => 'missing'];
                }
                $audits = AuditLog::on($db->getName())->where('operation', self::OPERATION)->where('request_key', $values['request_key'])
                    ->where('actor_user_id', $actor->id)->whereNull('site_id')->limit(3)->get();
                $saved = $audits->where('action', 'identity.role.saved');
                $completed = $audits->where('action', 'command.completed');
                if ($audits->count() !== 2 || $saved->count() !== 1 || $completed->count() !== 1) {
                    return ['state' => 'missing'];
                }
                $business = $saved->first();
                $done = $completed->first();
                $before = $business->getAttribute('before_data');
                $after = $business->getAttribute('after_data');
                if ($business->document_id !== $safe['document_id'] || $done->document_id !== $safe['document_id']
                    || $done->getAttribute('before_data') !== [] || ! $this->same($done->getAttribute('after_data'), ['document_id' => $safe['document_id']])
                    || ! $this->roleSnapshot($after, true) || $after['version'] !== $safe['version']) {
                    return ['state' => 'missing'];
                }
                if ($values['mode'] === 'create') {
                    if (! $this->same($before, ['code' => null, 'name' => null, 'version' => null, 'permission_ids' => []])) {
                        return ['state' => 'missing'];
                    }
                } elseif (! $this->roleSnapshot($before, false) || $before['version'] !== $expectedVersion) {
                    return ['state' => 'missing'];
                }
                // These three fields are always present in the form's fixed
                // native body. Unlike a credential audit, this projection is full.
                // Preserve the original permission list order: canonical hashing
                // sorts object keys, never list elements.
                $body = ['code' => $after['code'], 'name' => $after['name'], 'permission_ids' => $after['permission_ids']];
                if ($values['mode'] === 'update') {
                    $body['version'] = $expectedVersion;
                }
                $inputHash = $this->canonical->hash(['site_id' => null, 'payload' => ['id' => $target, 'data' => $body]]);
                if (! hash_equals($claim->payload_hash, $inputHash)
                    || ! Role::on($db->getName())->whereKey($safe['document_id'])->where('version', '>=', $safe['version'])->exists()) {
                    return ['state' => 'missing'];
                }

                return ['state' => 'complete', 'result' => $safe];
            });
            if ($captured['state'] === 'conflict') {
                throw new RequestKeyConflict;
            }
            if ($captured['state'] === 'pending') {
                return ['status' => 202, 'body' => ['operation' => self::OPERATION, 'request_key' => $values['request_key'], 'site_id' => null, 'status' => 'PROCESSING']];
            }
            if ($captured['state'] !== 'complete') {
                throw new DomainError('REQUEST_RESULT_NOT_FOUND', 'Chưa có kết quả lưu vai trò xác định. Giữ nguyên mã yêu cầu và nội dung để tra lại.', 404);
            }

            return ['status' => 200, 'body' => [...$captured['result'], 'operation' => self::OPERATION, 'request_key' => $values['request_key'], 'site_id' => null]];
        } finally {
            $this->access->authorize($actor);
        }
    }

    /** @return array{document_id:string,version:int}|null */
    private function typedResult(RequestResult $claim, string $mode, ?string $target, ?int $expectedVersion): ?array
    {
        $value = $claim->getAttribute('result_payload');
        if (! is_array($value) || count($value) !== 2 || array_diff(['document_id', 'version'], array_keys($value)) !== []
            || ! is_string($value['document_id']) || ! Str::isUuid($value['document_id']) || $claim->result_reference !== $value['document_id']
            || ! is_int($value['version']) || $value['version'] < 1 || $value['version'] > 4294967295
            || ($mode === 'create' && $value['version'] !== 1)
            || ($mode === 'update' && ($expectedVersion === null || $value['document_id'] !== $target || $value['version'] !== $expectedVersion + 1))) {
            return null;
        }

        return ['document_id' => $value['document_id'], 'version' => $value['version']];
    }

    private function roleSnapshot(mixed $value, bool $after): bool
    {
        if (! is_array($value) || count($value) !== count(self::ROLE_KEYS) || array_diff(self::ROLE_KEYS, array_keys($value)) !== []
            || ! is_string($value['code']) || mb_strlen($value['code']) > 100 || ! is_string($value['name']) || mb_strlen($value['name']) > 160
            || ! is_int($value['version']) || $value['version'] < 1 || $value['version'] > 4294967295 || ! $this->ids($value['permission_ids'])) {
            return false;
        }

        return ! $after || (preg_match('/\A[a-z][a-z0-9_.-]*\z/D', $value['code']) === 1 && $value['name'] !== '');
    }

    private function ids(mixed $ids): bool
    {
        if (! is_array($ids) || ! array_is_list($ids)) {
            return false;
        }
        foreach ($ids as $id) {
            if (! is_string($id) || ! Str::isUuid($id) || strtolower($id) !== $id) {
                return false;
            }
        }

        return count(array_unique($ids)) === count($ids);
    }

    /** @param array<array-key,mixed> $expected */
    private function same(mixed $value, array $expected): bool
    {
        try {
            return is_array($value) && $this->canonical->hash($value) === $this->canonical->hash($expected);
        } catch (InvalidArgumentException|JsonException) {
            return false;
        }
    }
}
