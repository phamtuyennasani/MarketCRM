<?php

declare(strict_types=1);

namespace App\Support\Backup;

use Throwable;

/** Raw diagnostics stay owner-only; public results contain only the basename. */
final class BackupDiagnostics
{
    /** @return array{reason:string,diagnostic_file:?string,diagnostic_status:string} */
    public static function failureMetadata(Throwable $error, string $runDirectory): array
    {
        $diagnostic = null;
        try {
            $diagnostic = self::record($error, $runDirectory);
        } catch (Throwable) {
            // Never expose the original failure when even diagnostic IO fails.
        }

        return ['reason' => 'BACKUP_OPERATION_FAILED', 'diagnostic_file' => $diagnostic,
            'diagnostic_status' => $diagnostic === null ? 'WRITE_FAILED' : 'PRIVATE_FILE_CREATED'];
    }

    public static function record(Throwable $error, string $runDirectory): string
    {
        $root = BackupPaths::canonical($runDirectory);
        BackupPaths::assertPrivate($root);
        $name = 'diagnostic-'.bin2hex(random_bytes(8)).'.json';
        $chain = [];
        do {
            $frames = [];
            foreach ($error->getTrace() as $frame) {
                $frames[] = array_intersect_key($frame, array_flip(['file', 'line', 'class', 'function']));
            }
            $chain[] = ['exception_class' => $error::class, 'message' => $error->getMessage(), 'file' => $error->getFile(), 'line' => $error->getLine(), 'frames' => $frames];
            $error = $error->getPrevious();
        } while ($error !== null && count($chain) < 16);
        BackupPaths::writeJson(BackupPaths::child($root, $name), ['format_version' => 1, 'created_at' => ServiceQuiescer::now(), 'exceptions' => $chain]);

        return $name;
    }
}
