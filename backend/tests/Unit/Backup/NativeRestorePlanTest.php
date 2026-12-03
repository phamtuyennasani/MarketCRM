<?php

declare(strict_types=1);

namespace Tests\Unit\Backup;

use App\Support\Backup\BackupFailure;
use App\Support\Backup\BackupPaths;
use App\Support\Backup\NativeRestorePlan;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class NativeRestorePlanTest extends TestCase
{
    public function test_native_plan_preserves_quoted_data_checks_and_indexes_while_staging_only_named_foreign_keys(): void
    {
        $this->withDump($this->dump(), function (string $raw, string $directory): void {
            $before = hash_file('sha256', $raw);
            $plan = (new NativeRestorePlan)->build($raw, $directory);
            $body = BackupPaths::read($plan['structure']['path']);
            self::assertSame($before, hash_file('sha256', $raw));
            self::assertSame(2, $plan['tables']);
            self::assertSame(1, $plan['foreign_key_count']);
            self::assertSame(4, $plan['removed_toggles']);
            self::assertStringContainsString("'FOREIGN_KEY_CHECKS; CREATE TABLE `hostile` (x); DROP DATABASE other'", $body);
            self::assertStringContainsString('UNIQUE KEY `child_scope` (`id`,`parent_id`)', $body);
            self::assertStringContainsString("CONSTRAINT `child_values` CHECK ((`kind` in (_ascii'pay_revenue',_ascii'pay_refunds')) and (`parent_id` is not null))", $body);
            self::assertStringNotContainsString('CONSTRAINT `child_parent` FOREIGN KEY', $body);
            self::assertStringContainsString('ALTER TABLE `child` ADD CONSTRAINT `child_parent` FOREIGN KEY (`parent_id`) REFERENCES `parent` (`id`);', BackupPaths::read($plan['foreign_keys']['path']));
            self::assertSame("CONSTRAINT `child_values` CHECK ((`kind` in (_ascii'pay_revenue',_ascii'pay_refunds')) and (`parent_id` is not null))", $plan['checks']['child']['child_values']);
        });
    }

    #[DataProvider('invalidDumps')]
    public function test_unsupported_or_hostile_dump_fails_closed(string $case): void
    {
        $dump = match ($case) {
            'unrecognized-toggle' => $this->dump()."\nSET FOREIGN_KEY_CHECKS=0;",
            'missing-toggle' => str_replace('/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;', '', $this->dump()),
            'cross-schema' => str_replace('REFERENCES `parent`', 'REFERENCES `foreign_schema`.`parent`', $this->dump()),
            'truncated-quote' => $this->dump()."\nINSERT INTO `child` VALUES ('unfinished",
            'duplicate-table' => $this->dump()."\nCREATE TABLE `parent` (`id` int) ENGINE=InnoDB;",
            'client-command' => $this->dump()."\nSOURCE private.sql;",
            default => throw new \LogicException('Unknown native restore test vector.'),
        };
        $this->withDump($dump, function (string $raw, string $directory): void {
            $this->expectException(BackupFailure::class);
            (new NativeRestorePlan)->build($raw, $directory);
        });
    }

    /** @return iterable<string,array{string}> */
    public static function invalidDumps(): iterable
    {
        foreach (['unrecognized-toggle', 'missing-toggle', 'cross-schema', 'truncated-quote', 'duplicate-table', 'client-command'] as $case) {
            yield $case => [$case];
        }
    }

    private function dump(): string
    {
        return <<<'SQL'
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
CREATE TABLE `parent` (
  `id` int NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE `child` (
  `id` int NOT NULL,
  `parent_id` int NOT NULL,
  `kind` varchar(16) CHARACTER SET ascii NOT NULL,
  `notes` text,
  UNIQUE KEY `child_scope` (`id`,`parent_id`),
  CONSTRAINT `child_parent` FOREIGN KEY (`parent_id`) REFERENCES `parent` (`id`),
  CONSTRAINT `child_values` CHECK ((`kind` in (_ascii'pay_revenue',_ascii'pay_refunds')) and (`parent_id` is not null))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT INTO `parent` VALUES (1);
INSERT INTO `child` VALUES (1,1,'pay_refunds','FOREIGN_KEY_CHECKS; CREATE TABLE `hostile` (x); DROP DATABASE other');
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
SQL;
    }

    /** @param callable(string,string):void $callback */
    private function withDump(string $sql, callable $callback): void
    {
        $directory = sys_get_temp_dir().'/marketcrm-native-plan-'.bin2hex(random_bytes(8));
        BackupPaths::mkdir($directory);
        $raw = $directory.'/database.sql';
        BackupPaths::write($raw, $sql);
        try {
            $callback($raw, $directory);
        } finally {
            foreach (glob($directory.'/*') ?: [] as $file) {
                unlink($file);
            }
            rmdir($directory);
        }
    }
}
