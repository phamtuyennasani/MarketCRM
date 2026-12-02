<?php

namespace App\Support\Commands;

use InvalidArgumentException;

final class CanonicalPayload
{
    /** @param array<array-key, mixed> $payload */
    public function hash(array $payload): string
    {
        return hash('sha256', json_encode($this->normalize($payload), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    public function normalize(mixed $value): mixed
    {
        if (is_array($value)) {
            if (! array_is_list($value)) {
                ksort($value, SORT_STRING);
            }

            return array_map($this->normalize(...), $value);
        }
        if ($value === null || is_string($value) || is_int($value) || is_bool($value)) {
            return $value;
        }

        throw new InvalidArgumentException('Command payloads must use JSON scalar values, arrays and decimal strings; floats and objects are forbidden.');
    }
}
