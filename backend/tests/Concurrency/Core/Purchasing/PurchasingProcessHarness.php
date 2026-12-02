<?php

namespace Tests\Concurrency\Core\Purchasing;

use App\Support\Clock\Clock;
use App\Support\Database\TestDatabaseGuard;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Symfony\Component\Process\Process;

final class PurchasingProcessHarness
{
    /** @param array<string, mixed> $parameters @return array<string, mixed> */
    public function run(string $scenario, array $parameters): array
    {
        app(TestDatabaseGuard::class)->assertSafe();
        $profile = config('crm.schema_profile');
        if (DB::transactionLevel() !== 0 || ! in_array($profile, ['core', 'full'], true)) {
            throw new RuntimeException('Purchasing races require committed MySQL fixtures and a valid schema profile.');
        }
        $directory = sys_get_temp_dir().'/marketcrm-purchasing-'.bin2hex(random_bytes(12));
        if (! mkdir($directory, 0700)) {
            throw new RuntimeException('Cannot create purchasing concurrency directory.');
        }
        $processes = [];
        try {
            $configuration = $directory.'/configuration.json';
            file_put_contents($configuration, json_encode(['scenario' => $scenario, 'parameters' => $parameters, 'schema_profile' => $profile,
                'clock_now' => app(Clock::class)->now()->format('Y-m-d\TH:i:s.uP'), 'connection' => DB::connection()->getConfig(),
                'test_databases' => config('crm.test_databases'), 'test_hosts' => config('crm.test_hosts')], JSON_THROW_ON_ERROR));
            chmod($configuration, 0600);
            foreach (['a', 'b'] as $role) {
                $process = new Process([PHP_BINARY, __DIR__.'/worker.php', $configuration, $role], base_path(),
                    ['APP_ENV' => 'testing', 'CRM_SCHEMA_PROFILE' => $profile], timeout: 30);
                $process->start();
                $processes[$role] = $process;
            }
            $results = [];
            foreach ($processes as $role => $process) {
                $process->wait();
                if ($process->getExitCode() !== 0) {
                    throw new RuntimeException('Purchasing worker '.$role.' failed: '.$process->getErrorOutput());
                }
                $results[$role] = json_decode(file_get_contents($directory.'/'.$role.'.result.json'), true, flags: JSON_THROW_ON_ERROR);
            }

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
