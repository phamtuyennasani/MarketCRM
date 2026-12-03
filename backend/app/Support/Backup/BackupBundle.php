<?php

declare(strict_types=1);

namespace App\Support\Backup;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Str;
use PDO;
use Symfony\Component\Process\Process;
use Throwable;
use ZipArchive;

final class BackupBundle
{
    private RestoreGuard $guard;

    private DatabaseSnapshot $snapshots;

    private string $runDirectory;

    /** @var list<array<string,mixed>> */
    private array $checks = [];

    public function __construct(private BackupConfig $config)
    {
        $this->guard = new RestoreGuard;
        $this->snapshots = new DatabaseSnapshot;
    }

    /**
     * @return array<string,mixed> */
    public function execute(string $mode, ?string $backupId, bool $retry = false): array
    {
        $started = hrtime(true);
        $startedAt = ServiceQuiescer::now();
        $id = $backupId ?? (string) Str::uuid();
        if (! ServiceQuiescer::uuid($id) || ! in_array($mode, ['preflight', 'backup', 'restore-check', 'verify'], true)) {
            throw new BackupFailure('BR01', 2, 'Unsupported mode or backup UUID.');
        }
        $this->preflight();
        if ($mode === 'preflight') {
            return ['phase' => $mode, 'status' => 'PASS', 'exit_code' => 0, 'started_at' => $startedAt, 'completed_at' => ServiceQuiescer::now(), 'elapsed_ms' => intdiv(hrtime(true) - $started, 1000000), 'checks' => $this->checks];
        }
        $this->runDirectory = BackupPaths::child($this->config->values['paths']['work_parent'], $mode.'-'.$id.'-'.bin2hex(random_bytes(6)));
        BackupPaths::mkdir($this->runDirectory);
        try {
            if ($mode === 'backup') {
                $counts = $this->backup($id);
            } else {
                $counts = $this->restore($id, $mode === 'verify', $retry);
            }
            $result = ['backup_id' => $id, 'phase' => $mode, 'status' => 'PASS', 'exit_code' => 0, 'started_at' => $startedAt,
                'completed_at' => ServiceQuiescer::now(), 'elapsed_ms' => intdiv(hrtime(true) - $started, 1000000), 'counts' => $counts, 'checks' => $this->checks];
        } catch (Throwable $error) {
            $result = ['backup_id' => $id, 'phase' => $mode, 'status' => 'FAILED', 'exit_code' => $error instanceof BackupFailure ? $error->exitCode : 3,
                'started_at' => $startedAt, 'completed_at' => ServiceQuiescer::now(), 'elapsed_ms' => intdiv(hrtime(true) - $started, 1000000),
                ...BackupDiagnostics::failureMetadata($error, $this->runDirectory),
                'checks' => [...$this->checks, ['id' => $error instanceof BackupFailure ? $error->checkId : 'BR13', 'status' => 'FAIL']]];
        }
        $evidence = $id.'-'.$mode.'-'.bin2hex(random_bytes(4)).'.json';
        BackupPaths::writeJson(BackupPaths::child($this->config->values['paths']['evidence_parent'], $evidence), $result);
        $result['evidence_path'] = $evidence;

        return $result;
    }

    public function preflight(): void
    {
        if (! preg_match('/\A8\.4\./', phpversion()) || ! extension_loaded('pdo_mysql') || ! extension_loaded('zip')) {
            throw new BackupFailure('BR01', 2, 'PHP 8.4 with pdo_mysql and zip is required.');
        }
        foreach (['php_binary' => '/\A(?:PHP )?8\.4\./', 'mysql_binary' => '/(?:Ver |Distrib )9\.6\.0\b/', 'mysqldump_binary' => '/(?:Ver |Distrib )9\.6\.0\b/'] as $key => $pattern) {
            $process = new Process([$this->config->values['runtime'][$key], '--version']);
            $process->setTimeout(20);
            $process->run();
            if (! $process->isSuccessful() || ! preg_match($pattern, $process->getOutput())) {
                throw new BackupFailure('BR01', 2, 'Selected runtime/client version does not match the contract.');
            }
        }
        $source = $this->guard->connect($this->config, 'source');
        $target = $this->guard->connect($this->config, 'target');
        $this->guard->distinct($source, $target, $this->config);
        (new ServiceQuiescer($this->config, $this->guard, ''))->status();
        $this->keysFromEnvironment('source', (string) Str::uuid(), (string) Str::uuid());
        $this->fixture();
        $this->checks[] = ['id' => 'BR01', 'status' => 'PASS'];
    }

