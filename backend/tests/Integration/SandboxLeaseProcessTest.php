<?php

namespace Tests\Integration;

use App\Support\Backup\BackupPaths;
use LogicException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/** Explicit opt-in real MySQL test, outside Core/Concurrency discovery and without any schema reset. */
class SandboxLeaseProcessTest extends TestCase
{
    public function test_another_profile_and_host_alias_cannot_claim_the_same_schema_until_the_owner_process_exits(): void
    {
        $configFile = getenv('CRM_SANDBOX_LEASE_CONTEXT');
        if (! is_string($configFile) || $configFile === '') {
            throw new LogicException('Set CRM_SANDBOX_LEASE_CONTEXT to an isolated B12 env/private-root/side JSON before this explicit integration run.');
        }
        BackupPaths::assertPrivate($configFile);
        $configuration = json_decode(BackupPaths::read($configFile), true, flags: JSON_THROW_ON_ERROR);
        $directory = sys_get_temp_dir().'/marketcrm-lease-process-'.bin2hex(random_bytes(8));
        BackupPaths::mkdir($directory);
        $ownerFile = $directory.'/owner-context.json';
        $contenderFile = $directory.'/contender-context.json';
        BackupPaths::writeJson($ownerFile, [...$configuration, 'operation' => 'hold', 'profile' => 'core', 'host' => '127.0.0.1']);
        BackupPaths::writeJson($contenderFile, [...$configuration, 'operation' => 'try', 'profile' => 'full', 'host' => 'localhost']);
        $worker = dirname(__DIR__).'/Support/Workers/sandbox-lease-worker.php';
        $owner = new Process([PHP_BINARY, $worker, '--context', $ownerFile], dirname(__DIR__, 2));
        $owner->setTimeout(40);
        try {
            $owner->start();
            $until = hrtime(true) + 15000000000;
            while (! is_file($directory.'/owner-ready.json')) {
                if (! $owner->isRunning() || hrtime(true) >= $until) {
                    $this->fail('The isolated lease owner did not become ready.');
                }
                usleep(10000);
            }
            $metadata = json_decode(BackupPaths::read($directory.'/owner-ready.json'), true, flags: JSON_THROW_ON_ERROR);
            $contender = new Process([PHP_BINARY, $worker, '--context', $contenderFile], dirname(__DIR__, 2));
            $contender->setTimeout(15);
            $contender->run();
            $this->assertSame(20, $contender->getExitCode());
            $this->assertSame(['status' => 'BLOCKED'], json_decode($contender->getOutput(), true, flags: JSON_THROW_ON_ERROR));
            BackupPaths::write($directory.'/release-owner', 'release');
            $owner->wait();
            $this->assertSame(0, $owner->getExitCode());
            $probe = new Process([PHP_BINARY, $worker, '--context', $contenderFile], dirname(__DIR__, 2));
            $probe->setTimeout(15);
            $probe->run();
            $this->assertSame(0, $probe->getExitCode());
            $result = json_decode($probe->getOutput(), true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame('CLAIMED', $result['status']);
            $this->assertSame($metadata['key'], $result['key']);
            $this->assertNotSame($metadata['pid'], $result['pid']);
        } finally {
            if ($owner->isRunning()) {
                $owner->stop(3);
            }
            // Only exact files in the newly created private directory are removed.
            foreach (['owner-context.json', 'contender-context.json', 'owner-ready.json', 'owner-ready.tmp', 'release-owner'] as $name) {
                $path = BackupPaths::child($directory, $name);
                if (is_file($path)) {
                    unlink($path);
                }
            }
            rmdir($directory);
        }
    }
}
