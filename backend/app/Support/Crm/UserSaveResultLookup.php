<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\AuditLog;
use App\Models\RequestResult;
use App\Models\User;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Support\Commands\CanonicalPayload;
use App\Support\Errors\DomainError;
use App\Support\Errors\RequestKeyConflict;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use JsonException;

/** Read-only recovery bound to an encrypted prepared input, never to current user metadata. */
final readonly class UserSaveResultLookup
{
    public const string OPERATION = 'identity.user.save';

    private const array SNAPSHOT_KEYS = ['name', 'username', 'email', 'is_active', 'version', 'role_ids', 'site_ids'];

    public function __construct(
        private UserManagementAccess $access,
        private ReadSnapshot $snapshot,
        private CanonicalPayload $canonical,
        private UserSaveIntent $intents,
    ) {}

    /**
     * @param  array<string,mixed>  $input
     * @return array{status:int,body:array<string,mixed>}
     */
    public function read(User $actor, array $input): array
    {
        $this->access->authorize($actor);
        try {
            if (array_diff(array_keys($input), ['request_key', 'intent_proof']) !== []) {
                throw ValidationException::withMessages(['request_key' => 'Tra cứu lưu tài khoản chỉ nhận mã yêu cầu và ý định đã mã hóa.']);
            }
            $values = Validator::make($input, [
                'request_key' => ['required', 'string', 'regex:/\A[\x21-\x7e]{1,128}\z/D'],
                'intent_proof' => ['required', 'string'],
            ])->validate();
            $intent = $this->intents->open($actor, $values['intent_proof']);
            // Plaintext credentials exist only in this trusted server-memory
            // envelope. Neither the captured state nor any public result returns it.
            $captured = $this->snapshot->run(function (Connection $db) use ($actor, $values, $intent): array {
                $claim = RequestResult::on($db->getName())->where('actor_user_id', $actor->id)->whereNull('site_id')
                    ->where('operation', self::OPERATION)->where('request_key', $values['request_key'])->first();
                if ($claim === null || preg_match('/\A[0-9a-f]{64}\z/D', $claim->payload_hash) !== 1) {
                    return ['state' => 'missing'];
                }
                if (! hash_equals($claim->payload_hash, $intent['input_hash'])) {
                    return ['state' => 'conflict'];
                }
                if ($claim->posted_at === null) {
                    return ['state' => $claim->result_payload === null && $claim->result_reference === null ? 'pending' : 'missing'];
                }
                $safe = $this->typedResult($claim, $intent['target_id'], $intent['body']);
                if ($safe === null) {
                    return ['state' => 'missing'];
                }
                $audits = AuditLog::on($db->getName())->where('actor_user_id', $actor->id)->whereNull('site_id')
                    ->where('operation', self::OPERATION)->where('request_key', $values['request_key'])->limit(3)->get();
                $saved = $audits->where('action', 'identity.user.saved');
                $completed = $audits->where('action', 'command.completed');
                if ($audits->count() !== 2 || $saved->count() !== 1 || $completed->count() !== 1) {
                    return ['state' => 'missing'];
                }
                $business = $saved->first();
                $done = $completed->first();
                if ($business->document_id !== $safe['document_id'] || $done->document_id !== $safe['document_id']
                    || $done->getAttribute('before_data') !== [] || ! $this->same($done->getAttribute('after_data'), ['document_id' => $safe['document_id']])
                    || ! $this->auditMatches($business->getAttribute('before_data'), $business->getAttribute('after_data'), $intent['body'], $safe['version'])
                    || ! User::on($db->getName())->whereKey($safe['document_id'])->where('version', '>=', $safe['version'])->exists()) {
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
                throw new DomainError('REQUEST_RESULT_NOT_FOUND', 'Chưa có kết quả lưu tài khoản xác định. Giữ nguyên mã yêu cầu và ý định đã mã hóa để tra lại.', 404);
            }

            // ApiResponse::command uses the GLOBAL context, overriding the native
            // result's sole assignment site_id. Preserve its original other fields.
            return ['status' => 200, 'body' => [...$captured['result'], 'operation' => self::OPERATION, 'request_key' => $values['request_key'], 'site_id' => null]];
        } finally {
            // Covers complete, missing, pending, conflict and validation failures.
            $this->access->authorize($actor);
        }
    }

    /**
     * @param  array<string,mixed>  $body
     * @return array{document_id:string,version:int,site_id:?string,site_ids:list<string>,single_site_required:bool}|null
     */
    private function typedResult(RequestResult $claim, string $target, array $body): ?array
    {
        $result = $claim->getAttribute('result_payload');
        $keys = ['document_id', 'version', 'site_id', 'site_ids', 'single_site_required'];
        if (! is_array($result) || count($result) !== 5 || array_diff($keys, array_keys($result)) !== []
            || ! is_string($result['document_id']) || $result['document_id'] !== $target || $claim->result_reference !== $target
            || ! is_int($result['version']) || $result['version'] !== $body['version'] + 1 || $result['version'] > 4294967295
            || ! $this->ids($result['site_ids']) || $result['site_ids'] !== $body['site_ids']
            || $result['site_id'] !== (count($result['site_ids']) === 1 ? $result['site_ids'][0] : null)
            || ! is_bool($result['single_site_required'])) {
            return null;
        }

        // single_site_required is the ORIGINAL typed native claim. Native audits
        // do not store that policy boolean; current roles cannot reconstruct it.
        return ['document_id' => $result['document_id'], 'version' => $result['version'], 'site_id' => $result['site_id'],
            'site_ids' => $result['site_ids'], 'single_site_required' => $result['single_site_required']];
    }

    /** @param array<string,mixed> $body */
    private function auditMatches(mixed $before, mixed $after, array $body, int $version): bool
    {
        if (! $this->userSnapshot($before, false) || ! $this->userSnapshot($after, true)
            || $before['version'] !== $body['version'] || $after['version'] !== $version) {
            return false;
        }
        $expected = ['name' => $body['name'], 'username' => $body['username'] ?? $before['username'],
            'email' => '[REDACTED]', 'is_active' => $body['is_active'], 'version' => $version,
            'role_ids' => $body['role_ids'], 'site_ids' => $body['site_ids'], 'site_change_note' => $body['site_change_note']];

        // Hash equality was established against the encrypted full input. This
        // audit comparison proves only the safe projection, not email/password.
        return $this->same($after, $expected);
    }

    private function userSnapshot(mixed $value, bool $after): bool
    {
        $keys = $after ? [...self::SNAPSHOT_KEYS, 'site_change_note'] : self::SNAPSHOT_KEYS;

        return is_array($value) && count($value) === count($keys) && array_diff($keys, array_keys($value)) === []
            && is_string($value['name']) && mb_strlen($value['name']) <= 255
            && ($value['username'] === null || (is_string($value['username']) && mb_strlen($value['username']) <= 64))
            && $value['email'] === '[REDACTED]' && is_bool($value['is_active'])
            && is_int($value['version']) && $value['version'] >= 1 && $value['version'] <= 4294967295
            && $this->ids($value['role_ids']) && $this->ids($value['site_ids'])
            && (! $after || $value['site_change_note'] === null || (is_string($value['site_change_note']) && mb_strlen($value['site_change_note']) <= 1000));
    }

    /** @phpstan-assert-if-true list<string> $ids */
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
        $sorted = $ids;
        sort($sorted, SORT_STRING);

        return $sorted === $ids && count(array_unique($ids)) === count($ids);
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
