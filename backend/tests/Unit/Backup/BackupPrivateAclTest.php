<?php

namespace Tests\Unit\Backup;

use App\Support\Backup\BackupFailure;
use App\Support\Backup\BackupPaths;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class BackupPrivateAclTest extends TestCase
{
    public function test_restrict_removes_a_foreign_read_grant_and_check_rejects_it_before_repair(): void
    {
        $directory = sys_get_temp_dir().'/marketcrm-private-acl-'.bin2hex(random_bytes(8));
        BackupPaths::mkdir($directory);
        $file = $directory.'/nonsecret-fixture.txt';
        BackupPaths::write($file, 'nonsecret ACL fixture');
        try {
            if (PHP_OS_FAMILY === 'Windows') {
                $grant = new Process(['icacls.exe', $file, '/grant', '*S-1-1-0:(R)']);
                $grant->run();
                $this->assertSame(0, $grant->getExitCode());
            } else {
                $this->assertTrue(chmod($file, 0644));
            }
            try {
                BackupPaths::assertPrivate($file);
                $this->fail('Foreign read access must be rejected.');
            } catch (BackupFailure $error) {
                $this->assertSame('BR01', $error->checkId);
                $this->assertSame(2, $error->exitCode);
            }
            BackupPaths::restrict($file);
            BackupPaths::assertPrivate($file);
            $this->assertSame('nonsecret ACL fixture', BackupPaths::read($file));
        } finally {
            unlink($file);
            rmdir($directory);
        }
    }
}
