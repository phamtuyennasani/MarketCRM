<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\User;
use App\Support\Commands\CanonicalPayload;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Read-only preparation gives the browser the exact middleware-normalized native command input. */
final readonly class SiteSaveIntent
{
    public function __construct(private SiteManagementAccess $access, private CanonicalPayload $canonical) {}

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function prepare(User $actor, array $input): array
    {
        $this->access->authorize($actor);
        try {
            $this->keys($input, ['schema', 'mode', 'target_id', 'body']);
            if (($input['schema'] ?? null) !== 1 || ! array_key_exists('target_id', $input)) {
                throw ValidationException::withMessages(['schema' => 'Ý định lưu sạp không đúng định dạng.']);
            }
            $values = Validator::make($input, ['mode' => ['required', 'in:create,update'],
                'target_id' => ['nullable', 'uuid'], 'body' => ['required', 'array']])->validate();
            $mode = (string) $values['mode'];
            $target = isset($values['target_id']) ? strtolower($values['target_id']) : null;
            if (($mode === 'create') !== ($target === null)) {
                throw ValidationException::withMessages(['target_id' => 'Sạp đích không khớp thao tác tạo hoặc sửa.']);
            }
            /** @var array<string,mixed> $body */
            $body = $values['body'];
            $this->keys($body, $mode === 'create' ? ['code', 'name', 'location_note', 'is_active']
                : ['code', 'name', 'location_note', 'is_active', 'version']);
            foreach (['code', 'name', 'location_note'] as $field) {
                if (isset($body[$field]) && is_string($body[$field])) {
                    $text = Str::trim($body[$field]);
                    $body[$field] = $text === '' ? null : $text;
                }
            }
            if (! is_bool($body['is_active'] ?? null)) {
                throw ValidationException::withMessages(['body.is_active' => 'Chọn trạng thái vận hành hợp lệ.']);
            }
            if ($mode === 'update' && ! is_int($body['version'] ?? null)) {
                throw ValidationException::withMessages(['body.version' => 'Thiếu phiên bản nguyên của sạp đang sửa.']);
            }
            $rules = ['code' => ['required', 'string', 'max:40', 'regex:/^[A-Z0-9_-]+$/D'],
                'name' => ['required', 'string', 'max:160'], 'location_note' => ['present', 'nullable', 'string', 'max:500'],
                'is_active' => ['required', 'boolean']];
            if ($mode === 'update') {
                $rules['version'] = ['required', 'integer', 'min:1', 'max:4294967295'];
            }
            $valid = Validator::make($body, $rules)->validate();
            $frozen = ['code' => $valid['code'], 'name' => $valid['name'],
                'location_note' => $valid['location_note'], 'is_active' => $valid['is_active']];
            if ($mode === 'update') {
                $frozen['version'] = $valid['version'];
            }

            return ['schema' => 1, 'actor_id' => $actor->id, 'operation' => 'identity.site.save', 'mode' => $mode,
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
                throw ValidationException::withMessages([(string) $field => 'Trường lưu sạp không được hỗ trợ.']);
            }
        }
    }
}
