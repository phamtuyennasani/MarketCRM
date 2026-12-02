<?php

namespace Tests\Support\InventoryAttachments;

use App\Support\Database\TestDatabaseGuard;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Symfony\Component\Process\Process;

final class ClaimHarness
{
    /**
     * Each worker boots Laravel independently and uses a committed MySQL fixture.
     * Only the lost-response scenario is allowed to exit without a result file.
     */
    public function run(string $scenario, string $runId, array $parameters, array $expectedExitCodes = []): array
    {
        app(TestDatabaseGuard::class)->assertSafe();
        $profile = config('crm.schema_profile');
        if (DB::transactionLevel() !== 0 || ! in_array($profile, ['core', 'full'], true)) {
            throw new RuntimeException('Concurrency tests require a valid schema profile and committed fixtures.');
        }

        $directory = sys_get_temp_dir().'/marketcrm-image-claims-'.bin2hex(random_bytes(12));
        if (! mkdir($directory, 0700)) {
            throw new RuntimeException('Cannot create isolated concurrency directory.');
        }

        $processes = [];
        try {
            $configuration = $directory.'/configuration.json';
            file_put_contents($configuration, json_encode([
                'scenario' => $scenario,
                'run_id' => $runId,
                'parameters' => $parameters,
                'schema_profile' => $profile,
                'connection' => DB::connection()->getConfig(),
                'test_databases' => config('crm.test_databases'),
                'test_hosts' => config('crm.test_hosts'),
            ], JSON_THROW_ON_ERROR));
            chmod($configuration, 0600);

            foreach (['a', 'b'] as $role) {
                $process = new Process(
                    [PHP_BINARY, __DIR__.'/worker.php', $configuration, $role],
                    base_path(),
                    ['APP_ENV' => 'testing', 'CRM_SCHEMA_PROFILE' => $profile],
                    timeout: 25,
                );
                $process->start();
                $processes[$role] = $process;
            }

            $results = [];
            foreach ($processes as $role => $process) {
                $process->wait();
                $expectedExit = $expectedExitCodes[$role] ?? 0;
                if ($process->getExitCode() !== $expectedExit) {
                    throw new RuntimeException(sprintf(
                        'Worker %s exited %s, expected %s: %s',
                        $role, $process->getExitCode(), $expectedExit, $process->getErrorOutput(),
                    ));
                }
                $resultPath = $directory.'/'.$role.'.result.json';
                if ($expectedExit === 0 && ! is_file($resultPath)) {
                    throw new RuntimeException("Worker {$role} finished without a result.");
                }
                $eventsPath = $directory.'/'.$role.'.events.jsonl';
                $events = is_file($eventsPath) ? array_map(
                    fn (string $line) => json_decode($line, true, flags: JSON_THROW_ON_ERROR),
                    file($eventsPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES),
                ) : [];
                $results[$role] = [
                    'exit_code' => $process->getExitCode(),
                    'result' => is_file($resultPath) ? json_decode(file_get_contents($resultPath), true, flags: JSON_THROW_ON_ERROR) : null,
                    'events' => $events,
                ];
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
