<?php

declare(strict_types=1);

namespace App\Support\Backup;

use DateTimeImmutable;
use stdClass;
use Throwable;

/** Strict local subset used by the versioned backup schemas; unknown assertions fail closed. */
final class BackupJsonSchema
{
    public static function validate(string $json, string $schemaFile, string $checkId = 'BR13', int $exitCode = 5): void
    {
        $schema = json_decode(BackupPaths::read($schemaFile), true, 128, JSON_THROW_ON_ERROR);
        $value = json_decode($json, false, 128, JSON_THROW_ON_ERROR);
        if (! self::matches($value, $schema, $schema, 0)) {
            throw new BackupFailure($checkId, $exitCode, 'JSON does not match its strict versioned backup schema.');
        }
    }

    /**
     * @param array<string,mixed>|bool $schema
     * @param array<string,mixed> $root */
    private static function matches(mixed $value, array|bool $schema, array $root, int $depth): bool
    {
        if (is_bool($schema)) {
            return $schema;
        }
        if ($depth > 64) {
            throw new BackupFailure('BR13', 2, 'Backup schema recursion exceeds its supported depth.');
        }
        $supported = ['$schema', '$id', '$defs', '$ref', 'title', 'description', 'default', 'examples', 'readOnly', 'writeOnly', 'deprecated',
            'type', 'required', 'properties', 'additionalProperties', 'patternProperties', 'propertyNames', 'enum', 'const', 'allOf', 'anyOf', 'oneOf', 'not', 'if', 'then', 'else',
            'items', 'minItems', 'maxItems', 'uniqueItems', 'contains', 'minContains', 'maxContains', 'minLength', 'maxLength', 'pattern', 'format',
            'minimum', 'maximum', 'exclusiveMinimum', 'exclusiveMaximum', 'multipleOf', 'minProperties', 'maxProperties'];
        if (array_diff(array_keys($schema), $supported) !== []) {
            throw new BackupFailure('BR13', 2, 'Backup schema contains an unsupported assertion keyword.');
        }
        $match = static fn ($item, $definition): bool => self::matches($item, $definition, $root, $depth + 1);
        if (isset($schema['$ref'])) {
            if (! str_starts_with($schema['$ref'], '#/')) {
                throw new BackupFailure('BR13', 2, 'Only local backup-schema references are supported.');
            }
            $reference = $root;
            foreach (explode('/', substr($schema['$ref'], 2)) as $key) {
                $key = str_replace(['~1', '~0'], ['/', '~'], $key);
                if (! is_array($reference) || ! array_key_exists($key, $reference)) {
                    throw new BackupFailure('BR13', 2, 'Backup schema has an unresolved local reference.');
                }
                $reference = $reference[$key];
            }
            if (! $match($value, $reference)) {
                return false;
            }
        }
        foreach (['allOf', 'anyOf', 'oneOf'] as $keyword) {
            if (isset($schema[$keyword])) {
                $passed = count(array_filter($schema[$keyword], fn ($definition): bool => $match($value, $definition)));
                if (($keyword === 'allOf' && $passed !== count($schema[$keyword])) || ($keyword === 'anyOf' && $passed === 0) || ($keyword === 'oneOf' && $passed !== 1)) {
                    return false;
                }
            }
        }
        if (isset($schema['not']) && $match($value, $schema['not'])) {
            return false;
        }
        if (isset($schema['if'])) {
            $branch = $match($value, $schema['if']) ? 'then' : 'else';
            if (isset($schema[$branch]) && ! $match($value, $schema[$branch])) {
                return false;
            }
        }
        if (array_key_exists('const', $schema) && ! self::same($value, $schema['const'])) {
            return false;
        }
        if (isset($schema['enum']) && ! array_filter($schema['enum'], fn ($allowed): bool => self::same($value, $allowed))) {
            return false;
        }
        if (isset($schema['type'])) {
            $types = is_array($schema['type']) ? $schema['type'] : [$schema['type']];
            $actual = match (true) {
                $value instanceof stdClass => 'object', is_array($value) => 'array', is_int($value) => 'integer', is_float($value) => 'number',
                is_string($value) => 'string', is_bool($value) => 'boolean', $value === null => 'null', default => 'unsupported',
            };
            if (! in_array($actual, $types, true) && ! ($actual === 'integer' && in_array('number', $types, true))) {
                return false;
            }
        }
        if ($value instanceof stdClass) {
            $properties = get_object_vars($value);
            if (array_diff($schema['required'] ?? [], array_keys($properties)) !== [] || count($properties) < ($schema['minProperties'] ?? 0) || count($properties) > ($schema['maxProperties'] ?? PHP_INT_MAX)) {
                return false;
            }
            foreach ($properties as $name => $item) {
                $known = false;
                if (isset($schema['propertyNames']) && ! $match($name, $schema['propertyNames'])) {
                    return false;
                }
                if (array_key_exists($name, $schema['properties'] ?? [])) {
                    $known = true;
                    if (! $match($item, $schema['properties'][$name])) {
                        return false;
                    }
                }
                foreach ($schema['patternProperties'] ?? [] as $pattern => $definition) {
                    if (self::pattern($pattern, $name)) {
                        $known = true;
                        if (! $match($item, $definition)) {
                            return false;
                        }
                    }
                }
                if (! $known && ! $match($item, $schema['additionalProperties'] ?? true)) {
                    return false;
                }
            }
        }
        if (is_array($value)) {
            if (count($value) < ($schema['minItems'] ?? 0) || count($value) > ($schema['maxItems'] ?? PHP_INT_MAX)) {
                return false;
            }
            $seen = [];
            $contains = 0;
            foreach ($value as $item) {
                if (isset($schema['items']) && ! $match($item, $schema['items'])) {
                    return false;
                }
                $serialized = json_encode($item, JSON_THROW_ON_ERROR);
                if (($schema['uniqueItems'] ?? false) && isset($seen[$serialized])) {
                    return false;
                }
                $seen[$serialized] = true;
                if (isset($schema['contains']) && $match($item, $schema['contains'])) {
                    $contains++;
                }
            }
            if (isset($schema['contains']) && ($contains < ($schema['minContains'] ?? 1) || $contains > ($schema['maxContains'] ?? PHP_INT_MAX))) {
                return false;
            }
        }
        if (is_string($value)) {
            $length = mb_strlen($value, 'UTF-8');
            if ($length < ($schema['minLength'] ?? 0) || $length > ($schema['maxLength'] ?? PHP_INT_MAX) || (isset($schema['pattern']) && ! self::pattern($schema['pattern'], $value))) {
                return false;
            }
            if (isset($schema['format'])) {
                $valid = match ($schema['format']) {
                    'uuid' => (bool) preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/Di', $value),
                    'date-time' => self::validDateTime($value),
                    'uri' => filter_var($value, FILTER_VALIDATE_URL) !== false,
                    default => throw new BackupFailure('BR13', 2, 'Unsupported backup schema format.'),
                };
                if (! $valid) {
                    return false;
                }
            }
        }
        if (is_int($value) || is_float($value)) {
            if ((isset($schema['minimum']) && $value < $schema['minimum']) || (isset($schema['maximum']) && $value > $schema['maximum'])
                || (isset($schema['exclusiveMinimum']) && $value <= $schema['exclusiveMinimum']) || (isset($schema['exclusiveMaximum']) && $value >= $schema['exclusiveMaximum'])
                || (isset($schema['multipleOf']) && fmod($value, $schema['multipleOf']) !== 0.0)) {
                return false;
            }
        }

        return true;
    }

    private static function same(mixed $value, mixed $expected): bool
    {
        // Decode schema constants through JSON too, preserving objects vs lists.
        return json_encode($value, JSON_THROW_ON_ERROR) === json_encode($expected, JSON_THROW_ON_ERROR);
    }

    private static function pattern(string $pattern, string $value): bool
    {
        $matched = @preg_match('~'.str_replace('~', '\\~', $pattern).'~uD', $value);
        if ($matched === false) {
            throw new BackupFailure('BR13', 2, 'Backup schema contains an invalid regular expression.');
        }

        return $matched === 1;
    }

    private static function validDateTime(string $value): bool
    {
        if (! preg_match('/\A\d{4}-(?:0[1-9]|1[0-2])-(?:0[1-9]|[12]\d|3[01])[Tt](?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d(?:\.\d+)?(?:[Zz]|[+-](?:[01]\d|2[0-3]):[0-5]\d)\z/D', $value)) {
            return false;
        }
        try {
            new DateTimeImmutable($value);
            $errors = DateTimeImmutable::getLastErrors();

            return $errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0);
        } catch (Throwable) {
            return false;
        }
    }
}
