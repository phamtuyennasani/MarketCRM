<?php

declare(strict_types=1);

namespace Tests\Concurrency\Payments\Upgrade;

use App\Support\Clock\Clock;
use App\Support\Database\TestDatabaseGuard;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Symfony\Component\Process\Process;

final class PublicOpeningProcessHarness
{
    /** @param array<string,mixed> $parameters
     * @return array<string,array<string,mixed>>
     */
    public function run(string $scenario, array $parameters): array
    {
        app(TestDatabaseGuard::class)->assertSafe();
        if (config('crm.schema_profile') !== 'full' || DB::transactionLevel() !== 0) {
            throw new RuntimeException('Public opening races need committed fixtures on the isolated full database.');
        }
        $directory = storage_path('framework/testing/b19-public-opening-'.bin2hex(random_bytes(12)));
        if (! is_dir(dirname($directory)) && ! mkdir(dirname($directory), 0700, true)) {
            throw new RuntimeException('Cannot create private public-opening parent.');
        }
        if (! mkdir($directory, 0700)) {
            throw new RuntimeException('Cannot create private public-opening directory.');
        }
        if (PHP_OS_FAMILY === 'Windows') {
            (new Process(['powershell.exe', '-NoProfile', '-NonInteractive', '-ExecutionPolicy', 'Bypass', '-File',
                dirname(base_path()).'/scripts/backup/private-acl.ps1', '-LiteralPath', $directory, '-Mode', 'Apply']))->mustRun();
        }
        $configuration = $directory.'/configuration.json';
        file_put_contents($configuration, json_encode(['scenario' => $scenario, 'parameters' => $parameters,
            'connection' => DB::connection()->getConfig(), 'report_connection' => DB::connection('mysql_report')->getConfig(),
            'test_databases' => config('crm.test_databases'), 'test_hosts' => config('crm.test_hosts'),
            'clock_now' => app(Clock::class)->now()->format('Y-m-d\TH:i:s.u\Z')], JSON_THROW_ON_ERROR));
        chmod($configuration, 0600);
        $processes = [];
        try {
            foreach (['a', 'b'] as $role) {
                $process = new Process([PHP_BINARY, __DIR__.'/public-opening-worker.php', $configuration, $role], base_path(),
                    ['APP_ENV' => 'testing', 'CRM_SCHEMA_PROFILE' => 'full'], timeout: 90);
                $process->start();
                $processes[$role] = $process;
            }
            $results = [];
            foreach ($processes as $role => $process) {
                $process->wait();
                if ($process->getExitCode() !== 0) {
                    file_put_contents($directory.'/'.$role.'.stderr.log', $process->getErrorOutput());
                    throw new RuntimeException('Public opening worker failed; private diagnostics retained in '.basename($directory).'.');
                }
                $body = file_get_contents($directory.'/'.$role.'.result.json');
                if ($body === false) {
                    throw new RuntimeException('Public opening worker did not write its result.');
                }
                $decoded = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
                if (! is_array($decoded)) {
                    throw new RuntimeException('Public opening worker result must be an object.');
                }
                $results[$role] = $decoded;
            }
            $proof = ['scenario' => $scenario, 'worker_sha256' => hash_file('sha256', __DIR__.'/public-opening-worker.php'),
                'outcomes' => $results, 'foreign_key_checks' => (int) DB::selectOne('SELECT @@SESSION.foreign_key_checks AS value')->value];
            $path = storage_path('logs/b19-public-opening-'.$scenario.'-'.bin2hex(random_bytes(8)).'.json');
            file_put_contents($path, json_encode($proof, JSON_THROW_ON_ERROR));
            chmod($path, 0600);

            return $results;
        } finally {
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop(1);
                }
            }
            unlink($configuration);
        }
    }
}