    /**
     * @return array<string,mixed> */
    private function backup(string $id): array
    {
        $timer = hrtime(true);
        $parent = $this->config->values['paths']['bundle_parent'];
        $stage = BackupPaths::child($parent, '.staging-'.$id);
        $ready = BackupPaths::child($parent, $id);
        if (file_exists($stage) || file_exists($ready)) {
            throw new BackupFailure('BR13', 3, 'Backup UUID already has an artifact; incomplete staging is retained.');
        }
        BackupPaths::mkdir($stage);
        BackupPaths::mkdir($stage.'/files');
        $source = $this->guard->connect($this->config, 'source');
        $identity = $this->guard->identity($source, $this->config, 'source');
        $quiescer = new ServiceQuiescer($this->config, $this->guard, $this->runDirectory);
        $createdAt = ServiceQuiescer::now();
        $services = [];
        $resumed = false;
        try {
            $outage = hrtime(true);
            $services = $quiescer->quiesce();
            $snapshotAt = ServiceQuiescer::now();
            $snapshot = $this->snapshots->capture($source);
            $this->snapshots->integrity($source);
            $this->assertFixtureSource($source, $snapshot);
            $sql = $stage.'/database.sql';
            $options = ['--single-transaction', '--routines', '--events', '--triggers', '--hex-blob', '--set-gtid-purged=OFF', '--no-tablespaces', '--skip-add-locks'];
            $this->client($this->config->values['runtime']['mysqldump_binary'], 'source', [...$options, '--result-file='.$sql, $this->config->values['source']['database']['name']], 'dump', 3);
            BackupPaths::restrict($sql);
            $scope = (new SqlScopeGuard)->check($sql);
            // Detect source mutation despite an incorrectly implemented controller.
            $afterDump = $this->snapshots->capture($source);
            if ($snapshot['tables'] !== $afterDump['tables'] || $snapshot['constraints'] !== $afterDump['constraints']) {
                throw new BackupFailure('BR02', 5, 'Source changed during the guarded snapshot window.');
            }
            [$files, $fileTotals] = $this->copyAttachments($snapshot['attachments'], $this->config->values['source']['private_storage_root'], $stage.'/files');
            $keyId = (string) Str::uuid();
            $keys = $this->keysFromEnvironment('source', $id, $keyId);
            $this->crypto($snapshot['crypto'], $keys);
            $keyParent = $this->config->values['paths']['secret_bundle_parent'];
            $keyTemp = BackupPaths::child($keyParent, '.staging-'.$keyId.'.json');
            $keyPath = BackupPaths::child($keyParent, $keyId.'.json');
            BackupPaths::writeJson($keyTemp, $keys);
            if (! rename($keyTemp, $keyPath)) {
                throw new BackupFailure('BR05', 3, 'Cannot publish private key bundle.');
            }
            $application = $this->application($stage, $snapshot['migrations']);
        } finally {
            $resume = $quiescer->resume();
            $resumed = $resume['status'] === 'PASS';
            $services['resume'] = $resume;
            $services['source_services_resumed'] = $resume['status'];
            $services['outage_ms'] = isset($outage) ? intdiv(hrtime(true) - $outage, 1000000) : 0;
        }
        if (! $resumed) {
            throw new BackupFailure('BR12', 6, 'Source resume did not pass.');
        }
        $this->checks = [...$this->checks, ['id' => 'BR02', 'status' => 'PASS'], ['id' => 'BR03', 'status' => 'PASS'], ['id' => 'BR05', 'status' => 'PASS'], ['id' => 'BR12', 'status' => 'PASS'], ['id' => 'BR13', 'status' => 'PASS']];
        $manifest = ['format_version' => 1, 'backup_id' => $id, 'status' => 'READY', 'created_at' => $createdAt,
            'quiesced_at' => $services['quiesced_at'], 'snapshot_at' => $snapshotAt, 'completed_at' => ServiceQuiescer::now(),
            'source' => ['schema' => $identity['db'], 'server_version' => $identity['server_version'], 'host_identity' => $identity['server_uuid'], 'engine' => 'InnoDB',
                'schema_profile' => $this->config->values['profile'], 'innodb_native_foreign_keys' => $identity['innodb_native_foreign_keys'], 'session_isolation' => 'REPEATABLE-READ', 'time_zone' => $identity['time_zone'],
                'sql_mode' => $identity['sql_mode'], 'charset' => $identity['charset'], 'collation' => $identity['collation']],
            'application' => $application, 'sql' => ['relative_path' => 'database.sql', 'bytes' => BackupPaths::size($sql), 'sha256' => BackupPaths::sha($sql),
                'client_version' => '9.6.0', 'server_version' => $identity['server_version'], 'options' => $options, 'scope_check' => $scope],
            'canonical_algorithm' => $snapshot['canonical_algorithm'], 'tables' => $snapshot['tables'], 'constraints' => $snapshot['constraints'], 'objects' => $snapshot['objects'],
            'files' => $files, 'file_totals' => $fileTotals, 'application_keys' => ['key_bundle_id' => $keyId, 'cipher' => $keys['cipher'],
                'key_count' => 1 + count($keys['app_previous_keys']), 'key_bundle_sha256' => BackupPaths::sha($keyPath)],
            'services' => $services, 'verification' => ['checks' => $this->checks, 'application_restore' => 'NOT_RUN', 'backup_elapsed_ms' => intdiv(hrtime(true) - $timer, 1000000)]];
        BackupPaths::writeJson($stage.'/manifest.json', $manifest);
        BackupPaths::write($stage.'/READY', BackupPaths::sha($stage.'/manifest.json')."\n");
        if (! rename($stage, $ready)) {
            throw new BackupFailure('BR13', 3, 'Cannot atomically publish the complete backup bundle.');
        }

        return ['tables' => count($snapshot['tables']), 'rows' => array_sum(array_column($snapshot['tables'], 'row_count')), 'files' => count($files), 'file_bytes' => $fileTotals['bytes'], 'outage_ms' => $services['outage_ms']];
    }

