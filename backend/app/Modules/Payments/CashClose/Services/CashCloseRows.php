<?php

declare(strict_types=1);

namespace App\Modules\Payments\CashClose\Services;

use App\Modules\Payments\Refunds\Queries\RefundRows;

/** Same explicit snapshot requirement as B16; normalizes only server-selected columns. */
final class CashCloseRows
{
    public function __construct(private RefundRows $rows) {}

    /** @return array<string,mixed> */
    public function row(string $table, string $id, string $connection, bool $lock = false): array
    {
        return $this->normalize($this->rows->row($table, $id, $connection, $lock));
    }

    /** @param array<string,mixed> $where
     * @return list<array<string,mixed>>
     */
    public function read(string $table, string $connection, array $where = [], bool $lock = false): array
    {
        return array_map($this->normalize(...), $this->rows->read($table, $connection, $where, lock: $lock));
    }

    /** @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    public function normalize(array $row): array
    {
        foreach (['receivable_manifest', 'current_manifest', 'sent_manifest', 'receipt_manifest', 'resolution_manifest', 'denominations'] as $field) {
            if (isset($row[$field]) && is_string($row[$field])) {
                $row[$field] = json_decode($row[$field], true, flags: JSON_THROW_ON_ERROR);
            }
        }
        foreach (['cutoff_cash_version', 'approved_version', 'line_depth', 'parent_line_depth'] as $field) {
            if (isset($row[$field])) {
                $row[$field] = (int) $row[$field];
            }
        }
        foreach (['cutoff_sequence'] as $field) {
            if (isset($row[$field])) {
                $row[$field] = (string) $row[$field];
            }
        }
        if (isset($row['same_keeper_recount'])) {
            $row['same_keeper_recount'] = (bool) $row['same_keeper_recount'];
        }

        return $row;
    }
}
