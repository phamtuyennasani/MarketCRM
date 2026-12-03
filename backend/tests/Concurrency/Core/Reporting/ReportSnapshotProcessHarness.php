<?php

namespace Tests\Concurrency\Core\Reporting;

use App\Support\Clock\Clock;
use App\Support\Database\TestDatabaseGuard;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Symfony\Component\Process\Process;

final class ReportSnapshotProcessHarness
{
    /** @param array<string,mixed> $parameters
     * @return array<string,mixed>
     */
    public function run(array $parameters): array
    {
        app(TestDatabaseGuard::class)->assertSafe();
        if (DB::transactionLevel() !== 0) {
            throw new RuntimeException('Report snapshot races require committed fixtures.');
        }
        $directory = sys_get_temp_dir().'/marketcrm-report-snapshot-'.bin2hex(random_bytes(12));
        if (! mkdir($directory, 0700)) {
            throw new RuntimeException('Cannot create private report race directory.');
        }
        $processes = [];
        try {
            $path = $directory.'/configuration.json';
            file_put_contents($path, json_encode(['parameters' => $parameters, 'schema_profile' => config('crm.schema_profile'),
                'connection' => DB::connection()->getConfig(), 'report_connection' => config('database.connections.mysql_report'),
                'test_databases' => config('crm.test_databases'), 'test_hosts' => config('crm.test_hosts'),
                'clock_now' => app(Clock::class)->now()->format('Y-m-d\TH:i:s.uP')], JSON_THROW_ON_ERROR));
            chmod($path, 0600);
            foreach (['reader', 'writer'] as $role) {
                $process = new Process([PHP_BINARY, __DIR__.'/report-snapshot-worker.php', $path, $role], base_path(),
                    ['APP_ENV' => 'testing', 'CRM_SCHEMA_PROFILE' => config('crm.schema_profile')], timeout: 120);
                $process->start();
                $processes[$role] = $process;
            }
            $results = [];
            foreach ($processes as $role => $process) {
                $process->wait();
                if ($process->getExitCode() !== 0) {
                    throw new RuntimeException('Report snapshot worker '.$role.' failed: '.$process->getErrorOutput());
                }
                $results[$role] = json_decode(file_get_contents($directory.'/'.$role.'.result.json'), true, flags: JSON_THROW_ON_ERROR);
            }
            file_put_contents(storage_path('logs/report-snapshot-concurrency.jsonl'), json_encode([
                'scenario' => $parameters['scenario'], 'schema_profile' => config('crm.schema_profile'), 'workers' => $results,
            ], JSON_THROW_ON_ERROR).PHP_EOL, FILE_APPEND | LOCK_EX);

            return $results;
        } finally {
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop(0.5);
                }
            }
            foreach (glob($directory.'/*') ?: [] as $file) {
                unlink($file);
            }
            rmdir($directory);
        }
    }
}