    /**
     * @return array<string,mixed> */
    private function restore(string $id, bool $verifyOnly, bool $retry): array
    {
        $directory = BackupPaths::canonical(BackupPaths::child($this->config->values['paths']['bundle_parent'], $id));
        $manifest = BackupManifest::load($directory, $id);
        if ($manifest['source']['schema_profile'] !== $this->config->values['profile']) {
            throw new BackupFailure('BR01', 2, 'Bundle schema profile differs from selected restore profile.');
        }
        BackupManifest::checksum($directory.'/database.sql', $manifest['sql']['bytes'], $manifest['sql']['sha256']);
        (new SqlScopeGuard)->check($directory.'/database.sql');
        foreach ($manifest['files'] as $file) {
            BackupManifest::checksum(BackupPaths::child($directory.'/files', $file['relative_path'], true), $file['size'], $file['sha256']);
        }
        $application = $manifest['application'];
        BackupManifest::checksum(BackupPaths::child($directory, 'source.zip', true), $application['source_bundle_bytes'], $application['source_bundle_sha256']);
        if ($this->sourceFingerprint() !== $application['source_fingerprint_sha256']) {
            throw new BackupFailure('BR02', 7, 'Selected application checkout differs from the source artifact; restore the matching source first.');
        }
        $keyPath = BackupPaths::child($this->config->values['paths']['secret_bundle_parent'], $manifest['application_keys']['key_bundle_id'].'.json', true);
        $keyJson = BackupPaths::read($keyPath);
        BackupJsonSchema::validate($keyJson, $this->config->repository.'/scripts/backup/schema/secrets.schema.json', 'BR05');
        $keys = json_decode($keyJson, true, 32, JSON_THROW_ON_ERROR);
        if (! hash_equals($manifest['application_keys']['key_bundle_sha256'], BackupPaths::sha($keyPath))) {
            throw new BackupFailure('BR05', 5, 'Key bundle checksum does not match.');
        }
        BackupPaths::assertPrivate($keyPath);
        BackupConfig::keys($keys, ['format_version', 'key_bundle_id', 'backup_id', 'cipher', 'app_key', 'app_previous_keys']);
        if ($keys !== $this->keysFromEnvironment('target', $id, $manifest['application_keys']['key_bundle_id'])) {
            throw new BackupFailure('BR05', 5, 'Restore environment must retain the exact source key strings and order.');
        }
        $target = $this->guard->connect($this->config, 'target');
        $source = $this->guard->connect($this->config, 'source');
        $this->guard->distinct($source, $target, $this->config);
        $marker = $this->config->values['target']['private_storage_root'].'/.b12-restore-marker.json';
        if (! $verifyOnly) {
            if ($retry) {
                $this->resetOwned($target, $marker, $id);
            }
            $this->guard->emptyTarget($target, $this->config);
            BackupPaths::writeJson($marker, ['backup_id' => $id, 'database' => $this->guard->identity($target, $this->config, 'target'), 'status' => 'RESTORING', 'run_directory' => $this->runDirectory]);
            $input = fopen($directory.'/database.sql', 'rb');
            if ($input === false) {
                throw new BackupFailure('BR13', 4, 'Cannot open verified SQL as binary input.');
            }
            try {
                $this->client($this->config->values['runtime']['mysql_binary'], 'target', ['--database='.$this->config->values['target']['database']['name'], '--binary-mode'], 'import', 4, $input);
            } finally {
                fclose($input);
            }
            foreach ($manifest['files'] as $file) {
                $destination = BackupPaths::child($this->config->values['target']['private_storage_root'], $file['relative_path']);
                BackupPaths::mkdir(dirname($destination));
                $this->copyFile(BackupPaths::child($directory.'/files', $file['relative_path'], true), $destination);
                BackupManifest::checksum($destination, $file['size'], $file['sha256']);
            }
        } else {
            $this->ownedMarker($marker, $id, $target);
        }
        $restored = $this->snapshots->capture($target);
        $expected = $manifest;
        if ($verifyOnly) {
            $saved = json_decode(BackupPaths::read($marker), true, 64, JSON_THROW_ON_ERROR);
            $post = BackupPaths::canonical($saved['run_directory'].'/post-recovery-canonical.json', false);
            if (! BackupPaths::within($post, $this->config->values['paths']['work_parent'])) {
                throw new BackupFailure('BR13', 5, 'Restore marker evidence escapes the approved work root.');
            }
            $expected = json_decode(BackupPaths::read($post), true, 128, JSON_THROW_ON_ERROR);
        }
        $mismatches = [];
        foreach (array_unique([...array_keys($expected['tables']), ...array_keys($restored['tables'])]) as $table) {
            if (($expected['tables'][$table] ?? null) !== ($restored['tables'][$table] ?? null)) {
                $mismatches[] = $table;
            }
        }
        if ($mismatches !== [] || $expected['constraints'] !== $restored['constraints'] || $expected['objects'] !== $restored['objects']) {
            BackupPaths::writeJson($this->runDirectory.'/canonical-mismatches.json', ['tables' => $mismatches, 'constraints_match' => $expected['constraints'] === $restored['constraints'], 'objects_match' => $expected['objects'] === $restored['objects']]);
            throw new BackupFailure('BR02', 5, 'Canonical database comparison failed before application recovery.');
        }
        $integrity = $this->snapshots->integrity($target);
        foreach ($manifest['files'] as $file) {
            BackupManifest::checksum(BackupPaths::child($this->config->values['target']['private_storage_root'], $file['relative_path'], true), $file['size'], $file['sha256']);
        }
        $this->crypto($restored['crypto'], $keys);
        $this->checks = [...$this->checks, ['id' => 'BR02', 'status' => 'PASS'], ['id' => 'BR03', 'status' => 'PASS'], ['id' => 'BR05', 'status' => 'PASS'], ['id' => 'BR13', 'status' => 'PASS']];
        $phases = $verifyOnly ? ['verify'] : ['application', 'recovery'];
        foreach ($phases as $phase) {
            $this->verifyApplication($phase, $id, $directory.'/manifest.json', $keyPath);
        }
        if (! $verifyOnly) {
            $post = $this->snapshots->capture($target);
            BackupPaths::writeJson($this->runDirectory.'/post-recovery-canonical.json', $post);
            // Replace only this owned marker, not a generic storage path.
            $temporary = $marker.'.'.$id.'.tmp';
            BackupPaths::writeJson($temporary, ['backup_id' => $id, 'database' => $this->guard->identity($target, $this->config, 'target'), 'status' => 'VERIFIED', 'run_directory' => $this->runDirectory,
                'proof_sha256' => ['application' => BackupPaths::sha($this->runDirectory.'/application-proof.json'), 'recovery' => BackupPaths::sha($this->runDirectory.'/recovery-proof.json'),
                    'canonical' => BackupPaths::sha($this->runDirectory.'/post-recovery-canonical.json')]]);
            if (! rename($temporary, $marker)) {
                throw new BackupFailure('BR13', 4, 'Cannot publish verified restore ownership marker.');
            }
        }

        return ['tables' => count($restored['tables']), 'rows_before_recovery' => array_sum(array_column($restored['tables'], 'row_count')), 'files' => count($manifest['files']), ...$integrity];
    }

