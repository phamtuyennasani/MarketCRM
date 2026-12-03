<?php

namespace App\Modules\Inventory\Queries;

use Closure;
use Illuminate\Database\Connection;
use Illuminate\Database\Connectors\MySqlConnector;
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

        // Only the named report connection gets this transaction implementation.
        // Laravel still owns its level/retry bookkeeping, so a lost connection
        // cannot silently reconnect and continue a report outside its snapshot.
        if (! $connection instanceof ReadSnapshotConnection) {
            $this->database->extend('mysql_report', static function (array $config, string $name): ReadSnapshotConnection {
                $config['name'] = $name;

                return new ReadSnapshotConnection(fn () => (new MySqlConnector)->connect($config),
                    $config['database'], $config['prefix'] ?? '', $config);
            });
            $this->database->purge('mysql_report');
            $connection = $this->database->connection('mysql_report');
        }

        return $connection->transaction(fn () => $read($connection), 1);
    }
}
