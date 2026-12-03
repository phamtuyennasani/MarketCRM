<?php

declare(strict_types=1);

namespace App\Support\Backup;

use RuntimeException;

final class BackupFailure extends RuntimeException
{
    public function __construct(public readonly string $checkId, public readonly int $exitCode, string $safeMessage)
    {
        parent::__construct($safeMessage);
    }
}