    private function verifyApplication(string $phase, string $id, string $manifest, string $keys): void
    {
        $script = $this->config->repository.'/scripts/backup/verify-application.php';
        if (! is_file($script)) {
            throw new BackupFailure('BR04', 7, 'Application verification adapter is not installed.');
        }
        $context = $this->runDirectory.'/context-'.$phase.'.json';
        $values = ['format_version' => 1, 'backup_id' => $id, 'phase' => $phase, 'config_file' => $this->config->file,
            'manifest_file' => $manifest, 'key_bundle_file' => $keys, 'fixture_manifest' => $this->config->values['proof']['fixture_manifest'],
            'target_env_file' => $this->config->values['target']['env_file'], 'target_private_storage_root' => $this->config->values['target']['private_storage_root'], 'run_directory' => $this->runDirectory];
        if ($phase === 'verify') {
            $marker = json_decode(BackupPaths::read($this->config->values['target']['private_storage_root'].'/.b12-restore-marker.json'), true, 64, JSON_THROW_ON_ERROR);
            $prior = BackupPaths::canonical($marker['run_directory']);
            if (! BackupPaths::within($prior, $this->config->values['paths']['work_parent']) || ($marker['status'] ?? null) !== 'VERIFIED') {
                throw new BackupFailure('BR13', 5, 'Prior restore proof is not an owned verified run.');
            }
            foreach (['application' => 'application-proof.json', 'recovery' => 'recovery-proof.json', 'canonical' => 'post-recovery-canonical.json'] as $key => $file) {
                $path = BackupPaths::child($prior, $file, true);
                if (! hash_equals($marker['proof_sha256'][$key] ?? '', BackupPaths::sha($path))) {
                    throw new BackupFailure('BR13', 5, 'Prior restore proof checksum does not match.');
                }
            }
            $values['prior_run_directory'] = $prior;
        }
        BackupPaths::writeJson($context, $values);
        $stdout = BackupProcess::run([$this->config->values['runtime']['php_binary'], $script, '--context', $context], $this->config->repository, $this->runDirectory.'/verification-'.$phase.'.log', 5, timeout: 1200);
        $result = json_decode($stdout, true, 64, JSON_THROW_ON_ERROR);
        $required = $phase === 'application' ? ['BR04', 'BR06', 'BR07', 'BR08', 'BR09'] : ($phase === 'recovery' ? ['BR10', 'BR11', 'BR12'] : ['BR04', 'BR06', 'BR07', 'BR08', 'BR09', 'BR10', 'BR11', 'BR12']);
        BackupConfig::keys($result, ['status', 'checks', 'counts']);
        $seen = [];
        foreach ($result['checks'] as $check) {
            BackupConfig::keys($check, ['id', 'status', 'counts']);
            if (! in_array($check['id'], $required, true) || ! in_array($check['status'], ['PASS', 'FAIL', 'NOT_RUN'], true) || ! is_array($check['counts'])) {
                throw new BackupFailure('BR04', 5, 'Application verifier returned an invalid check result.');
            }
            foreach ($check['counts'] as $key => $count) {
                if (! preg_match('/\A[a-z][a-z0-9_]{0,63}\z/D', $key) || ! is_int($count) || $count < 0) {
                    throw new BackupFailure('BR04', 5, 'Verifier counters are not safe metadata.');
                }
            }
            if ($check['status'] !== 'PASS') {
                throw new BackupFailure($check['id'], $check['status'] === 'NOT_RUN' ? 7 : 5, 'Required application restore proof did not pass.');
            }
            $seen[] = $check['id'];
            $this->checks[] = $check;
        }
        if ($result['status'] !== 'PASS' || array_diff($required, $seen) !== []) {
            throw new BackupFailure('BR04', 7, 'Application restore proof is incomplete.');
        }
        BackupPaths::writeJson($this->runDirectory.'/'.$phase.'-proof.json', $result);
    }

