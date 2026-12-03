<?php

declare(strict_types=1);

namespace App\Modules\Payments\CashClose\Data;

use App\Support\Errors\DomainError;
use Brick\Math\BigInteger;

/** Public identities are route injected; financial source facts are never accepted. */
final class CashCloseInput
{
    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public static function count(array $input, string $verb): array
    {
        $data = self::fields($input, ['cash_count_id', 'expected_version'], match ($verb) {
            'save' => ['counted_amount' => null, 'denominations' => [], 'reason' => null],
            'return' => ['reason' => null], default => [],
        });
        self::identity($data, 'cash_count_id');
        if ($verb === 'save') {
            self::money($data['counted_amount']);
            $data['denominations'] = self::denominations($data['denominations'], $data['counted_amount']);
            $data['reason'] = self::text($data['reason'], true);
        } elseif ($verb === 'return') {
            $data['reason'] = self::text($data['reason']);
        }
        self::check(in_array($verb, ['save', 'submit', 'return', 'approve'], true));

        return $data;
    }

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public static function handover(array $input, string $verb): array
    {
        self::check(in_array($verb, ['create', 'save', 'send'], true));
        $field = $verb === 'create' ? 'cash_count_id' : 'handover_id';
        $data = self::fields($input, [$field, 'expected_version'], $verb === 'create' ? [] : ['lines' => []]);
        self::identity($data, $field);
        if ($verb !== 'create') {
            self::check(is_array($data['lines']) && array_is_list($data['lines']) && count($data['lines']) <= 100);
            $lines = [];
            foreach ($data['lines'] as $line) {
                self::check(is_array($line));
                $line = self::fields($line, ['destination_type', 'recipient_id', 'amount']);
                self::check(in_array($line['destination_type'], ['NEXT_SHIFT', 'MANAGER', 'RETAINED'], true));
                self::uuid($line['recipient_id']);
                self::money($line['amount'], true);
                $lines[] = $line;
            }
            $data['lines'] = $lines;
        }

        return $data;
    }

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public static function line(array $input, string $verb): array
    {
        $required = match ($verb) {
            'release' => ['destination_type', 'recipient_id', 'amount'],
            'receive' => ['actual_amount', 'evidence_note'],
            'dispute' => ['amount', 'reason', 'evidence_note'],
            'resolve' => ['amount', 'reason', 'evidence_note', 'responsible_user_id'],
            default => throw new DomainError('CASH_CLOSE_INPUT_INVALID', 'Thao tác bàn giao không được hỗ trợ.', 422),
        };
        $data = self::fields($input, ['handover_line_id', 'expected_version', ...$required], $verb === 'receive' ? ['same_keeper_recount' => false] : []);
        self::identity($data, 'handover_line_id');
        if ($verb === 'release') {
            self::check(in_array($data['destination_type'], ['NEXT_SHIFT', 'MANAGER'], true));
            self::uuid($data['recipient_id']);
        }
        self::money($data[$verb === 'receive' ? 'actual_amount' : 'amount'], $verb !== 'dispute');
        if (isset($data['same_keeper_recount'])) {
            self::check(is_bool($data['same_keeper_recount']));
        }
        foreach (['reason', 'evidence_note'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = self::text($data[$field]);
            }
        }
        if ($verb === 'resolve') {
            self::uuid($data['responsible_user_id']);
        }

        return $data;
    }

    /** @param array<string,mixed> $input
     * @param  list<string>  $required
     * @param  array<string,mixed>  $defaults
     * @return array<string,mixed>
     */
    private static function fields(array $input, array $required, array $defaults = []): array
    {
        self::check(array_diff(array_keys($input), [...$required, ...array_keys($defaults)]) === [] && array_diff($required, array_keys($input)) === []);

        return $input + $defaults;
    }

    /** @param array<string,mixed> $data */
    private static function identity(array $data, string $field): void
    {
        self::uuid($data[$field]);
        self::check(is_int($data['expected_version']) && $data['expected_version'] > 0 && $data['expected_version'] < 4294967295);
    }

    private static function uuid(mixed $value): void
    {
        self::check(is_string($value) && preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/D', $value) === 1);
    }

    private static function money(mixed $value, bool $positive = false): void
    {
        self::check(is_string($value) && preg_match('/\A(?:0|[1-9][0-9]{0,19})\z/D', $value) === 1 && (! $positive || $value !== '0'));
    }

    private static function text(mixed $value, bool $nullable = false): ?string
    {
        if ($value === null && $nullable) {
            return null;
        }
        self::check(is_string($value) && mb_check_encoding($value, 'UTF-8') && trim($value) !== '' && mb_strlen($value) <= 2000 && strlen($value) <= 4000 && ! str_contains($value, "\0"));

        return trim($value);
    }

    /** @return list<array{denomination:string,pieces:string}> */
    private static function denominations(mixed $value, mixed $counted): array
    {
        self::check(is_array($value) && array_is_list($value) && count($value) <= 30);
        $seen = [];
        $total = BigInteger::zero();
        $result = [];
        foreach ($value as $row) {
            self::check(is_array($row));
            $row = self::fields($row, ['denomination', 'pieces']);
            self::money($row['denomination'], true);
            self::money($row['pieces']);
            self::check(! in_array($row['denomination'], $seen, true));
            $seen[] = $row['denomination'];
            $total = $total->plus(BigInteger::of($row['denomination'])->multipliedBy($row['pieces']));
            $result[] = ['denomination' => $row['denomination'], 'pieces' => $row['pieces']];
        }
        self::check($result === [] || (string) $total === $counted);
        usort($result, fn (array $a, array $b): int => BigInteger::of($a['denomination'])->compareTo($b['denomination']));

        return $result;
    }

    private static function check(bool $condition): void
    {
        if (! $condition) {
            throw new DomainError('CASH_CLOSE_INPUT_INVALID', 'Dữ liệu kiểm đếm hoặc bàn giao không đúng định dạng hay chứa trường không được hỗ trợ.', 422);
        }
    }
}
