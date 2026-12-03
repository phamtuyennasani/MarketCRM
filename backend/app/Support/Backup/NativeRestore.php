<?php

declare(strict_types=1);

namespace App\Support\Backup;

use PDO;

final class NativeRestore
{
    /** @param array<string,mixed> $manifest
     * @param  callable(string,string):void  $import
     * @return array<string,mixed>
     */
    public function restore(PDO $target, string $raw, string $directory, array $manifest, NativeRestoreLease $lease, callable $import): array
    {
        $started = hrtime(true);
        $lease->assertOwned();
        $plan = (new NativeRestorePlan)->build($raw, $directory);
        if ($plan['tables'] !== count($manifest['tables']) || $plan['foreign_key_count'] !== count($manifest['constraints']['foreign_rules'])
            || array_sum(array_map('count', $plan['checks'])) !== count($manifest['constraints']['checks'])) {
            throw new BackupFailure('BR13', 4, 'Native restore plan differs from the immutable constraint inventory.');
        }
        BackupPaths::writeJson($directory.'/native-restore-plan.json', $plan);
        foreach (['structure', 'foreign_keys'] as $part) {
            $lease->assertOwned();
            BackupManifest::checksum($plan[$part]['path'], $plan[$part]['bytes'], $plan[$part]['sha256']);
            $import($plan[$part]['path'], 'import-'.$part);
            $lease->assertOwned();
        }
        $snapshot = new DatabaseSnapshot;
        $before = $snapshot->capture($target);
        if (array_keys($before['tables']) !== array_keys($manifest['tables']) || $before['objects'] !== $manifest['objects']) {
            throw new BackupFailure('BR02', 5, 'Native restore inventory differs before exact CHECK reconstruction.');
        }
        foreach ($manifest['tables'] as $table => $facts) {
            if ($before['tables'][$table]['row_count'] !== $facts['row_count'] || $before['tables'][$table]['rows_sha256'] !== $facts['rows_sha256']) {
                throw new BackupFailure('BR02', 5, 'Native restore rows differ before exact CHECK reconstruction.');
            }
        }
        foreach (['table_constraints', 'keys', 'foreign_rules', 'indexes'] as $part) {
            if ($before['constraints'][$part] !== $manifest['constraints'][$part]) {
                throw new BackupFailure('BR02', 5, 'Native restore non-CHECK metadata differs.');
            }
        }
        $statements = [];
        foreach ($plan['checks'] as $table => $checks) {
            $parts = [];
            foreach ($checks as $name => $clause) {
                $parts[] = 'DROP CHECK '.RestoreGuard::identifier($name);
            }
            foreach ($checks as $clause) {
                $parts[] = 'ADD '.$clause;
            }
            $statements[] = 'ALTER TABLE '.RestoreGuard::identifier($table).' '.implode(', ', $parts).';';
        }
        $checkPath = $directory.'/native-original-checks.sql';
        BackupPaths::write($checkPath, implode("\n", $statements)."\n");
        (new SqlScopeGuard)->check($checkPath);
        foreach ($statements as $statement) {
            $lease->assertOwned();
            $target->exec($statement);
        }
        $restored = $snapshot->capture($target);
        if ($restored['tables'] !== $manifest['tables'] || $restored['constraints'] !== $manifest['constraints'] || $restored['objects'] !== $manifest['objects']) {
            throw new BackupFailure('BR02', 5, 'Exact native restore canonical comparison failed.');
        }
        $result = ['algorithm' => $plan['algorithm'], 'raw' => $plan['raw'], 'structure' => $plan['structure'], 'foreign_keys' => $plan['foreign_keys'],
            'original_checks' => ['bytes' => BackupPaths::size($checkPath), 'sha256' => BackupPaths::sha($checkPath)],
            'tables' => $plan['tables'], 'foreign_key_checks' => 1, 'integrity' => $snapshot->integrity($target), 'elapsed_ms' => intdiv(hrtime(true) - $started, 1000000)];
        BackupPaths::writeJson($directory.'/native-restore-result.json', $result);

        return $result;
    }

    public function cleanup(PDO $target, NativeRestoreLease $lease): void
    {
        $lease->assertOwned();
        $foreign = DatabaseSnapshot::query($target, 'SELECT TABLE_NAME,CONSTRAINT_NAME,REFERENCED_TABLE_NAME FROM information_schema.referential_constraints WHERE constraint_schema=DATABASE() ORDER BY TABLE_NAME,CONSTRAINT_NAME')->fetchAll(PDO::FETCH_ASSOC);
        $cross = DatabaseSnapshot::query($target, 'SELECT COUNT(*) FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND referenced_table_schema IS NOT NULL AND referenced_table_schema<>DATABASE()')->fetchColumn();
        if ((string) $cross !== '0') {
            throw new BackupFailure('BR01', 2, 'Cross-schema constraints prevent owned native cleanup.');
        }
        foreach ($foreign as $row) {
            $lease->assertOwned();
            $target->exec('ALTER TABLE '.RestoreGuard::identifier($row['TABLE_NAME']).' DROP FOREIGN KEY '.RestoreGuard::identifier($row['CONSTRAINT_NAME']));
        }
        foreach (DatabaseSnapshot::query($target, 'SELECT TABLE_NAME,TABLE_TYPE FROM information_schema.tables WHERE table_schema=DATABASE() ORDER BY TABLE_NAME')->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $lease->assertOwned();
            if ($row['TABLE_TYPE'] !== 'BASE TABLE') {
                throw new BackupFailure('BR01', 2, 'Unsupported object prevents owned native cleanup.');
            }
            $target->exec('DROP TABLE '.RestoreGuard::identifier($row['TABLE_NAME']));
        }
    }
}
