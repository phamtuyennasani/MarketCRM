<?php

namespace Tests\Support\Notifications;

use App\Support\Database\TestDatabaseGuard;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Symfony\Component\Process\Process;

final class NotificationProcessHarness
{
    public function run(string $scenario, array $parameters, array $expectedExits = []): array
    {
        app(TestDatabaseGuard::class)->assertSafe();
        if (DB::transactionLevel() !== 0) {
            throw new RuntimeException('Notification concurrency fixtures must be committed.');
        }
        $directory = sys_get_temp_dir().'/marketcrm-notifications-'.bin2hex(random_bytes(12));
        mkdir($directory, 0700);
        $processes = [];
        try {
            $path = $directory.'/configuration.json';
            file_put_contents($path, json_encode(['scenario' => $scenario, 'parameters' => $parameters,
                'profile' => config('crm.schema_profile'), 'connection' => DB::connection()->getConfig(),
                'test_databases' => config('crm.test_databases'), 'test_hosts' => config('crm.test_hosts')], JSON_THROW_ON_ERROR));
            chmod($path, 0600);
            foreach (['a', 'b'] as $role) {
                $process = new Process([PHP_BINARY, __DIR__.'/worker.php', $path, $role], base_path(), ['APP_ENV' => 'testing', 'CRM_SCHEMA_PROFILE' => config('crm.schema_profile')], timeout: 30);
                $process->start();
                $processes[$role] = $process;
            }
            $results = [];
            foreach ($processes as $role => $process) {
                $process->wait();
                if ($process->getExitCode() !== ($expectedExits[$role] ?? 0)) {
                    throw new RuntimeException('Notification worker '.$role.' failed: '.$process->getErrorOutput());
                }
                $resultPath = $directory.'/'.$role.'.result.json';
                if (($expectedExits[$role] ?? 0) === 0 && ! is_file($resultPath)) {
                    throw new RuntimeException('Notification worker omitted its result: '.$role);
                }
                $eventsPath = $directory.'/'.$role.'.events.jsonl';
                $results[$role] = ['result' => is_file($resultPath) ? json_decode(file_get_contents($resultPath), true, flags: JSON_THROW_ON_ERROR) : null,
                    'events' => is_file($eventsPath) ? array_map(fn ($line) => json_decode($line, true, flags: JSON_THROW_ON_ERROR), file($eventsPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES)) : [],
                    'exit_code' => $process->getExitCode()];
            }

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
