<?php

namespace Tests\Concurrency\Payments\Cutover;

use App\Support\Clock\Clock;
use App\Support\Database\TestDatabaseGuard;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Symfony\Component\Process\Process;

final class CutoverProcessHarness
{
    public function run(string $scenario, array $parameters): array
    {
        app(TestDatabaseGuard::class)->assertSafe();
        if (DB::transactionLevel() !== 0 || config('crm.schema_profile') !== 'full') {
            throw new RuntimeException('Committed guarded full fixtures required.');
        }
        $directory = storage_path('framework/testing/cutover-race-'.bin2hex(random_bytes(12)));
        if (! is_dir(dirname($directory))) {
            mkdir(dirname($directory), 0700, true);
        }
        if (! mkdir($directory, 0700)) {
            throw new RuntimeException('Cannot create private worker directory.');
        }
        $workers = [];
        try {
            $configuration = $directory.'/configuration.json';
            file_put_contents($configuration, json_encode(['scenario' => $scenario, 'parameters' => $parameters,
                'clock_now' => app(Clock::class)->now()->format('Y-m-d\TH:i:s.uP'), 'connection' => DB::connection()->getConfig(),
                'report_connection' => config('database.connections.mysql_report'), 'test_databases' => config('crm.test_databases'),
                'test_hosts' => config('crm.test_hosts')], JSON_THROW_ON_ERROR));
            chmod($configuration, 0600);
            foreach (['a', 'b'] as $role) {
                $process = new Process([PHP_BINARY, __DIR__.'/worker.php', $configuration, $role], base_path(),
                    ['APP_ENV' => 'testing', 'CRM_SCHEMA_PROFILE' => 'full'], timeout: 60);
                $process->start();
                $workers[$role] = $process;
            }
            $results = [];
            foreach ($workers as $role => $process) {
                $process->wait();
                if ($process->getExitCode() !== 0) {
                    throw new RuntimeException('Cutover worker '.$role.' failed: '.$process->getErrorOutput());
                }
                $results[$role] = json_decode(file_get_contents($directory.'/'.$role.'.result.json'), true, flags: JSON_THROW_ON_ERROR);
            }
            $path = storage_path('logs/cutover-concurrency.jsonl');
            file_put_contents($path, json_encode(['scenario' => $scenario, 'site_id' => $parameters['site_id'],
                'worker_sha256' => hash_file('sha256', __DIR__.'/worker.php'), 'outcomes' => $results], JSON_THROW_ON_ERROR).PHP_EOL, FILE_APPEND | LOCK_EX);
            chmod($path, 0600);

            return $results;
        } finally {
            foreach ($workers as $process) {
                if ($process->isRunning()) {
                    $process->stop(0.5);
                }
            }
            foreach (glob($directory.'/*') ?: [] as $path) {
                unlink($path);
            }
            rmdir($directory);
        }
    }
}
