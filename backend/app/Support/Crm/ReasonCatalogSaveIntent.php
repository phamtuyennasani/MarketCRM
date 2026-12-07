<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\User;
use App\Modules\Catalog\CatalogData;
use App\Modules\Catalog\CatalogKind;
use App\Support\Commands\CanonicalPayload;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Read-only preparation of the complete native global Reason command. */
final readonly class ReasonCatalogSaveIntent
{
    private const array FIELDS = ['code', 'name', 'type', 'is_active'];

    public function __construct(private ReasonCatalogAccess $access, private CanonicalPayload $canonical) {}

    /**
     * @param  array<string,mixed>  $input
     * @return array<string,mixed>
     */
    public function prepare(User $actor, array $input): array
    {
        $this->access->authorizeWrite($actor);
        try {
            $this->keys($input, ['schema', 'mode', 'target_id', 'body']);
            if ($input['schema'] !== 1 || ! is_string($input['mode']) || ! in_array($input['mode'], ['create', 'update'], true)) {
                throw ValidationException::withMessages(['schema' => 'Ý định lưu lý do không đúng định dạng.']);
            }
            $mode = $input['mode'];
            $target = $input['target_id'];
            if (($mode === 'create' && $target !== null)
                || ($mode === 'update' && (! is_string($target) || ! Str::isUuid($target)))) {
                throw ValidationException::withMessages(['target_id' => 'Lý do đích không khớp thao tác tạo hoặc sửa.']);
            }
            $target = is_string($target) ? strtolower($target) : null;
            if (! is_array($input['body'])) {
                throw ValidationException::withMessages(['body' => 'Gửi đầy đủ thông tin lý do.']);
            }
            $body = $input['body'];
            $this->keys($body, [...self::FIELDS, ...($mode === 'update' ? ['version'] : [])], 'body.');
            foreach (['code', 'name'] as $field) {
                if (! is_string($body[$field])) {
                    throw ValidationException::withMessages(['body.'.$field => 'Thông tin này phải là chuỗi ký tự.']);
                }
                $body[$field] = Str::trim($body[$field]);
            }
            $body['code'] = strtoupper($body['code']);
            if (! is_string($body['type']) || ! in_array($body['type'], ['WASTE', 'ADJUSTMENT'], true)) {
                throw ValidationException::withMessages(['body.type' => 'Chọn loại lý do hao hụt hoặc điều chỉnh.']);
            }
            if (! is_bool($body['is_active'])) {
                throw ValidationException::withMessages(['body.is_active' => 'Chọn trạng thái lý do hợp lệ.']);
            }
            if ($mode === 'update' && (! is_int($body['version']) || $body['version'] < 1 || $body['version'] > 4294967295)) {
                throw ValidationException::withMessages(['body.version' => 'Phiên bản cũ phải là số nguyên hợp lệ.']);
            }

            $data = CatalogData::from(CatalogKind::Reasons, $body, $mode === 'create');
            $canonicalBody = $data->fields;
            if ($mode === 'update') {
                $canonicalBody['version'] = $data->version;
            }

            return ['schema' => 1, 'actor_id' => $actor->id, 'operation' => ReasonCatalogSaveResultLookup::OPERATION,
                'mode' => $mode, 'target_id' => $target, 'body' => $canonicalBody,
                'input_hash' => $this->canonical->hash(['site_id' => null, 'payload' => [
                    'id' => $target, 'fields' => $data->fields, 'version' => $data->version, 'confirm_duplicate_phone' => false,
                ]])];
        } finally {
            $this->access->authorizeWrite($actor);
        }
    }

    /**
     * @param  array<array-key,mixed>  $input
     * @param  list<string>  $expected
     */
    private function keys(array $input, array $expected, string $prefix = ''): void
    {
        foreach (array_keys($input) as $field) {
            if (! in_array($field, $expected, true)) {
                throw ValidationException::withMessages([$prefix.(string) $field => 'Trường lưu lý do không được hỗ trợ.']);
            }
        }
        foreach ($expected as $field) {
            if (! array_key_exists($field, $input)) {
                throw ValidationException::withMessages([$prefix.$field => 'Gửi đầy đủ thông tin lý do.']);
            }
        }
    }
}
