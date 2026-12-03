<?php

declare(strict_types=1);

namespace App\Support\Backup;

final class BackupManifest
{
    /**
     * @return array<string,mixed> */
    public static function load(string $directory, string $backupId): array
    {
        $path = BackupPaths::child($directory, 'manifest.json', true);
        $ready = BackupPaths::child($directory, 'READY', true);
        $bytes = BackupPaths::read($path);
        BackupJsonSchema::validate($bytes, dirname(__DIR__, 4).'/scripts/backup/schema/manifest.schema.json');
        if (! hash_equals(trim(BackupPaths::read($ready)), hash('sha256', $bytes))) {
            throw new BackupFailure('BR13', 5, 'Bundle completion checksum does not match its manifest.');
        }
        $manifest = json_decode($bytes, true, 128, JSON_THROW_ON_ERROR);
        BackupConfig::keys($manifest, ['format_version', 'backup_id', 'status', 'created_at', 'quiesced_at', 'snapshot_at', 'completed_at',
            'source', 'application', 'sql', 'canonical_algorithm', 'tables', 'constraints', 'objects', 'files', 'file_totals', 'application_keys', 'services', 'verification']);
        if ($manifest['format_version'] !== 1 || $manifest['backup_id'] !== $backupId || ! ServiceQuiescer::uuid($backupId)
            || $manifest['status'] !== 'READY' || $manifest['canonical_algorithm'] !== DatabaseSnapshot::ALGORITHM) {
            throw new BackupFailure('BR13', 5, 'Unsupported or incomplete backup manifest.');
        }
        BackupConfig::keys($manifest['sql'], ['relative_path', 'bytes', 'sha256', 'client_version', 'server_version', 'options', 'scope_check']);
        if ($manifest['sql']['relative_path'] !== 'database.sql') {
            throw new BackupFailure('BR13', 5, 'SQL artifact path is not canonical.');
        }
        BackupConfig::keys($manifest['application_keys'], ['key_bundle_id', 'cipher', 'key_count', 'key_bundle_sha256']);
        if (! ServiceQuiescer::uuid($manifest['application_keys']['key_bundle_id']) || $manifest['application_keys']['cipher'] !== 'AES-256-CBC') {
            throw new BackupFailure('BR05', 5, 'Unsupported key bundle metadata.');
        }
        if (! is_array($manifest['files']) || ! array_is_list($manifest['files'])) {
            throw new BackupFailure('BR13', 5, 'Files must be a manifest list.');
        }
        $seen = [];
        foreach ($manifest['files'] as $file) {
            BackupConfig::keys($file, ['relative_path', 'attachment_id', 'disk', 'purpose', 'size', 'mime_type', 'sha256', 'owner_user_id', 'site_id', 'bound_source_type', 'bound_source_id']);
            $relative = BackupPaths::relative($file['relative_path']);
            $key = strtolower($relative);
            if (isset($seen[$key]) || $file['disk'] !== 'local' || ! is_int($file['size']) || $file['size'] < 0 || ! preg_match('/\A[a-f0-9]{64}\z/D', $file['sha256'])) {
                throw new BackupFailure('BR13', 5, 'Duplicate, non-local or malformed attachment metadata.');
            }
            $seen[$key] = true;
        }

        return $manifest;
    }

    public static function checksum(string $path, int $bytes, string $sha256): void
    {
        BackupPaths::canonical($path, false);
        BackupPaths::assertPrivate($path);
        if (! preg_match('/\A[a-f0-9]{64}\z/D', $sha256) || BackupPaths::size($path) !== $bytes || ! hash_equals($sha256, BackupPaths::sha($path))) {
            throw new BackupFailure('BR13', 5, 'Artifact byte size or SHA-256 does not match the manifest.');
        }
    }
}
