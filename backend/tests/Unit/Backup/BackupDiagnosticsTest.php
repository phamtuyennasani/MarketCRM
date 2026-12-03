<?php

namespace Tests\Unit\Backup;

use App\Support\Backup\BackupDiagnostics;
use App\Support\Backup\BackupPaths;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

class BackupDiagnosticsTest extends TestCase
{
    public function test_private_diagnostics_preserve_failure_context_while_public_metadata_has_no_secret_or_arguments(): void
    {
        // macOS may expose the OS temp directory through the /var symlink.
        $temporaryRoot = realpath(sys_get_temp_dir());
        $this->assertNotFalse($temporaryRoot);
        $directory = $temporaryRoot.'/marketcrm-diagnostic-'.bin2hex(random_bytes(8));
        BackupPaths::mkdir($directory);
        $name = null;
        $previousSetting = ini_get('zend.exception_ignore_args');
        ini_set('zend.exception_ignore_args', '0');
        try {
            try {
                $this->throwPrivateFailure('fake-password-argument-only', 'fake-secret-private-message');
            } catch (Throwable $error) {
                $metadata = BackupDiagnostics::failureMetadata($error, $directory);
            }
            $this->assertSame('BACKUP_OPERATION_FAILED', $metadata['reason']);
            $this->assertSame('PRIVATE_FILE_CREATED', $metadata['diagnostic_status']);
            $name = $metadata['diagnostic_file'];
            $this->assertSame($name, basename($name));
            $public = json_encode($metadata, JSON_THROW_ON_ERROR);
            $this->assertStringNotContainsString('fake-', $public);
            $this->assertStringNotContainsString($directory, $public);
            $file = BackupPaths::child($directory, $name, true);
            BackupPaths::assertPrivate($file);
            $private = BackupPaths::read($file);
            $this->assertStringContainsString('fake-secret-private-message', $private);
            $this->assertStringNotContainsString('fake-password-argument-only', $private);
            $record = json_decode($private, true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame(RuntimeException::class, $record['exceptions'][0]['exception_class']);
            $this->assertNotEmpty($record['exceptions'][0]['frames']);
            foreach ($record['exceptions'][0]['frames'] as $frame) {
                $this->assertSame([], array_diff(array_keys($frame), ['file', 'line', 'class', 'function']));
            }
        } finally {
            ini_set('zend.exception_ignore_args', $previousSetting);
            if ($name !== null && is_file($directory.'/'.$name)) {
                unlink($directory.'/'.$name);
            }
            rmdir($directory);
        }
    }

    private function throwPrivateFailure(string $password, string $message): never
    {
        throw new RuntimeException($message);
    }
}
