<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Queries;

use Illuminate\Database\MySqlConnection;

/** Keep Laravel's transaction counter/reconnect protection with an explicit read view. */
final class ReadSnapshotConnection extends MySqlConnection
{
    protected function executeBeginTransactionStatement(): void
    {
        $this->getPdo()->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $this->getPdo()->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY');
    }
}
