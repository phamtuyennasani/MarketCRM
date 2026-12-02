<?php

declare(strict_types=1);

namespace App\Support\Http;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class IdempotencyKey
{
    public static function fromRequest(Request $request): string
    {
        $body = $request->isJson() ? $request->json()->all() : $request->request->all();
        $hasBody = array_key_exists('request_key', $body);
        $hasHeader = $request->headers->has('Idempotency-Key');
        $headers = $request->headers->all('Idempotency-Key');

        if ((! $hasBody && ! $hasHeader)
            || ($hasBody && ! self::valid($body['request_key']))
            || ($hasHeader && (count($headers) !== 1 || ! self::valid($headers[0])))) {
            throw ValidationException::withMessages(['request_key' => 'Mã yêu cầu phải là chuỗi ASCII từ 1 đến 128 ký tự, không chứa khoảng trắng.']);
        }

        $headerKey = $hasHeader ? $headers[0] : null;
        $bodyKey = $hasBody ? $body['request_key'] : null;
        if ($hasHeader && $hasBody && $headerKey !== $bodyKey) {
            throw ValidationException::withMessages(['request_key' => 'Idempotency-Key và request_key phải giống nhau.']);
        }

        return $hasHeader ? $headerKey : $bodyKey;
    }

    private static function valid(mixed $value): bool
    {
        return is_string($value) && preg_match('/\A[\x21-\x7e]{1,128}\z/D', $value) === 1;
    }
}
