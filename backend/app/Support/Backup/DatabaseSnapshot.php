<?php

declare(strict_types=1);

namespace App\Support\Backup;

use PDO;
use PDOStatement;

final class DatabaseSnapshot
{
    public const string ALGORITHM = 'typed-base64-columns-sort-row-sha256-v1';

    public static function query(PDO $pdo, string $sql): PDOStatement
    {
        $statement = $pdo->query($sql);
        if ($statement === false) {
            throw new BackupFailure('BR02', 5, 'A required metadata/verification query failed.');
        }

        return $statement;
    }

    /**
     * @return array<string,mixed> */
    public function capture(PDO $pdo): array
    {
        $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY');
        try {
            $tables = [];
            $inventory = DatabaseSnapshot::query($pdo, 'SELECT TABLE_NAME, TABLE_TYPE, ENGINE, TABLE_COLLATION FROM information_schema.tables WHERE table_schema=DATABASE() ORDER BY TABLE_NAME')->fetchAll(PDO::FETCH_ASSOC);
            $objects = $this->objects($pdo);
            if (array_filter($objects) !== []) {
                throw new BackupFailure('BR02', 7, 'Views/triggers/routines/events require an explicitly reviewed definer restore adapter.');
            }
            foreach ($inventory as $table) {
                if ($table['TABLE_TYPE'] !== 'BASE TABLE' || $table['ENGINE'] !== 'InnoDB') {
                    throw new BackupFailure('BR02', 2, 'Every backup base table must be InnoDB.');
                }
                $name = $table['TABLE_NAME'];
                $statement = $pdo->prepare('SELECT COLUMN_NAME,ORDINAL_POSITION,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,GENERATION_EXPRESSION,CHARACTER_SET_NAME,COLLATION_NAME FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? ORDER BY ORDINAL_POSITION');
                $statement->execute([$name]);
                $columns = $statement->fetchAll(PDO::FETCH_ASSOC);
                $ddlRow = DatabaseSnapshot::query($pdo, 'SHOW CREATE TABLE '.RestoreGuard::identifier($name))->fetch(PDO::FETCH_NUM);
                if ($ddlRow === false || ! isset($ddlRow[1])) {
                    throw new BackupFailure('BR02', 5, 'SHOW CREATE TABLE returned no definition.');
                }
                $ddl = $ddlRow[1];
                $schema = ['columns' => $columns, 'engine' => $table['ENGINE'], 'collation' => $table['TABLE_COLLATION'], 'create_table' => $ddl];
                $columnNames = array_column($columns, 'COLUMN_NAME');
                $select = DatabaseSnapshot::query($pdo, 'SELECT '.implode(',', array_map(RestoreGuard::identifier(...), $columnNames)).' FROM '.RestoreGuard::identifier($name));
                $digests = [];
                while ($row = $select->fetch(PDO::FETCH_NUM)) {
                    $digests[] = self::hash(array_map(static fn ($value): array => $value === null ? ['null' => true] : ['bytes_base64' => base64_encode((string) $value)], $row));
                }
                sort($digests, SORT_STRING);
                $tables[$name] = ['row_count' => count($digests), 'schema_sha256' => self::hash($schema), 'rows_sha256' => hash('sha256', implode("\n", $digests)), 'engine' => 'InnoDB'];
            }
            $constraints = $this->constraints($pdo);
            $attachments = isset($tables['attachments']) ? DatabaseSnapshot::query($pdo, 'SELECT id,disk,path,purpose,size,mime_type,owner_user_id,site_id,bound_source_type,bound_source_id FROM attachments ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) : [];
            $migrations = isset($tables['migrations']) ? DatabaseSnapshot::query($pdo, 'SELECT id,migration,batch FROM migrations ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) : [];
            $crypto = isset($tables['push_installations']) ? DatabaseSnapshot::query($pdo, 'SELECT id,fid,fid_hash FROM push_installations ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) : [];

            return ['canonical_algorithm' => self::ALGORITHM, 'tables' => $tables, 'constraints' => $constraints, 'objects' => $objects,
                'attachments' => $attachments, 'migrations' => $migrations, 'crypto' => $crypto];
        } finally {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
        }
    }

    /**
     * @return array<string,int> */
    public function integrity(PDO $pdo): array
    {
        $foreign = DatabaseSnapshot::query($pdo, 'SELECT CONSTRAINT_NAME,TABLE_NAME,COLUMN_NAME,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME,ORDINAL_POSITION FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND referenced_table_name IS NOT NULL ORDER BY TABLE_NAME,CONSTRAINT_NAME,ORDINAL_POSITION')->fetchAll(PDO::FETCH_ASSOC);
        $groups = [];
        foreach ($foreign as $row) {
            $groups[$row['TABLE_NAME'].'|'.$row['CONSTRAINT_NAME']][] = $row;
        }
        $orphans = [];
        foreach ($groups as $id => $columns) {
            $join = [];
            $nonnull = [];
            foreach ($columns as $row) {
                $join[] = 'c.'.RestoreGuard::identifier($row['COLUMN_NAME']).'=p.'.RestoreGuard::identifier($row['REFERENCED_COLUMN_NAME']);
                $nonnull[] = 'c.'.RestoreGuard::identifier($row['COLUMN_NAME']).' IS NOT NULL';
            }
            $first = $columns[0];
            $sql = 'SELECT COUNT(*) FROM '.RestoreGuard::identifier($first['TABLE_NAME']).' c LEFT JOIN '.RestoreGuard::identifier($first['REFERENCED_TABLE_NAME']).' p ON '.implode(' AND ', $join)
                .' WHERE '.implode(' AND ', $nonnull).' AND p.'.RestoreGuard::identifier($first['REFERENCED_COLUMN_NAME']).' IS NULL';
            if ((int) DatabaseSnapshot::query($pdo, $sql)->fetchColumn() !== 0) {
                $orphans[] = $id;
            }
        }
        $checks = DatabaseSnapshot::query($pdo, "SELECT t.TABLE_NAME,t.CONSTRAINT_NAME,t.ENFORCED,c.CHECK_CLAUSE FROM information_schema.table_constraints t JOIN information_schema.check_constraints c ON c.CONSTRAINT_SCHEMA=t.CONSTRAINT_SCHEMA AND c.CONSTRAINT_NAME=t.CONSTRAINT_NAME WHERE t.CONSTRAINT_SCHEMA=DATABASE() AND t.CONSTRAINT_TYPE='CHECK' ORDER BY t.TABLE_NAME,t.CONSTRAINT_NAME")->fetchAll(PDO::FETCH_ASSOC);
        $sqlMode = DatabaseSnapshot::query($pdo, 'SELECT @@sql_mode')->fetchColumn();
        if (! is_string($sqlMode)) {
            throw new BackupFailure('BR02', 5, 'Cannot determine the SQL mode for CHECK verification.');
        }
        $noBackslashEscapes = in_array('NO_BACKSLASH_ESCAPES', explode(',', strtoupper($sqlMode)), true);
        $definitions = [];
        $violations = [];
        foreach ($checks as $check) {
            if (! isset($definitions[$check['TABLE_NAME']])) {
                $row = DatabaseSnapshot::query($pdo, 'SHOW CREATE TABLE '.RestoreGuard::identifier($check['TABLE_NAME']))->fetch(PDO::FETCH_NUM);
                if ($row === false || ! isset($row[1]) || ! is_string($row[1])) {
                    throw new BackupFailure('BR02', 5, 'Cannot load the server-generated CHECK definition.');
                }
                $definitions[$check['TABLE_NAME']] = ShowCreateChecks::extract($row[1], $noBackslashEscapes);
            }
            $expression = $definitions[$check['TABLE_NAME']][$check['CONSTRAINT_NAME']] ?? null;
            if (! is_string($expression)) {
                throw new BackupFailure('BR02', 5, 'CHECK metadata does not match an exact named SHOW CREATE constraint.');
            }
            if ($check['ENFORCED'] !== 'YES' || (int) DatabaseSnapshot::query($pdo, 'SELECT COUNT(*) FROM '.RestoreGuard::identifier($check['TABLE_NAME']).' WHERE NOT ('.$expression.')')->fetchColumn() !== 0) {
                $violations[] = $check['TABLE_NAME'].'|'.$check['CONSTRAINT_NAME'];
            }
        }
        if ($orphans !== [] || $violations !== []) {
            throw new BackupFailure('BR02', 5, 'Foreign-key or CHECK integrity failed; constraint identifiers are in private evidence.');
        }

        return ['foreign_keys_checked' => count($groups), 'checks_checked' => count($checks), 'orphans' => 0, 'check_violations' => 0];
    }

    /**
     * @return array<string,mixed> */
    private function constraints(PDO $pdo): array
    {
        $parts = [
            'table_constraints' => 'SELECT TABLE_NAME,CONSTRAINT_NAME,CONSTRAINT_TYPE,ENFORCED FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() ORDER BY TABLE_NAME,CONSTRAINT_NAME',
            'keys' => 'SELECT TABLE_NAME,CONSTRAINT_NAME,COLUMN_NAME,ORDINAL_POSITION,POSITION_IN_UNIQUE_CONSTRAINT,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME FROM information_schema.key_column_usage WHERE table_schema=DATABASE() ORDER BY TABLE_NAME,CONSTRAINT_NAME,ORDINAL_POSITION',
            'foreign_rules' => 'SELECT TABLE_NAME,CONSTRAINT_NAME,UNIQUE_CONSTRAINT_NAME,MATCH_OPTION,UPDATE_RULE,DELETE_RULE,REFERENCED_TABLE_NAME FROM information_schema.referential_constraints WHERE constraint_schema=DATABASE() ORDER BY TABLE_NAME,CONSTRAINT_NAME',
            'checks' => 'SELECT CONSTRAINT_NAME,CHECK_CLAUSE FROM information_schema.check_constraints WHERE constraint_schema=DATABASE() ORDER BY CONSTRAINT_NAME',
            'indexes' => 'SELECT TABLE_NAME,INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,COLLATION,SUB_PART,NULLABLE,INDEX_TYPE,IS_VISIBLE,EXPRESSION FROM information_schema.statistics WHERE table_schema=DATABASE() ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX',
        ];
        $result = [];
        foreach ($parts as $key => $sql) {
            $result[$key] = DatabaseSnapshot::query($pdo, $sql)->fetchAll(PDO::FETCH_ASSOC);
        }

        return [...$result, 'sha256' => self::hash($result)];
    }

    /**
     * @return array<string,array<array-key,mixed>> */
    private function objects(PDO $pdo): array
    {
        return [
            'views' => DatabaseSnapshot::query($pdo, 'SELECT TABLE_NAME,VIEW_DEFINITION,CHECK_OPTION,IS_UPDATABLE,DEFINER,SECURITY_TYPE FROM information_schema.views WHERE table_schema=DATABASE() ORDER BY TABLE_NAME')->fetchAll(PDO::FETCH_ASSOC),
            'triggers' => DatabaseSnapshot::query($pdo, 'SELECT TRIGGER_NAME,EVENT_MANIPULATION,EVENT_OBJECT_TABLE,ACTION_STATEMENT,ACTION_TIMING,DEFINER FROM information_schema.triggers WHERE trigger_schema=DATABASE() ORDER BY TRIGGER_NAME')->fetchAll(PDO::FETCH_ASSOC),
            'routines' => DatabaseSnapshot::query($pdo, 'SELECT ROUTINE_NAME,ROUTINE_TYPE,ROUTINE_DEFINITION,DEFINER,SECURITY_TYPE FROM information_schema.routines WHERE routine_schema=DATABASE() ORDER BY ROUTINE_NAME')->fetchAll(PDO::FETCH_ASSOC),
            'events' => DatabaseSnapshot::query($pdo, 'SELECT EVENT_NAME,EVENT_DEFINITION,DEFINER,STATUS FROM information_schema.events WHERE event_schema=DATABASE() ORDER BY EVENT_NAME')->fetchAll(PDO::FETCH_ASSOC),
        ];
    }

    /**
     * @param array<array-key,mixed> $data */
    public static function hash(array $data): string
    {
        return hash('sha256', json_encode($data, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }
}
