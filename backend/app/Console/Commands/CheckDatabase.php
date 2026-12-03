<?php

namespace App\Console\Commands;

use App\Support\Database\MySqlNativeForeignKeys;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use LogicException;
use Throwable;

class CheckDatabase extends Command
{
    protected $signature = 'crm:check-database {--connection=mysql : Configured connection to inspect without modifying it}';

    protected $description = 'Read-only MySQL 9.6.0 native foreign-key preflight for tests and releases';

    public function handle(MySqlNativeForeignKeys $requirements): int
    {
        try {
            $settings = $requirements->inspect(DB::connection((string) $this->option('connection')));
        } catch (Throwable) {
            // Connection errors can contain credentials or private endpoints.
            $this->error('Database preflight could not inspect the configured connection. No server setting was changed.');

            return self::FAILURE;
        }
        $this->table(['Server version', 'Native foreign keys', 'Session foreign_key_checks'], [[
            $settings['server_version'],
            $settings['native_foreign_keys'] === null ? 'UNAVAILABLE' : ($settings['native_foreign_keys'] ? 'ON' : 'OFF'),
            $settings['foreign_key_checks'] ? '1' : '0',
        ]]);
        try {
            $requirements->assertSafe($settings);
        } catch (LogicException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
        $this->info('MySQL native foreign-key preflight passed.');

        return self::SUCCESS;
    }
}
