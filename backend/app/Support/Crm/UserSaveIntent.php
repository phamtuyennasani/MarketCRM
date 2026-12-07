<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\User;
use App\Modules\Identity\Username;
use App\Support\Commands\CanonicalPayload;
use App\Support\Errors\DomainError;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use JsonException;

/** Read-only, encrypted binding for inputs omitted or redacted by native identity audits. */
final readonly class UserSaveIntent
{
    public const string OPERATION = 'identity.user.save';

    private const array REQUIRED = ['name', 'email', 'is_active', 'role_ids', 'site_ids', 'site_change_note', 'version'];

    public function __construct(private UserManagementAccess $access, private CanonicalPayload $canonical) {}

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function prepare(User $actor, string $targetId, array $input, ?string $expectedProof = null): array
    {
        $this->access->authorize($actor);
        try {
            $targetId = strtolower($targetId);
            Validator::make(['target_id' => $targetId], ['target_id' => ['required', 'uuid']])->validate();
            User::on('mysql')->select('id')->findOrFail($targetId);
            $this->keys($input);
            foreach (['name', 'email', 'site_change_note'] as $field) {
                if (isset($input[$field]) && is_string($input[$field])) {
                    $text = Str::trim($input[$field]);
                    $input[$field] = $text === '' ? null : $text;
                }
            }
            if (array_key_exists('username', $input)) {
                if ($input['username'] === null || (is_string($input['username']) && Str::trim($input['username']) === '')) {
                    unset($input['username']);
                } elseif (is_string($input['username'])) {
                    $input['username'] = Username::normalize($input['username']);
                }
            }
            // This endpoint receives top-level native fields, preserving the
            // middleware password exemption. Never trim a credential here.
            if (! isset($input['password']) || $input['password'] === '') {
                unset($input['password']);
            }
            foreach (['role_ids', 'site_ids'] as $field) {
                if (isset($input[$field]) && is_array($input[$field])) {
                    $input[$field] = array_map(static fn (mixed $id): mixed => is_string($id) ? strtolower(Str::trim($id)) : $id, array_values($input[$field]));
                }
            }
            if (! is_bool($input['is_active'] ?? null) || ! is_int($input['version'] ?? null)) {
                throw ValidationException::withMessages([! is_bool($input['is_active'] ?? null) ? 'is_active' : 'version' => 'Trạng thái hoặc phiên bản tài khoản không hợp lệ.']);
            }
            $values = Validator::make($input, [
                'name' => ['required', 'string', 'max:255'], 'email' => ['required', 'string', 'email', 'lowercase', 'max:255'],
                'username' => ['sometimes', 'required', 'string', 'max:64', 'regex:/\A[a-z0-9][a-z0-9._-]*\z/D'],
                'password' => ['sometimes', 'required', 'string', 'min:12', 'max:255'], 'is_active' => ['required', 'boolean'],
                'role_ids' => ['present', 'array'], 'role_ids.*' => ['required', 'uuid', 'distinct', 'exists:roles,id'],
                'site_ids' => ['present', 'array'], 'site_ids.*' => ['required', 'uuid', 'distinct', 'exists:sites,id'],
                'site_change_note' => ['present', 'nullable', 'string', 'max:1000'],
                'version' => ['required', 'integer', 'min:1', 'max:4294967295'],
            ])->validate();
            sort($values['role_ids'], SORT_STRING);
            sort($values['site_ids'], SORT_STRING);
            $body = [];
            foreach ([...self::REQUIRED, 'username', 'password'] as $field) {
                if (array_key_exists($field, $values)) {
                    $body[$field] = $values[$field];
                }
            }
            $envelope = ['schema' => 1, 'actor_id' => $actor->id, 'operation' => self::OPERATION,
                'target_id' => $targetId, 'body' => $body,
                'input_hash' => $this->canonical->hash(['site_id' => null, 'payload' => ['id' => $targetId, 'data' => $body]])];
            if ($expectedProof !== null) {
                $original = $this->open($actor, $expectedProof);
                if ($original['target_id'] !== $targetId || ! hash_equals($original['input_hash'], $envelope['input_hash'])) {
                    throw new DomainError('SAVE_INTENT_MISMATCH', 'Nội dung hoặc mật khẩu chưa khớp lần lưu trước. Giữ nguyên yêu cầu và tra cứu trước khi gửi lại.', 409);
                }
                $proof = $expectedProof;
            } else {
                $proof = Crypt::encryptString(json_encode($envelope, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            }

            return [...$envelope, 'intent_proof' => $proof];
        } finally {
            $this->access->authorize($actor);
        }
    }

    /** Backend-only access to the authenticated envelope; never expose its body from recovery.
     * @return array{schema:int,actor_id:string,operation:string,target_id:string,body:array<string,mixed>,input_hash:string}
     */
    public function open(User $actor, string $proof): array
    {
        $this->access->authorize($actor);
        try {
            try {
                $value = json_decode(Crypt::decryptString($proof), true, 512, JSON_THROW_ON_ERROR);
                if (! is_array($value) || count($value) !== 6 || array_diff(['schema', 'actor_id', 'operation', 'target_id', 'body', 'input_hash'], array_keys($value)) !== []
                    || $value['schema'] !== 1 || $value['actor_id'] !== $actor->id || $value['operation'] !== self::OPERATION
                    || ! is_string($value['target_id']) || ! Str::isUuid($value['target_id']) || strtolower($value['target_id']) !== $value['target_id']
                    || ! is_array($value['body']) || ! $this->frozen($value['body'])
                    || ! is_string($value['input_hash']) || preg_match('/\A[0-9a-f]{64}\z/D', $value['input_hash']) !== 1
                    || ! hash_equals($value['input_hash'], $this->canonical->hash(['site_id' => null, 'payload' => ['id' => $value['target_id'], 'data' => $value['body']]]))) {
                    throw $this->invalid();
                }

                return $value;
            } catch (DecryptException|JsonException|InvalidArgumentException) {
                throw $this->invalid();
            }
        } finally {
            $this->access->authorize($actor);
        }
    }

    /** @param array<array-key,mixed> $body */
    private function frozen(array $body): bool
    {
        if (array_diff(self::REQUIRED, array_keys($body)) !== [] || array_diff(array_keys($body), [...self::REQUIRED, 'username', 'password']) !== []
            || ! is_bool($body['is_active']) || ! is_int($body['version']) || $body['version'] < 1 || $body['version'] > 4294967295) {
            return false;
        }
        foreach (['role_ids', 'site_ids'] as $field) {
            $ids = $body[$field];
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
            if ($sorted !== $ids || count(array_unique($ids)) !== count($ids)) {
                return false;
            }
        }

        return ! Validator::make($body, [
            'name' => ['required', 'string', 'max:255'], 'email' => ['required', 'string', 'email', 'lowercase', 'max:255'],
            'username' => ['sometimes', 'required', 'string', 'max:64', 'regex:/\A[a-z0-9][a-z0-9._-]*\z/D'],
            'password' => ['sometimes', 'required', 'string', 'min:12', 'max:255'],
            'site_change_note' => ['present', 'nullable', 'string', 'max:1000'],
        ])->fails();
    }

    /** @param array<string,mixed> $input */
    private function keys(array $input): void
    {
        foreach (array_keys($input) as $field) {
            if (! in_array($field, [...self::REQUIRED, 'username', 'password'], true)) {
                throw ValidationException::withMessages([(string) $field => 'Trường lưu tài khoản không được hỗ trợ.']);
            }
        }
    }

    private function invalid(): DomainError
    {
        return new DomainError('SAVE_INTENT_INVALID', 'Ý định lưu tài khoản không còn hợp lệ. Giữ mã yêu cầu để đối chiếu; không gửi một yêu cầu mới.', 422);
    }
}
