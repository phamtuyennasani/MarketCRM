<?php

namespace App\Console\Commands;

use App\Support\Database\TestDatabaseGuard;
use Illuminate\Console\Command;

class AssertTestDatabase extends Command
{
    protected $signature = 'crm:assert-test-database';

    protected $description = 'Verify the actual MySQL connection is an isolated test database';

    public function handle(TestDatabaseGuard $guard): int
    {
        $guard->assertSafe();
        $this->info('Isolated MySQL test database verified.');

        return self::SUCCESS;
    }
}
