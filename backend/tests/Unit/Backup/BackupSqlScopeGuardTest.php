<?php

namespace Tests\Unit\Backup;

use App\Support\Backup\BackupFailure;
use App\Support\Backup\SqlScopeGuard;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BackupSqlScopeGuardTest extends TestCase
{
    #[DataProvider('validDumps')]
    public function test_br13_scope_check_does_not_interpret_quoted_row_bytes_as_sql(string $sql): void
    {
        $path = tempnam(sys_get_temp_dir(), 'crm-sql-');
        file_put_contents($path, $sql);
        try {
            $this->assertSame('PASS', (new SqlScopeGuard)->check($path)['status']);
        } finally {
            unlink($path);
        }
    }

    public static function validDumps(): array
    {
        return [
            'normal tables and session statements' => ["/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */; CREATE TABLE `rows` (`id` varchar(36)); INSERT INTO `rows` VALUES ('a');"],
            'commands inside data' => ["INSERT INTO `rows` VALUES ('USE mysql; GRANT ALL; SOURCE /file; other.table; \\\\!');"],
            'quoted field names' => ["CREATE TABLE `rows` (`source` varchar(64), `user` varchar(64)); INSERT INTO `rows` VALUES ('x', 'y');"],
            'comments and escaped quote' => ["-- USE mysql\n/* DROP DATABASE db; */ INSERT INTO `rows` VALUES ('a".chr(92)."' SOURCE x');"],
            'chunk boundary in literal' => ["INSERT INTO `rows` VALUES ('".str_repeat('a', 65531).'USE mysql; '.str_repeat('b', 65539)."');"],
        ];
    }

    #[DataProvider('invalidDumps')]
    public function test_br13_server_client_qualified_and_executable_comment_commands_are_rejected(string $sql): void
    {
        $path = tempnam(sys_get_temp_dir(), 'crm-sql-');
        file_put_contents($path, $sql);
        try {
            $this->expectException(BackupFailure::class);
            (new SqlScopeGuard)->check($path);
        } finally {
            unlink($path);
        }
    }

    public static function invalidDumps(): array
    {
        return array_map(static fn ($sql): array => [$sql], [
            'USE mysql;', 'CREATE DATABASE danger;', 'DROP DATABASE danger;', "CREATE USER 'danger'@'localhost';", 'GRANT SELECT ON *.* TO danger;',
            'SOURCE secret.sql;', 'INSERT INTO `other`.`rows` VALUES (1);', 'INSERT INTO other.rows VALUES (1);', '/*!50000 CREATE DATABASE danger */;',
            'SET GLOBAL event_scheduler=ON;', 'SELECT 1 INTO OUTFILE \'/tmp/file\';', 'LOAD DATA INFILE \'/tmp/file\' INTO TABLE rows;',
            '\\! arbitrary-command;', "INSERT INTO rows VALUES ('unfinished", '/* unfinished',
        ]);
    }
}
