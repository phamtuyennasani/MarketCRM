<?php

declare(strict_types=1);

use App\Support\Backup\BackupConfig;
use App\Support\Backup\FullFixtureManifest;
use Tests\Support\Backup\ApplicationVerifier;
use Tests\Support\Backup\FixtureManifest;
use Tests\Support\Backup\FullFinancialProof;
use Tests\Support\Backup\FullIsolatedApplication;
use Tests\Support\Backup\IsolatedApplication;

require dirname(__DIR__, 2).'/backend/vendor/autoload.php';

try {
    $arguments = array_slice($argv, 1);
    if (count($arguments) < 2 || $arguments[0] !== '--context'
        || (count($arguments) > 2 && ! in_array($arguments[2], ['--worker-once', '--scheduler-once'], true)) || count($arguments) > 3) {
        throw new RuntimeException('Invalid B12 verifier arguments.');
    }
    $contextFile = realpath($arguments[1]);
    if ($contextFile === false) {
        throw new RuntimeException('Missing B12 verifier context.');
    }
    $context = ApplicationVerifier::json($contextFile);
    $required = ['format_version', 'backup_id', 'phase', 'config_file', 'manifest_file', 'key_bundle_file', 'fixture_manifest',
        'target_env_file', 'target_private_storage_root', 'run_directory'];
    if (array_diff($required, array_keys($context)) !== [] || array_diff(array_keys($context), [...$required, 'prior_run_directory']) !== []
        || $context['format_version'] !== 1 || ! in_array($context['phase'], ['application', 'recovery', 'verify'], true)
        || preg_match('/\A[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}\z/Di', $context['backup_id']) !== 1
        || ! is_dir($context['run_directory']) || ! is_dir($context['target_private_storage_root'])) {
        throw new RuntimeException('Invalid B12 verifier context shape.');
    }
    if (count($arguments) === 3 && $context['phase'] !== 'recovery') {
        throw new RuntimeException('B12 child recovery is forbidden outside the recovery phase.');
    }
    $config = ApplicationVerifier::json($context['config_file']);
    if (realpath($config['target']['env_file']) !== realpath($context['target_env_file'])
        || realpath($config['target']['private_storage_root']) !== realpath($context['target_private_storage_root'])) {
        throw new RuntimeException('B12 verifier context differs from the owned target.');
    }
    $manifest = ApplicationVerifier::json($context['manifest_file']);
    $keys = ApplicationVerifier::json($context['key_bundle_file']);
    if (($manifest['backup_id'] ?? null) !== $context['backup_id'] || ($keys['backup_id'] ?? null) !== $context['backup_id']) {
        throw new RuntimeException('B12 verifier bundle identity differs.');
    }
    $descriptor = ApplicationVerifier::json($context['fixture_manifest']);
    $financial = null;
    if (($config['profile'] ?? null) === 'full') {
        $descriptor = FullFixtureManifest::validate($descriptor);
        $fixture = FixtureManifest::validate($descriptor['warehouse']);
        FullIsolatedApplication::boot(BackupConfig::load($context['config_file']), 'target');
        $financial = new FullFinancialProof($descriptor);
    } else {
        $fixture = FixtureManifest::validate($descriptor);
        IsolatedApplication::bootOwned(BackupConfig::load($context['config_file']), 'target');
    }
    $context['_context_file'] = $contextFile;
    $verifier = new ApplicationVerifier($context, $fixture, $financial);
    if (count($arguments) === 3) {
        $verifier->authorizeChildRecovery();
    }
    $result = count($arguments) === 3 ? ApplicationVerifier::runChild($arguments[2] === '--worker-once' ? 'worker' : 'scheduler') : $verifier->run();
    echo json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES).PHP_EOL;
    exit($result['status'] === 'PASS' ? 0 : 5);
} catch (Throwable $error) {
    // Private diagnostics never reach the machine-readable stdout contract.
    if (isset($context['run_directory']) && is_dir($context['run_directory'])) {
        file_put_contents($context['run_directory'].'/verifier-failure.private.log', $error::class.' '.$error->getMessage().PHP_EOL.$error->getTraceAsString().PHP_EOL, FILE_APPEND | LOCK_EX);
    }
    echo json_encode(['status' => 'FAIL', 'checks' => [], 'counts' => ['errors' => 1]], JSON_THROW_ON_ERROR).PHP_EOL;
    exit(5);
}
