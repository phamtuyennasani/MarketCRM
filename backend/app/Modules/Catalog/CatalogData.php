<?php

namespace App\Modules\Catalog;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final readonly class CatalogData
{
    /** @param array<string, mixed> $fields */
    private function __construct(public array $fields, public ?int $version, public bool $confirmDuplicatePhone) {}

    /** @param array<string, mixed> $input */
    public static function from(CatalogKind $kind, array $input, bool $creating): self
    {
        $allowed = [...$kind->fields(), 'version', 'confirm_duplicate_phone'];
        foreach (array_keys($input) as $field) {
            if (! in_array($field, $allowed, true)) {
                throw ValidationException::withMessages([$field => 'Trường dữ liệu không được hỗ trợ.']);
            }
        }
        $rules = [
            'code' => ['required', 'string', 'max:40', 'regex:/\A[A-Za-z0-9][A-Za-z0-9_-]*\z/D'],
            'name' => ['required', 'string', 'max:200'],
            'is_active' => ['sometimes', 'boolean'],
            'version' => [$creating ? 'prohibited' : 'required', 'integer', 'min:1'],
            'confirm_duplicate_phone' => ['sometimes', 'boolean'],
        ];
        foreach ($kind->fields() as $field) {
            if (in_array($field, ['phone', 'address', 'contact', 'notes', 'category'], true)) {
                $rules[$field] = ['nullable', 'string', 'max:'.match ($field) {
                    'phone' => 32, 'address' => 500, 'notes' => 5000, 'category' => 100, default => 200,
                }];
            }
        }
        if (in_array($kind, [CatalogKind::Customers, CatalogKind::Suppliers], true)) {
            $rules['phone'][] = 'regex:/\A[0-9+().\s-]+\z/uD';
        }
        if ($kind === CatalogKind::Products) {
            $rules['unit'] = ['sometimes', Rule::in(['kg'])];
            $rules['image_attachment_id'] = ['nullable', 'uuid'];
        }
        if ($kind === CatalogKind::Customers) {
            $rules['type'] = ['sometimes', Rule::in(['WHOLESALE', 'RETAIL'])];
        }
        if ($kind === CatalogKind::Reasons) {
            $rules['type'] = ['required', Rule::in(['WASTE', 'ADJUSTMENT'])];
        }
        $validated = Validator::make($input, $rules)->validate();
        if (isset($input['version']) && ! is_int($input['version']) && (! is_string($input['version']) || ! ctype_digit($input['version']))) {
            throw ValidationException::withMessages(['version' => 'Phiên bản phải là số nguyên.']);
        }
        $fields = [];
        foreach ($kind->fields() as $field) {
            $fields[$field] = $validated[$field] ?? match ($field) {
                'is_active' => true, 'unit' => 'kg', 'type' => 'WHOLESALE', default => null,
            };
        }
        $fields['code'] = strtoupper($fields['code']);
        $fields['name'] = trim($fields['name']);
        $fields['is_active'] = (bool) $fields['is_active'];
        if ($fields['name'] === '') {
            throw ValidationException::withMessages(['name' => 'Vui lòng nhập tên danh mục.']);
        }

        return new self($fields, $creating ? null : (int) $validated['version'], (bool) ($validated['confirm_duplicate_phone'] ?? false));
    }
}
