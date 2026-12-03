<?php

namespace App\Support\Database;

use Illuminate\Support\Facades\DB;
use LogicException;

final class TestDatabaseGuard
{
    public function assertSafe(?string $connection = null): void
    {
        $database = DB::connection($connection);
        if (! app()->environment(['testing', 'browser'])
            || $database->getDriverName() !== 'mysql'
            || ! in_array($database->getConfig('host'), config('crm.test_hosts'), true)
            || ! in_array($database->getDatabaseName(), config('crm.test_databases'), true)
            || filled($database->getConfig('unix_socket'))) {
            throw new LogicException('Refusing database reset: expected an allowlisted, isolated MySQL test database.');
        }

        $actual = $database->selectOne('SELECT DATABASE() AS name')->name;
        if ($actual !== $database->getDatabaseName()) {
            throw new LogicException('Connected database differs from test configuration.');
        }

        $requirements = app(MySqlNativeForeignKeys::class);
        $requirements->assertSafe($requirements->inspect($database));
    }
}
