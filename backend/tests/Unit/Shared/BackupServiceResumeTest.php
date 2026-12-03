<?php

declare(strict_types=1);

namespace Tests\Unit\Shared;

use App\Support\Backup\BackupConfig;
use App\Support\Backup\BackupFailure;
use App\Support\Backup\RestoreGuard;
use App\Support\Backup\ServiceQuiescer;
use Illuminate\Filesystem\Filesystem;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

final class BackupServiceResumeTest extends TestCase
{
    public function test_unlock_failure_still_resumes_the_owned_controller_and_is_not_reported_as_success(): void
    {
        $backend = dirname(__DIR__, 3);
        // A local temp directory supports real Windows ACL application. The
        // shared workspace may be a remote drive without Set-Acl support.
        $parent = realpath(sys_get_temp_dir());
        $root = $parent.'/b12-service-unit-'.bin2hex(random_bytes(8));
        mkdir($root.'/scripts/backup', 0700, true);
        mkdir($root.'/private', 0700);
        try {
            $script = $root.'/scripts/backup/controller.php';
            copy($backend.'/tests/Support/Backup/ServiceControllerFixture.php', $script);
            $stateFile = $root.'/services.json';
            $before = ['format_version' => 1, 'owner_id' => '3172f499-298f-487f-84aa-573d97c31505',
                'source_database' => 'marketcrm_b12_source_test', 'source_private_storage_root' => $root.'/private',
                'controller_argv' => [PHP_BINARY, $script, '--state', $stateFile],
                'processes' => [['role' => 'worker', 'pid' => null, 'argv' => [PHP_BINARY, $script], 'cwd' => $root, 'creation_token' => null, 'running' => false]],
                'admission_closed' => false];
            file_put_contents($stateFile, json_encode([...$before, 'admission_closed' => true], JSON_THROW_ON_ERROR));
            $config = new BackupConfig(['runtime' => ['php_binary' => str_replace('\\', '/', PHP_BINARY)],
                'services' => ['state_file' => $stateFile, 'drain_timeout_seconds' => 2],
                'source' => ['purpose' => 'isolated_fixture', 'database' => ['name' => 'marketcrm_b12_source_test'], 'private_storage_root' => str_replace('\\', '/', realpath($root.'/private'))]], $root.'/config.json', str_replace('\\', '/', $root));
            $quiescer = new ServiceQuiescer($config, new RestoreGuard, $root);
            self::assertTrue($quiescer->status()['admission_closed']);
            $lostConnection = new class extends PDO
            {
                public function __construct() {}

                public function exec(string $statement): int|false
                {
                    if ($statement === 'UNLOCK TABLES') {
                        throw new PDOException('Simulated lost connection at unlock.');
                    }

                    return 0;
                }
            };
            foreach (['before' => $before, 'requested' => true, 'lockConnection' => $lostConnection] as $name => $value) {
                (new ReflectionProperty($quiescer, $name))->setValue($quiescer, $value);
            }
            try {
                $quiescer->resume();
                self::fail('A failed unlock must not be reported as successful.');
            } catch (BackupFailure $error) {
                self::assertSame(6, $error->exitCode, $error->getMessage());
                self::assertSame('BR12', $error->checkId);
            }
            self::assertSame('1', file_get_contents($stateFile.'.resume-count'));
            self::assertFalse(json_decode(file_get_contents($stateFile), true, flags: JSON_THROW_ON_ERROR)['admission_closed']);
            self::assertNull((new ReflectionProperty($quiescer, 'lockConnection'))->getValue($quiescer));
        } finally {
            $actual = realpath($root);
            self::assertNotFalse($actual);
            self::assertStringStartsWith(strtolower($parent).DIRECTORY_SEPARATOR, strtolower($actual));
            (new Filesystem)->deleteDirectory($actual);
        }
    }
}
