<?php

namespace Tests\Concurrency\Payments\Opening;

use App\Support\Clock\Clock;
use App\Support\Database\TestDatabaseGuard;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Symfony\Component\Process\Process;

final class OpeningProcessHarness
{
    /**
     * @param  array<string,mixed>  $parameters
     * @return array<string,mixed>
     */
    public function run(array $parameters): array
    {
        app(TestDatabaseGuard::class)->assertSafe();
        if (config('crm.schema_profile') !== 'full' || DB::transactionLevel() !== 0) {
            throw new RuntimeException('Financial races require full-profile committed fixtures.');
        }
        $directory = sys_get_temp_dir().'/marketcrm-opening-'.bin2hex(random_bytes(12));
        if (! mkdir($directory, 0700)) {
            throw new RuntimeException('Cannot create private concurrency directory.');
        }
        $processes = [];
        try {
            $configuration = $directory.'/configuration.json';
            file_put_contents($configuration, json_encode(['parameters' => $parameters,
                'clock_now' => app(Clock::class)->now()->format('Y-m-d\TH:i:s.uP'), 'connection' => DB::connection()->getConfig(),
                'report_connection' => config('database.connections.mysql_report'), 'payments_enabled' => config('payments.enabled'),
                'test_databases' => config('crm.test_databases'), 'test_hosts' => config('crm.test_hosts')], JSON_THROW_ON_ERROR));
            chmod($configuration, 0600);
            foreach (['a', 'b'] as $role) {
                $process = new Process([PHP_BINARY, __DIR__.'/worker.php', $configuration, $role], base_path(),
                    ['APP_ENV' => 'testing', 'CRM_SCHEMA_PROFILE' => 'full'], timeout: 90);
                $process->start();
                $processes[$role] = $process;
            }
            $outcomes = [];
            foreach ($processes as $role => $process) {
                $process->wait();
                if ($process->getExitCode() !== 0) {
                    throw new RuntimeException('Opening worker '.$role.' failed: '.$process->getErrorOutput());
                }
                $outcomes[$role] = json_decode(file_get_contents($directory.'/'.$role.'.result.json'), true, flags: JSON_THROW_ON_ERROR);
            }
            file_put_contents(storage_path('logs/opening-concurrency.jsonl'), json_encode(['workers' => $outcomes], JSON_THROW_ON_ERROR).PHP_EOL, FILE_APPEND | LOCK_EX);

            return $outcomes;
        } finally {
            foreach ($processes as $process) {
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
