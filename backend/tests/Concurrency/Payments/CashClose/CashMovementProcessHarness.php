<?php

declare(strict_types=1);

namespace Tests\Concurrency\Payments\CashClose;

use App\Support\Clock\Clock;
use App\Support\Database\TestDatabaseGuard;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Symfony\Component\Process\Process;

final class CashMovementProcessHarness
{
    /** @param array<string,mixed> $parameters @return array<string,mixed> */
    public function run(string $scenario, array $parameters): array
    {
        app(TestDatabaseGuard::class)->assertSafe();
        if (config('crm.schema_profile') !== 'full' || DB::transactionLevel() !== 0) {
            throw new RuntimeException('Cash movement races require a guarded full schema and committed fixtures.');
        }
        $directory = storage_path('framework/testing/cash-movement-race-'.bin2hex(random_bytes(12)));
        if ((! is_dir(dirname($directory)) && ! mkdir(dirname($directory), 0700, true)) || ! mkdir($directory, 0700)) {
            throw new RuntimeException('Cannot create private cash-movement race directory.');
        }
        $processes = [];
        try {
            if (PHP_OS_FAMILY === 'Windows') {
                (new Process(['powershell.exe', '-NoProfile', '-NonInteractive', '-ExecutionPolicy', 'Bypass', '-File',
                    dirname(base_path()).'/scripts/backup/private-acl.ps1', '-LiteralPath', $directory, '-Mode', 'Apply']))->mustRun();
            }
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
                $processes[$role] = $process;
            }
            $results = [];
            foreach ($processes as $role => $process) {
                $process->wait();
                if ($process->getExitCode() !== 0) {
                    // Worker errors deliberately omit SQL bindings, tokens and credentials.
                    throw new RuntimeException('Cash movement worker '.$role.' failed: '.$process->getErrorOutput());
                }
                $results[$role] = json_decode(file_get_contents($directory.'/'.$role.'.result.json'), true, flags: JSON_THROW_ON_ERROR);
            }
            $proof = ['scenario' => $scenario, 'site_id' => $parameters['site_id'], 'shift_id' => $parameters['shift_id'],
                'account_id' => $parameters['account_id'], 'worker_sha256' => hash_file('sha256', __DIR__.'/worker.php'), 'outcomes' => $results];
            $proofPath = storage_path('logs/cash-movement-concurrency.jsonl');
            file_put_contents($proofPath, json_encode($proof, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES).PHP_EOL, FILE_APPEND | LOCK_EX);
            chmod($proofPath, 0600);

            return $results;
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