    /**
     * @param  list<array<string,mixed>>  $attachments
     * @return array{0:list<array<string,mixed>>,1:array<string,int>}
     */
    private function copyAttachments(array $attachments, string $source, string $destination): array
    {
        $files = [];
        $seen = [];
        $bytes = 0;
        foreach ($attachments as $attachment) {
            $relative = BackupPaths::relative($attachment['path']);
            $key = strtolower($relative);
            if ($attachment['disk'] !== 'local' || isset($seen[$key])) {
                throw new BackupFailure('BR03', 5, 'Attachment paths must be local, unique and portable.');
            }
            $seen[$key] = true;
            $from = BackupPaths::child($source, $relative, true);
            if (BackupPaths::size($from) !== (int) $attachment['size']) {
                throw new BackupFailure('BR03', 5, 'An attachment is missing or differs from its database size.');
            }
            $to = BackupPaths::child($destination, $relative);
            BackupPaths::mkdir(dirname($to));
            $sha = BackupPaths::sha($from);
            $this->copyFile($from, $to);
            BackupManifest::checksum($to, (int) $attachment['size'], $sha);
            if (! hash_equals($sha, BackupPaths::sha($from))) {
                throw new BackupFailure('BR03', 5, 'An attachment changed during copy.');
            }
            $files[] = ['relative_path' => $relative, 'attachment_id' => $attachment['id'], 'disk' => 'local', 'purpose' => $attachment['purpose'],
                'size' => (int) $attachment['size'], 'mime_type' => $attachment['mime_type'], 'sha256' => $sha, 'owner_user_id' => $attachment['owner_user_id'],
                'site_id' => $attachment['site_id'], 'bound_source_type' => $attachment['bound_source_type'], 'bound_source_id' => $attachment['bound_source_id']];
            $bytes += (int) $attachment['size'];
        }
        $extra = 0;
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            BackupPaths::canonical($file->getPathname(), ! $file->isFile());
            if ($file->isFile() && ! isset($seen[strtolower(substr(str_replace('\\', '/', $file->getPathname()), strlen($source) + 1))])) {
                $extra++;
            }
        }

