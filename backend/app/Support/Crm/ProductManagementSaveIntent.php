<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\User;
use App\Modules\Catalog\CatalogData;
use App\Modules\Catalog\CatalogKind;
use App\Support\Commands\CanonicalPayload;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Read-only preparation of the complete global product metadata command. */
final readonly class ProductManagementSaveIntent
{
    private const array FIELDS = ['code', 'name', 'category', 'image_attachment_id', 'unit', 'is_active'];

    public function __construct(private ProductManagementAccess $access, private CanonicalPayload $canonical) {}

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
                throw ValidationException::withMessages(['schema' => 'Ý định lưu sản phẩm không đúng định dạng.']);
            }
            $mode = $input['mode'];
            $target = $input['target_id'];
            if (($mode === 'create' && $target !== null)
                || ($mode === 'update' && (! is_string($target) || ! Str::isUuid($target)))) {
                throw ValidationException::withMessages(['target_id' => 'Sản phẩm đích không khớp thao tác tạo hoặc sửa.']);
            }
            $target = is_string($target) ? strtolower($target) : null;
            if (! is_array($input['body'])) {
                throw ValidationException::withMessages(['body' => 'Gửi đầy đủ thông tin sản phẩm.']);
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
            if ($body['category'] !== null && ! is_string($body['category'])) {
                throw ValidationException::withMessages(['body.category' => 'Nhóm hàng phải là chuỗi ký tự hoặc để trống.']);
            }
            if (is_string($body['category'])) {
                $category = Str::trim($body['category']);
                $body['category'] = $category === '' ? null : $category;
            }
            if ($body['image_attachment_id'] !== null
                && (! is_string($body['image_attachment_id']) || ! Str::isUuid($body['image_attachment_id']))) {
                throw ValidationException::withMessages(['body.image_attachment_id' => 'Ảnh sản phẩm phải có mã hợp lệ hoặc để trống.']);
            }
            if (is_string($body['image_attachment_id'])) {
                $body['image_attachment_id'] = strtolower($body['image_attachment_id']);
            }
            if ($body['unit'] !== 'kg') {
                throw ValidationException::withMessages(['body.unit' => 'Đơn vị sản phẩm là kg.']);
            }
            if (! is_bool($body['is_active'])) {
                throw ValidationException::withMessages(['body.is_active' => 'Chọn trạng thái sản phẩm hợp lệ.']);
            }
            if ($mode === 'update' && (! is_int($body['version']) || $body['version'] < 1 || $body['version'] > 4294967295)) {
                throw ValidationException::withMessages(['body.version' => 'Phiên bản cũ phải là số nguyên hợp lệ.']);
            }

            // The unchanged native validator owns product normalization. This
            // purpose form never accepts the unused Customer confirmation flag.
            $data = CatalogData::from(CatalogKind::Products, $body, $mode === 'create');
            $canonicalBody = $data->fields;
            if ($mode === 'update') {
                $canonicalBody['version'] = $data->version;
            }

            return ['schema' => 1, 'actor_id' => $actor->id, 'operation' => ProductManagementSaveResultLookup::OPERATION,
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
                throw ValidationException::withMessages([$prefix.(string) $field => 'Trường lưu sản phẩm không được hỗ trợ.']);
            }
        }
        foreach ($expected as $field) {
            if (! array_key_exists($field, $input)) {
                throw ValidationException::withMessages([$prefix.$field => 'Gửi đầy đủ thông tin sản phẩm.']);
            }
        }
    }
}
