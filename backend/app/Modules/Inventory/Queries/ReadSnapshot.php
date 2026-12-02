<?php

namespace App\Modules\Inventory\Queries;

use Closure;
use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use LogicException;

final class ReadSnapshot
{
    public function __construct(private DatabaseManager $database) {}

    /**
     * @template T
     *
     * @param  Closure(Connection): T  $read
     * @return T
     */
    public function run(Closure $read): mixed
    {
        $connection = $this->database->connection('mysql_report');
        if ($connection->getDatabaseName() !== $this->database->connection()->getDatabaseName() || $connection->transactionLevel() !== 0 || $connection->getPdo()->inTransaction()) {
            throw new LogicException('Inventory reads require their own report snapshot on the same database.');
        }

        // mysql_report uses REPEATABLE READ. Count, rows and related values share
        // the snapshot established by the first SELECT; no write uses this connection.
        return $connection->transaction(fn () => $read($connection), 1);
    }
}
