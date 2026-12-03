<?php

declare(strict_types=1);

use App\Support\Backup\BackupConfig;
use App\Support\Backup\BackupPaths;
use App\Support\Backup\DatabaseSnapshot;
use App\Support\Backup\RestoreGuard;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\Backup\FullFixtureBuilder;
use Tests\Support\Backup\FullIsolatedApplication;

require dirname(__DIR__, 2).'/backend/vendor/autoload.php';

try {
    if (count($argv) !== 3 || $argv[1] !== '--config') {
        throw new RuntimeException('Use full-fixture.php --config /absolute/private/config.json.');
    }
    $config = BackupConfig::load($argv[2]);
    if ($config->values['source']['purpose'] !== 'isolated_fixture' || $config->values['profile'] !== 'full') {
        throw new RuntimeException('Full fixture creation is forbidden for application sources.');
    }
    FullIsolatedApplication::boot($config, 'source');
    $pdo = DB::connection()->getPdo();
    (new RestoreGuard)->identity($pdo, $config, 'source');
    if ((int) DatabaseSnapshot::query($pdo, 'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()')->fetchColumn() !== 0) {
        throw new RuntimeException('Full fixture requires an empty owned source; no reset is provided.');
    }
    if (Artisan::call('migrate', ['--force' => true]) !== 0) {
        throw new RuntimeException('Full fixture migration failed.');
    }
    $fixture = (new FullFixtureBuilder)->build($config);
    $fixturePath = $config->values['proof']['fixture_manifest'];
    $temporary = $fixturePath.'.new-'.bin2hex(random_bytes(8));
    BackupPaths::write($temporary, json_encode($fixture, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE).PHP_EOL);
    if (! rename($temporary, $fixturePath)) {
        throw new RuntimeException('Cannot publish the complete private fixture manifest.');
    }
    $snapshot = new DatabaseSnapshot;
    $canonical = $snapshot->capture($pdo);
    $integrity = $snapshot->integrity($pdo);
    BackupPaths::write($config->values['paths']['evidence_parent'].'/full-fixture-canonical.json', json_encode($canonical, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL);
    echo json_encode(['status' => 'PASS', 'profile' => 'full', 'tables' => count($canonical['tables']), 'foreign_key_checks' => 1, 'fixture_id' => $fixture['fixture_id'], 'integrity' => $integrity], JSON_THROW_ON_ERROR).PHP_EOL;
    exit(0);
} catch (Throwable $error) {
    if (isset($config)) {
        BackupPaths::write($config->values['paths']['evidence_parent'].'/full-fixture-failure.private.log', $error::class.' '.$error->getMessage().PHP_EOL.$error->getTraceAsString());
    }
    echo json_encode(['status' => 'FAIL', 'error' => 'FULL_FIXTURE_FAILED', 'details' => 'Private diagnostics only.'], JSON_THROW_ON_ERROR).PHP_EOL;
    exit(5);
}
