<?php

declare(strict_types=1);

namespace App\Support\Backup;

/** Full-only descriptor; the strict B12 warehouse descriptor remains nested and unchanged. */
final class FullFixtureManifest
{
    /** @param array<string,mixed> $value
     * @return array<string,mixed>
     */
    public static function validate(array $value): array
    {
        BackupConfig::keys($value, ['format_version', 'kind', 'fixture_id', 'warehouse', 'financial']);
        if ($value['format_version'] !== 1 || $value['kind'] !== 'B19_FULL_APPLICATION_FIXTURE' || (! is_string($value['fixture_id']) || ! self::uuid($value['fixture_id']))
            || ! is_array($value['warehouse']) || ($value['warehouse']['kind'] ?? null) !== 'B12_APPLICATION_FIXTURE') {
            throw new BackupFailure('BR04', 7, 'Full backup fixture identity is invalid.');
        }
        $financial = $value['financial'];
        if (! is_array($financial)) {
            throw new BackupFailure('BR04', 7, 'Full financial fixture must be an object.');
        }
        $lists = ['receipt_ids', 'correction_ids', 'resolution_ids', 'cash_count_ids', 'handover_ids', 'movement_ids', 'unknown_customer_ids'];
        BackupConfig::keys($financial, [...$lists, 'expected_accounts', 'expected_obligations', 'expected_cash', 'replays', 'exports']);
        foreach ($lists as $key) {
            if (! is_array($financial[$key]) || ! array_is_list($financial[$key]) || $financial[$key] === []) {
                throw new BackupFailure('BR04', 7, 'Full backup fixture requires nonempty typed source identities.');
            }
            foreach ($financial[$key] as $id) {
                if (! is_string($id) || ! self::uuid($id)) {
                    throw new BackupFailure('BR04', 7, 'Full backup source identity is invalid.');
                }
            }
        }
        foreach ($lists as $key) {
            if (count(array_unique($financial[$key])) !== count($financial[$key])) {
                throw new BackupFailure('BR04', 7, 'Full backup source identities repeat.');
            }
        }
        $shapes = ['expected_accounts' => ['id', 'balance', 'version', 'sequence'],
            'expected_obligations' => ['id', 'approved_amount', 'paid_amount', 'remaining_amount', 'reserved_amount', 'version'],
            'expected_cash' => ['id', 'state', 'balance', 'reserved_amount', 'available_amount', 'version', 'sequence'],
            'replays' => ['actor_id', 'operation', 'request_key', 'site_id', 'api_path', 'input_encrypted', 'result_sha256'],
            'exports' => ['id', 'kind', 'owner_actor_id', 'denied_actor_id', 'sha256', 'size']];
        foreach ($shapes as $key => $keys) {
            if (! is_array($financial[$key]) || ! array_is_list($financial[$key]) || $financial[$key] === []) {
                throw new BackupFailure('BR04', 7, 'Full backup fixture proof is missing.');
            }
            foreach ($financial[$key] as $row) {
                if (! is_array($row)) {
                    throw new BackupFailure('BR04', 7, 'Full proof row must be an object.');
                }
                BackupConfig::keys($row, $keys);
                if ($key === 'expected_cash' && ! in_array($row['state'], ['OPEN', 'CLOSED'], true)) {
                    throw new BackupFailure('BR04', 7, 'Full cash proof state is invalid.');
                }
                if ($key === 'exports' && (! in_array($row['kind'], ['pay_revenue', 'pay_collections', 'pay_receivables', 'pay_refunds', 'pay_cash', 'pay_handovers'], true) || $row['owner_actor_id'] === $row['denied_actor_id'])) {
                    throw new BackupFailure('BR04', 7, 'Full CSV authorization proof is invalid.');
                }
                if ($key === 'replays' && (! in_array($row['operation'], ['payments.cutover.prepare', 'shifts.open', 'sales.post', 'payments.debt-collections.post', 'payments.refund-payouts.post'], true)
                    || ! is_string($row['request_key']) || preg_match('/\A[!-~]{1,128}\z/D', $row['request_key']) !== 1
                    || ! is_string($row['api_path']) || preg_match('~\A/api/v1/[A-Za-z0-9/-]+\z~D', $row['api_path']) !== 1)) {
                    throw new BackupFailure('BR04', 7, 'Full replay proof is invalid.');
                }
                foreach ($row as $field => $scalar) {
                    if (str_ends_with($field, '_id') || $field === 'id') {
                        if (! is_string($scalar) || ! self::uuid($scalar)) {
                            throw new BackupFailure('BR04', 7, 'Full backup proof identity is invalid.');
                        }
                    } elseif ($field === 'version' || $field === 'size') {
                        if (! is_int($scalar) || $scalar < 1) {
                            throw new BackupFailure('BR04', 7, 'Full backup proof counter is invalid.');
                        }
                    } elseif ($field === 'balance' || $field === 'sequence' || str_ends_with($field, '_amount')) {
                        if (! is_string($scalar) || preg_match('/\A(?:0|[1-9][0-9]{0,19})\z/D', $scalar) !== 1) {
                            throw new BackupFailure('BR04', 7, 'Full backup exact amount is invalid.');
                        }
                    } elseif (str_ends_with($field, 'sha256')) {
                        if (! is_string($scalar) || preg_match('/\A[a-f0-9]{64}\z/D', $scalar) !== 1) {
                            throw new BackupFailure('BR04', 7, 'Full backup proof checksum is invalid.');
                        }
                    } elseif (! is_string($scalar) || $scalar === '') {
                        throw new BackupFailure('BR04', 7, 'Full backup proof scalar is invalid.');
                    }
                }
            }
        }
        if (! in_array('OPEN', array_column($financial['expected_cash'], 'state'), true) || ! in_array('CLOSED', array_column($financial['expected_cash'], 'state'), true)) {
            throw new BackupFailure('BR04', 7, 'Full restore requires separate open and closed cash histories.');
        }

        return $value;
    }

    private static function uuid(mixed $value): bool
    {
        return is_string($value) && preg_match('/\A[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}\z/D', $value) === 1;
    }
}
