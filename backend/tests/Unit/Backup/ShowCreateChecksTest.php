<?php

namespace Tests\Unit\Backup;

use App\Support\Backup\BackupFailure;
use App\Support\Backup\ShowCreateChecks;
use PHPUnit\Framework\TestCase;

class ShowCreateChecksTest extends TestCase
{
    public function test_json_schema_apostrophes_backslashes_parentheses_and_check_words_remain_exact_bytes(): void
    {
        $body = <<<'SQL'
((json_schema_valid(_utf8mb4'{"type":"string","description":"O\'Reilly (CHECK)","pattern":"a\\\\b"}',`payload`)) and (`name` <> _utf8mb4'CONSTRAINT `fake` CHECK ((not SQL))'))
SQL;
        $ddl = 'CREATE TABLE `rows` (`name` varchar(50), `payload` json, CONSTRAINT `actual_check` CHECK ('.$body."), CONSTRAINT `qty_check` CHECK ((`qty` >= 0))) COMMENT='CONSTRAINT `fake_check` CHECK (1)'";
        $this->assertSame(['actual_check' => $body, 'qty_check' => '(`qty` >= 0)'], ShowCreateChecks::extract($ddl));
    }

    public function test_doubled_quotes_backticks_and_nested_functions_do_not_end_a_constraint_early(): void
    {
        $body = "((`CHECK` <> 'a''b') OR isnull(`CONSTRAINT`))";
        $ddl = 'CREATE TABLE `rows` (`CHECK` varchar(50), CONSTRAINT `quoted``name` CHECK ('.$body.'))';
        $this->assertSame(['quoted`name' => $body], ShowCreateChecks::extract($ddl));
    }

    public function test_no_backslash_escapes_mode_treats_backslash_as_literal_and_preserves_it(): void
    {
        $body = <<<'SQL'
(`memo` <> 'path\')
SQL;
        $this->assertSame(['path_check' => $body], ShowCreateChecks::extract('CREATE TABLE `rows` (`memo` text, CONSTRAINT `path_check` CHECK ('.$body.'))', true));
    }

    public function test_constraint_name_matching_is_exact_and_does_not_fold_case(): void
    {
        $checks = ShowCreateChecks::extract('CREATE TABLE `rows` (`a` int, CONSTRAINT `Case_Check` CHECK ((`a` >= 0)))');
        $this->assertArrayHasKey('Case_Check', $checks);
        $this->assertArrayNotHasKey('case_check', $checks);
    }

    public function test_duplicate_named_checks_are_rejected(): void
    {
        $this->expectException(BackupFailure::class);
        ShowCreateChecks::extract('CREATE TABLE `rows` (`a` int, CONSTRAINT `same` CHECK ((`a` >= 0)), CONSTRAINT `same` CHECK ((`a` <= 1)))');
    }

    public function test_truncated_check_cannot_be_silently_omitted(): void
    {
        $this->expectException(BackupFailure::class);
        ShowCreateChecks::extract('CREATE TABLE `rows` (`a` int, CONSTRAINT `broken` CHECK ((`a` >= 0)');
    }
}
