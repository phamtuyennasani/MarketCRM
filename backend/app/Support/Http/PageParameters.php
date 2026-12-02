<?php

declare(strict_types=1);

namespace App\Support\Http;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

final readonly class PageParameters
{
    private function __construct(
        public int $page,
        public int $perPage,
    ) {}

    public static function fromRequest(Request $request): self
    {
        return self::fromArray($request->query());
    }

    /** @param array<string, mixed> $input */
    public static function fromArray(array $input): self
    {
        $values = array_intersect_key($input, ['page' => true, 'per_page' => true])
            + ['page' => 1, 'per_page' => 25];
        $integerInput = static function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_int($value) && (! is_string($value) || ! ctype_digit($value))) {
                $fail('Trường :attribute phải là số nguyên.');
            }
        };

        $validated = Validator::make($values, [
            'page' => ['bail', 'required', $integerInput, 'integer', 'min:1'],
            'per_page' => ['bail', 'required', $integerInput, 'integer', 'min:1', 'max:100'],
        ], [
            'required' => 'Trường :attribute không được để trống.',
            'integer' => 'Trường :attribute phải là số nguyên.',
            'min' => 'Trường :attribute phải từ :min trở lên.',
            'max' => 'Trường :attribute không được vượt quá :max.',
        ])->validate();

        return new self((int) $validated['page'], (int) $validated['per_page']);
    }
}