        return [$files, ['referenced' => count($attachments), 'count' => count($files), 'copied' => count($files), 'bytes' => $bytes, 'missing' => 0, 'extra' => $extra]];
    }

    private function copyFile(string $from, string $to): void
    {
        $input = fopen($from, 'rb');
        $output = fopen($to, 'xb');
        if ($input === false || $output === false) {
            if (is_resource($input)) {
                fclose($input);
            }
            throw new BackupFailure('BR03', 3, 'Cannot open guarded attachment copy streams.');
        }
        try {
            BackupPaths::restrict($to);
            if (stream_copy_to_stream($input, $output) !== BackupPaths::size($from) || ! fflush($output) || ! fsync($output)) {
                throw new BackupFailure('BR03', 3, 'Attachment copy did not flush completely.');
            }
        } finally {
            fclose($input);
            fclose($output);
        }
    }

    /**
     * @param list<string> $options
     * @param resource|null $input */
    private function client(string $binary, string $side, array $options, string $label, int $exitCode, mixed $input = null): void
    {
        $env = $this->config->environment($side);
        $cnf = $this->runDirectory.'/client-'.$label.'-'.bin2hex(random_bytes(4)).'.cnf';
        $escape = static fn (string $value): string => '"'.str_replace(['\\', '"', "\n", "\r", "\t"], ['\\\\', '\\"', '\\n', '\\r', '\\t'], $value).'"';
        BackupPaths::write($cnf, "[client]\n".implode("\n", array_map(fn ($key, $value): string => $key.'='.$escape($value),
            ['host', 'port', 'user', 'password'], [$env['DB_HOST'], $env['DB_PORT'], $env['DB_USERNAME'], $env['DB_PASSWORD']]))."\ndefault-character-set=utf8mb4\nprotocol=TCP\n");
        try {
            $this->guard->identity($this->guard->connect($this->config, $side), $this->config, $side);
            // Exclusive defaults + no login paths prevent ~/.my.cnf or a login
            // profile from silently replacing the guarded non-admin account.
            BackupProcess::run([$binary, '--defaults-file='.$cnf, '--no-login-paths', ...$options], $this->config->repository, $this->runDirectory.'/'.$label.'.log', $exitCode, $input,
                ['MYSQL_PWD' => false, 'MYSQL_HOST' => false, 'MYSQL_TCP_PORT' => false, 'MYSQL_UNIX_PORT' => false, 'MYSQL_TEST_LOGIN_FILE' => false]);
        } finally {
            if (is_file($cnf)) {
                unlink($cnf);
            }
        }
    }

    /**
     * @return array{format_version:int,key_bundle_id:string,backup_id:string,cipher:string,app_key:string,app_previous_keys:list<string>} */
    private function keysFromEnvironment(string $side, string $backupId, string $keyId): array
    {
        $env = $this->config->environment($side);
        $key = $env['APP_KEY'] ?? '';
        $previous = array_values(array_filter(explode(',', $env['APP_PREVIOUS_KEYS'] ?? ''), fn ($v): bool => $v !== ''));
        foreach ([$key, ...$previous] as $value) {
            $decoded = str_starts_with($value, 'base64:') ? base64_decode(substr($value, 7), true) : $value;
            if (! is_string($decoded) || ! Encrypter::supported($decoded, 'AES-256-CBC')) {
                throw new BackupFailure('BR05', 5, 'An application key cannot decrypt the configured cipher.');
            }
        }
        if (count($previous) !== count(array_unique($previous))) {
            throw new BackupFailure('BR05', 5, 'Previous application keys contain duplicates.');
        }

        return ['format_version' => 1, 'key_bundle_id' => $keyId, 'backup_id' => $backupId, 'cipher' => 'AES-256-CBC', 'app_key' => $key, 'app_previous_keys' => $previous];
    }

    /**
     * @param list<array<string,mixed>> $rows
     * @param array<string,mixed> $keys */
    private function crypto(array $rows, array $keys): void
    {
        if ($rows === []) {
            throw new BackupFailure('BR05', 7, 'Encrypted fixture data is required.');
        }
        $decode = static function (string $key): string {
            $decoded = str_starts_with($key, 'base64:') ? base64_decode(substr($key, 7), true) : $key;
            if (! is_string($decoded) || ! Encrypter::supported($decoded, 'AES-256-CBC')) {
                throw new BackupFailure('BR05', 5, 'Key bundle contains an invalid encryption key.');
            }

            return $decoded;
        };
        $encrypter = new Encrypter($decode($keys['app_key']), $keys['cipher']);
        $encrypter->previousKeys(array_map($decode, $keys['app_previous_keys']));
        $fixture = $this->fixture();
        $found = false;
        foreach ($rows as $row) {
            try {
                $plaintext = $encrypter->decryptString($row['fid']);
                $hash = hash('sha256', $plaintext);
                if (! hash_equals($row['fid_hash'], $hash)) {
                    throw new \RuntimeException;
                }
                if ($row['id'] === $fixture['crypto']['installation_id']) {
                    $found = hash_equals($fixture['crypto']['fid_hash'], $hash);
                }
            } catch (Throwable) {
                throw new BackupFailure('BR05', 5, 'Encrypted data did not decrypt to the expected hash.');
            }
            unset($plaintext);
            try {
                (new Encrypter(random_bytes(32), $keys['cipher']))->decryptString($row['fid']);
                throw new BackupFailure('BR05', 5, 'Wrong-key negative crypto check unexpectedly succeeded.');
            } catch (DecryptException) {
                // A wrong key must be rejected, not replaced by key generation.
            }
        }
        if (! $found) {
            throw new BackupFailure('BR05', 5, 'Expected encrypted installation proof is absent.');
        }
    }

    /**
     * @return array<string,mixed> */
    private function fixture(): array
    {
        $fixture = json_decode(BackupPaths::read($this->config->values['proof']['fixture_manifest']), true, 128, JSON_THROW_ON_ERROR);
        if (($fixture['format_version'] ?? null) !== 1 || ($fixture['kind'] ?? null) !== 'B12_APPLICATION_FIXTURE'
            || count(array_unique(array_values($fixture['site_ids'] ?? []))) < 2 || count($fixture['actors'] ?? []) < 2 || ! isset($fixture['crypto']['installation_id'], $fixture['crypto']['fid_hash'])) {
            throw new BackupFailure('BR04', 7, 'The required two-site/two-actor/encrypted fixture manifest is incomplete.');
        }

        return $fixture;
    }

    /**
     * @param array<string,mixed> $snapshot */
    private function assertFixtureSource(PDO $source, array $snapshot): void
    {
        $purposes = array_count_values(array_column($snapshot['attachments'], 'purpose'));
        foreach ($this->config->values['proof']['require_attachment_purposes'] as $purpose) {
            if (($purposes[$purpose] ?? 0) === 0) {
                throw new BackupFailure('BR03', 7, 'A required attachment purpose has no actual fixture row.');
            }
        }
        if (count(array_filter($snapshot['attachments'], fn ($row): bool => $row['bound_source_id'] === null)) === 0
            || count(array_filter($snapshot['attachments'], fn ($row): bool => $row['bound_source_id'] !== null)) === 0) {
            throw new BackupFailure('BR03', 7, 'Both bound and unbound private attachments are required.');
        }
        $fixture = $this->fixture();
        foreach (['sites' => array_values($fixture['site_ids']), 'users' => array_column($fixture['actors'], 'id')] as $table => $ids) {
            foreach ($ids as $id) {
                $query = $source->prepare('SELECT COUNT(*) FROM '.RestoreGuard::identifier($table).' WHERE id=?');
                $query->execute([$id]);
                if ((int) $query->fetchColumn() !== 1) {
                    throw new BackupFailure('BR04', 7, 'An expected fixture identity is absent from the source.');
                }
            }
        }
    }

    /**
     * @param list<array<string,mixed>> $migrations
     * @return array<string,mixed> */
    private function application(string $stage, array $migrations): array
    {
        $files = $this->sourceFiles();
        $zip = new ZipArchive;
        if ($zip->open($stage.'/source.zip', ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
            throw new BackupFailure('BR02', 3, 'Cannot create reproducible source artifact.');
        }
        $fingerprint = $this->sourceFingerprint($files);
        try {
            foreach ($files as $file) {
                $path = $this->sourceFile($file);
                if (! $zip->addFile($path, $file) || ! $zip->setMtimeName($file, 315532800)) {
                    throw new BackupFailure('BR02', 3, 'Cannot capture a required source artifact file.');
                }
            }
        } finally {
            $zip->close();
        }
        BackupPaths::restrict($stage.'/source.zip');
        if ($fingerprint !== $this->sourceFingerprint()) {
            throw new BackupFailure('BR02', 5, 'Application source changed while making its source artifact.');
        }
        $revision = $this->git(['rev-parse', 'HEAD']);
        $diff = $this->git(['diff', '--binary', 'HEAD']);

        return ['git_revision' => trim($revision), 'dirty_diff_sha256' => $diff === '' ? null : hash('sha256', $diff),
            'source_bundle_sha256' => BackupPaths::sha($stage.'/source.zip'), 'source_bundle_bytes' => BackupPaths::size($stage.'/source.zip'), 'source_fingerprint_sha256' => $fingerprint,
            'composer_lock_sha256' => BackupPaths::sha($this->config->repository.'/backend/composer.lock'),
            'package_lock_sha256' => BackupPaths::sha($this->config->repository.'/backend/package-lock.json'), 'php_version' => PHP_VERSION, 'migrations' => $migrations];
    }

    /**
     * @return list<string> */
    private function sourceFiles(): array
    {
        $files = array_values(array_filter(explode("\0", $this->git(['ls-files', '-z', '--cached', '--others', '--exclude-standard'])), static function ($file): bool {
            return $file !== '' && ! preg_match('~(?:^|/)(?:\.env(?:\.[^/]*)?|\.runtime|\.git|vendor|node_modules|storage|backups|keys)(?:/|$)|\.(?:sql|env|key|pem|p12|pfx|cnf)(?:\.[^/]*)?\z~i', $file);
        }));
        $files = array_values(array_unique($files));
        sort($files, SORT_STRING);
        foreach ($files as $file) {
            BackupPaths::relative($file);
        }
        BackupPaths::assertNoReparsePaths(array_map(fn ($file): string => $this->config->repository.'/'.$file, $files));

        return $files;
    }

    /**
     * @param list<string>|null $files */
    private function sourceFingerprint(?array $files = null): string
    {
        $digests = [];
        foreach ($files ?? $this->sourceFiles() as $file) {
            $digests[$file] = BackupPaths::sha($this->sourceFile($file));
        }

        return DatabaseSnapshot::hash($digests);
    }

    private function sourceFile(string $relative): string
    {
        $path = $this->config->repository.'/'.BackupPaths::relative($relative);
        $real = realpath($path);
        if ($real === false || ! is_file($real) || ! BackupPaths::within($real, $this->config->repository)) {
            throw new BackupFailure('BR02', 5, 'Source inventory path changed or escaped the checkout.');
        }
        $cursor = $path;
        while (BackupPaths::within($cursor, $this->config->repository)) {
            if (is_link($cursor)) {
                throw new BackupFailure('BR02', 5, 'Source inventory gained a symlink after the batch check.');
            }
            $next = dirname($cursor);
            if ($next === $cursor) {
                break;
            }
            $cursor = $next;
        }

        return $real;
    }

    /**
     * @param list<string> $argv */
    private function git(array $argv): string
    {
        $process = new Process(['git', ...$argv], $this->config->repository);
        $process->setTimeout(60);
        $process->run();
        if (! $process->isSuccessful()) {
            throw new BackupFailure('BR02', 2, 'Cannot identify the exact source checkout.');
        }

        return $process->getOutput();
    }

    /**
     * @return array<string,mixed> */
    private function ownedMarker(string $marker, string $id, PDO $target): array
    {
        BackupPaths::canonical($marker, false);
        BackupPaths::assertPrivate($marker);
        $data = json_decode(BackupPaths::read($marker), true, 64, JSON_THROW_ON_ERROR);
        $actual = $this->guard->identity($target, $this->config, 'target');
        if (($data['backup_id'] ?? null) !== $id || ($data['database']['db'] ?? null) !== $actual['db'] || ($data['database']['server_uuid'] ?? null) !== $actual['server_uuid']
            || ($data['database']['account'] ?? null) !== $actual['account']) {
            throw new BackupFailure('BR01', 2, 'Restore marker belongs to a different run or database.');
        }

        return $data;
    }

    private function resetOwned(PDO $target, string $marker, string $id): void
    {
        if ($this->config->values['guards']['allow_reset_owned_target'] !== true) {
            throw new BackupFailure('BR01', 2, 'Owned-target retry cleanup is not enabled in private config.');
        }
        $this->ownedMarker($marker, $id, $target);
        $target->exec('SET SESSION FOREIGN_KEY_CHECKS=0');
        try {
            $tables = DatabaseSnapshot::query($target, 'SELECT TABLE_NAME,TABLE_TYPE FROM information_schema.tables WHERE table_schema=DATABASE() ORDER BY TABLE_NAME')->fetchAll(PDO::FETCH_ASSOC);
            foreach ($tables as $table) {
                $this->guard->identity($target, $this->config, 'target', allowScopedForeignKeyChecksDisabled: true);
                $target->exec(($table['TABLE_TYPE'] === 'VIEW' ? 'DROP VIEW ' : 'DROP TABLE ').RestoreGuard::identifier($table['TABLE_NAME']));
            }
        } finally {
            $target->exec('SET SESSION FOREIGN_KEY_CHECKS=1');
            if ((int) DatabaseSnapshot::query($target, 'SELECT @@FOREIGN_KEY_CHECKS')->fetchColumn() !== 1) {
                throw new BackupFailure('BR01', 2, 'Foreign key checking was not restored.');
            }
            $this->guard->identity($target, $this->config, 'target');
        }
        $root = $this->config->values['target']['private_storage_root'];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iterator as $entry) {
            $real = BackupPaths::canonical($entry->getPathname(), $entry->isDir());
            if (! BackupPaths::within($real, $root) || $real === $root) {
                throw new BackupFailure('BR01', 2, 'Owned target cleanup escaped the exact storage root.');
            }
            if ($entry->isDir() ? ! rmdir($real) : ! unlink($real)) {
                throw new BackupFailure('BR01', 4, 'Owned restore cleanup could not complete.');
            }
        }
    }
}
