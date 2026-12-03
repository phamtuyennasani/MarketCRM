<?php

namespace Tests\Concurrency\Payments\Cash;

use App\Support\Database\TestDatabaseGuard;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Symfony\Component\Process\Process;

final class CashProcessHarness
{
    /** @param array<string,mixed> $parameters
     * @return array<string,mixed>
     */
    public function run(string $scenario, array $parameters): array
    {
        app(TestDatabaseGuard::class)->assertSafe();
        if (config('crm.schema_profile') !== 'full' || DB::transactionLevel() !== 0) {
            throw new RuntimeException('Cash races require a guarded full schema and committed fixtures.');
        }
        $directory = storage_path('framework/testing/cash-race-'.bin2hex(random_bytes(12)));
        if (! is_dir(dirname($directory)) && ! mkdir(dirname($directory), 0700, true)) {
            throw new RuntimeException('Cannot prepare private cash race parent.');
        }
        if (! mkdir($directory, 0700)) {
            throw new RuntimeException('Cannot prepare private cash race directory.');
        }
        $processes = [];
        $success = false;
        try {
            if (PHP_OS_FAMILY === 'Windows') {
                $acl = new Process(['powershell.exe', '-NoProfile', '-NonInteractive', '-ExecutionPolicy', 'Bypass', '-File',
                    dirname(base_path()).'/scripts/backup/private-acl.ps1', '-LiteralPath', $directory, '-Mode', 'Apply']);
                $acl->mustRun();
            }
            $path = $directory.'/configuration.json';
            file_put_contents($path, json_encode(['scenario' => $scenario, 'parameters' => $parameters,
                'connection' => DB::connection()->getConfig(), 'test_databases' => config('crm.test_databases'), 'test_hosts' => config('crm.test_hosts')], JSON_THROW_ON_ERROR));
            chmod($path, 0600);
            foreach (['a', 'b'] as $role) {
                $process = new Process([PHP_BINARY, __DIR__.'/worker.php', $path, $role], base_path(), ['APP_ENV' => 'testing', 'CRM_SCHEMA_PROFILE' => 'full'], timeout: 45);
                $process->start();
                $processes[$role] = $process;
            }
            $results = [];
            foreach ($processes as $role => $process) {
                $process->wait();
                if ($process->getExitCode() !== 0) {
                    file_put_contents($directory.'/'.$role.'.stderr.log', $process->getErrorOutput());
                    throw new RuntimeException('Cash worker '.$role.' failed; retained private diagnostics in '.basename($directory).'.');
                }
                $results[$role] = json_decode(file_get_contents($directory.'/'.$role.'.result.json'), true, flags: JSON_THROW_ON_ERROR);
            }

            $proof = ['scenario' => $scenario, 'site_id' => $parameters['site_id'], 'source_id' => $parameters['source_id'],
                'request_site_fk' => 'request_results_site_id_foreign', 'foreign_key_checks' => (int) DB::selectOne('SELECT @@SESSION.foreign_key_checks AS value')->value,
                'worker_sha256' => hash_file('sha256', __DIR__.'/worker.php'), 'outcomes' => $results];
            $proofPath = storage_path('logs/cash-race-'.$scenario.'-'.bin2hex(random_bytes(6)).'.json');
            file_put_contents($proofPath, json_encode($proof, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
            chmod($proofPath, 0600);
            $success = true;

            return $results;
        } finally {
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop(1);
                }
            }
            if (is_file($directory.'/configuration.json')) {
                unlink($directory.'/configuration.json');
            }
            if ($success) {
                foreach (glob($directory.'/*') ?: [] as $path) {
                    unlink($path);
                }
                rmdir($directory);
            }
        }
    }
}
