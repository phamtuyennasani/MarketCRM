<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\User;
use App\Support\Commands\CanonicalPayload;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Canonical read-only preparation of the complete, credential-free native role form. */
final readonly class RoleSaveIntent
{
    public function __construct(private RoleManagementAccess $access, private CanonicalPayload $canonical) {}

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function prepare(User $actor, array $input): array
    {
        $this->access->authorize($actor);
        try {
            $this->keys($input, ['schema', 'mode', 'target_id', 'body']);
            if (($input['schema'] ?? null) !== 1 || ! array_key_exists('target_id', $input)) {
                throw ValidationException::withMessages(['schema' => 'Ý định lưu vai trò không đúng định dạng.']);
            }
            $values = Validator::make($input, ['mode' => ['required', 'in:create,update'],
                'target_id' => ['nullable', 'uuid'], 'body' => ['required', 'array']])->validate();
            $mode = (string) $values['mode'];
            $target = isset($values['target_id']) ? strtolower($values['target_id']) : null;
            if (($mode === 'create') !== ($target === null)) {
                throw ValidationException::withMessages(['target_id' => 'Vai trò đích không khớp thao tác tạo hoặc sửa.']);
            }
            /** @var array<string,mixed> $body */
            $body = $values['body'];
            $this->keys($body, $mode === 'create' ? ['code', 'name', 'permission_ids']
                : ['code', 'name', 'permission_ids', 'version']);
            foreach (['code', 'name'] as $field) {
                if (isset($body[$field]) && is_string($body[$field])) {
                    $text = Str::trim($body[$field]);
                    $body[$field] = $field === 'code' ? strtolower($text) : $text;
                }
            }
            if (! is_array($body['permission_ids'] ?? null) || ! array_is_list($body['permission_ids'])) {
                throw ValidationException::withMessages(['body.permission_ids' => 'Gửi đầy đủ danh sách quyền đã chọn.']);
            }
            foreach ($body['permission_ids'] as &$id) {
                if (is_string($id)) {
                    $id = strtolower($id);
                }
            }
            unset($id);
            if ($mode === 'update' && ! is_int($body['version'] ?? null)) {
                throw ValidationException::withMessages(['body.version' => 'Thiếu phiên bản nguyên của vai trò đang sửa.']);
            }
            $rules = ['code' => ['required', 'string', 'max:100', 'regex:/^[a-z][a-z0-9_.-]*$/D'],
                'name' => ['required', 'string', 'max:160'],
                'permission_ids' => ['present', 'array', 'max:20000'],
                'permission_ids.*' => ['required', 'uuid', 'distinct', 'exists:permissions,id']];
            if ($mode === 'update') {
                $rules['version'] = ['required', 'integer', 'min:1', 'max:4294967295'];
            }
            $valid = Validator::make($body, $rules)->validate();
            $permissions = $valid['permission_ids'];
            sort($permissions, SORT_STRING);
            $frozen = ['code' => $valid['code'], 'name' => $valid['name'], 'permission_ids' => $permissions];
            if ($mode === 'update') {
                $frozen['version'] = $valid['version'];
            }

            return ['schema' => 1, 'actor_id' => $actor->id, 'operation' => 'identity.role.save', 'mode' => $mode,
                'target_id' => $target, 'body' => $frozen,
                'input_hash' => $this->canonical->hash(['site_id' => null, 'payload' => ['id' => $target, 'data' => $frozen]])];
        } finally {
            $this->access->authorize($actor);
        }
    }

    /** @param array<array-key,mixed> $input
     * @param  list<string>  $allowed
     */
    private function keys(array $input, array $allowed): void
    {
        foreach (array_keys($input) as $field) {
            if (! in_array($field, $allowed, true)) {
                throw ValidationException::withMessages([(string) $field => 'Trường lưu vai trò không được hỗ trợ.']);
            }
        }
    }
}
