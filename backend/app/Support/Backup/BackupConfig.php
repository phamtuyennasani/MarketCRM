<?php

declare(strict_types=1);

namespace App\Support\Backup;

use Dotenv\Dotenv;

final readonly class BackupConfig
{
    /**
     * @param array<string,mixed> $values */
    public function __construct(public array $values, public string $file, public string $repository) {}

    public static function load(string $file): self
    {
        $file = BackupPaths::canonical($file, false);
        BackupPaths::assertPrivate($file);
        $json = BackupPaths::read($file);
        BackupJsonSchema::validate($json, dirname(__DIR__, 4).'/scripts/backup/schema/config.schema.json', 'BR01', 2);
        $data = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        // v1 bundles retain the fixed "full" tag for format compatibility.
        // It is no longer a configurable database variant.
        if (isset($data['profile']) && $data['profile'] !== 'full') {
            throw new BackupFailure('BR01', 2, 'Only the complete application schema is supported.');
        }
        unset($data['profile']);
        self::keys($data, ['format_version', 'runtime', 'source', 'target', 'paths', 'guards', 'services', 'proof']);
        if ($data['format_version'] !== 1) {
            throw new BackupFailure('BR01', 2, 'Unsupported backup configuration version.');
        }
        self::keys($data['runtime'], ['php_binary', 'mysql_binary', 'mysqldump_binary', 'expected_mysql_version']);
        if ($data['runtime']['expected_mysql_version'] !== '9.6.0') {
            throw new BackupFailure('BR01', 2, 'MySQL 9.6.0 is required.');
        }
        foreach (['php_binary', 'mysql_binary', 'mysqldump_binary'] as $key) {
            $data['runtime'][$key] = BackupPaths::canonical(self::text($data['runtime'][$key]), false);
        }
        foreach (['source', 'target'] as $side) {
            self::keys($data[$side], $side === 'source' ? ['purpose', 'env_file', 'database', 'private_storage_root'] : ['env_file', 'database', 'private_storage_root', 'loopback_base_url']);
            self::keys($data[$side]['database'], ['host', 'port', 'name', 'account']);
            $db = $data[$side]['database'];
            if (! in_array($db['host'], ['127.0.0.1', 'localhost', '::1'], true) || ! is_int($db['port']) || $db['port'] < 1 || $db['port'] > 65535
                || ! preg_match('/\A[a-zA-Z][a-zA-Z0-9_]{0,63}\z/D', self::text($db['name'])) || ! preg_match('/\A[A-Za-z0-9_]{1,32}@(127\.0\.0\.1|localhost|::1)\z/D', self::text($db['account']))) {
                throw new BackupFailure('BR01', 2, 'Database identity is not an approved local identity.');
            }
            $data[$side]['env_file'] = BackupPaths::canonical(self::text($data[$side]['env_file']), false);
            BackupPaths::assertPrivate($data[$side]['env_file']);
            $data[$side]['private_storage_root'] = BackupPaths::canonical(self::text($data[$side]['private_storage_root']));
            BackupPaths::assertPrivate($data[$side]['private_storage_root']);
        }
        if (! in_array($data['source']['purpose'], ['isolated_fixture', 'application'], true)
            || ! preg_match('~\Ahttp://(?:127\.0\.0\.1|localhost|\[::1\]):[0-9]{1,5}\z~D', self::text($data['target']['loopback_base_url']))) {
            throw new BackupFailure('BR01', 2, 'Source purpose or restore loopback URL is invalid.');
        }
        $url = parse_url($data['target']['loopback_base_url']);
        if ($url === false || ! isset($url['port']) || $url['port'] < 1) {
            throw new BackupFailure('BR01', 2, 'Restore loopback URL port is outside 1–65535.');
        }
        self::keys($data['paths'], ['bundle_parent', 'work_parent', 'secret_bundle_parent', 'evidence_parent']);
        foreach ($data['paths'] as $key => $path) {
            $data['paths'][$key] = BackupPaths::canonical(self::text($path));
            BackupPaths::assertPrivate($data['paths'][$key]);
        }
        self::keys($data['guards'], ['allowed_source_databases', 'allowed_target_databases', 'denied_target_databases', 'allow_reset_owned_target', 'require_empty_target', 'require_no_symlinks']);
        foreach (['allowed_source_databases', 'allowed_target_databases', 'denied_target_databases'] as $key) {
            self::stringList($data['guards'][$key]);
        }
        if (! is_bool($data['guards']['allow_reset_owned_target']) || $data['guards']['require_empty_target'] !== true || $data['guards']['require_no_symlinks'] !== true) {
            throw new BackupFailure('BR01', 2, 'Required restore guards cannot be disabled.');
        }
        $denied = array_unique([...$data['guards']['denied_target_databases'], 'marketcrm_dev', 'marketcrm_test', 'marketcrm_browser_test', 'marketcrm_cc_test', 'mysql', 'sys', 'performance_schema', 'information_schema']);
        if (! in_array($data['source']['database']['name'], $data['guards']['allowed_source_databases'], true)
            || ! in_array($data['target']['database']['name'], $data['guards']['allowed_target_databases'], true)
            || in_array($data['target']['database']['name'], $denied, true)) {
            throw new BackupFailure('BR01', 2, 'Source/target allowlist rejected the selected schema.');
        }
        $data['guards']['denied_target_databases'] = array_values($denied);
        self::keys($data['services'], ['adapter', 'state_file', 'drain_timeout_seconds', 'restore_network', 'push_gateway']);
        if ($data['services']['adapter'] !== 'owned_local_processes' || $data['services']['restore_network'] !== 'loopback_only' || $data['services']['push_gateway'] !== 'disabled'
            || ! is_int($data['services']['drain_timeout_seconds']) || $data['services']['drain_timeout_seconds'] < 1 || $data['services']['drain_timeout_seconds'] > 600) {
            throw new BackupFailure('BR01', 2, 'Unsupported service isolation or drain timeout.');
        }
        $data['services']['state_file'] = BackupPaths::canonical(self::text($data['services']['state_file']), false);
        BackupPaths::assertPrivate($data['services']['state_file']);
        self::keys($data['proof'], ['fixture_manifest', 'require_attachment_purposes', 'require_encrypted_fid', 'require_two_sites', 'require_two_actors']);
        self::stringList($data['proof']['require_attachment_purposes']);
        if (array_diff(['PRODUCT_IMAGE', 'GOODS_RECEIPT_IMAGE', 'WASTE_IMAGE', 'STOCK_COUNT_IMAGE', 'STOCK_CONDITION_IMAGE', 'SALE_RETURN_IMAGE'], $data['proof']['require_attachment_purposes']) !== []) {
            throw new BackupFailure('BR03', 2, 'All six attachment purposes are required for the local restore exercise.');
        }
        foreach (['require_encrypted_fid', 'require_two_sites', 'require_two_actors'] as $key) {
            if ($data['proof'][$key] !== true) {
                throw new BackupFailure('BR01', 2, 'Required fixture evidence cannot be disabled.');
            }
        }
        $data['proof']['fixture_manifest'] = BackupPaths::canonical(self::text($data['proof']['fixture_manifest']), false);
        BackupPaths::assertPrivate($data['proof']['fixture_manifest']);
        $repo = BackupPaths::canonical(dirname(__DIR__, 4));
        $roots = [...array_values($data['paths']), $data['source']['private_storage_root'], $data['target']['private_storage_root']];
        foreach ($roots as $index => $root) {
            foreach (array_slice($roots, $index + 1) as $other) {
                if (BackupPaths::within($root, $other) || BackupPaths::within($other, $root)) {
                    throw new BackupFailure('BR01', 2, 'Storage/work/bundle/secret roots must be disjoint.');
                }
            }
            if (BackupPaths::within($root, $repo) && ! BackupPaths::within($root, $repo.'/.runtime')) {
                throw new BackupFailure('BR01', 2, 'Private backup roots inside the checkout must be under ignored .runtime.');
            }
        }

        return new self($data, $file, $repo);
    }

    /**
     * @return array<string,string> */
    public function environment(string $side): array
    {
        $env = Dotenv::parse(BackupPaths::read($this->values[$side]['env_file']));
        $db = $this->values[$side]['database'];
        foreach (['DB_HOST' => $db['host'], 'DB_PORT' => (string) $db['port'], 'DB_DATABASE' => $db['name'], 'DB_USERNAME' => explode('@', $db['account'])[0]] as $key => $value) {
            if (($env[$key] ?? null) !== $value) {
                throw new BackupFailure('BR01', 2, 'Private environment and selected database identity differ.');
            }
        }
        if (! isset($env['DB_PASSWORD']) || ($env['DB_CONNECTION'] ?? 'mysql') !== 'mysql' || ! empty($env['DB_URL']) || ! empty($env['DB_SOCKET'])) {
            throw new BackupFailure('BR01', 2, 'Explicit private MySQL credentials are required.');
        }
        if ($side === 'target') {
            foreach (['APP_ENV' => 'testing', 'APP_URL' => $this->values['target']['loopback_base_url'], 'MAIL_MAILER' => 'log', 'FILESYSTEM_DISK' => 'local', 'QUEUE_CONNECTION' => 'database'] as $key => $expected) {
                if (($env[$key] ?? null) !== $expected) {
                    throw new BackupFailure('BR01', 2, 'Restore environment is not isolated for testing.');
                }
            }
            foreach (['APP_CONFIG_CACHE', 'APP_SERVICES_CACHE', 'APP_PACKAGES_CACHE', 'APP_EVENTS_CACHE', 'APP_ROUTES_CACHE', 'LARAVEL_STORAGE_PATH'] as $key) {
                if (empty($env[$key])) {
                    throw new BackupFailure('BR01', 2, 'Restore runtime/cache paths must be explicitly private.');
                }
                $parent = file_exists($env[$key]) ? $env[$key] : dirname($env[$key]);
                $real = BackupPaths::canonical($parent, is_dir($parent));
                if (BackupPaths::within($real, $this->repository.'/backend') || ! BackupPaths::within($real, dirname($this->values['target']['env_file']))) {
                    throw new BackupFailure('BR01', 2, 'Restore cache/log paths must be under its private environment directory.');
                }
            }
            if (($env['PUSH_GATEWAY'] ?? 'disabled') !== 'disabled' || ($env['SESSION_DRIVER'] ?? '') !== 'array' || ($env['CACHE_STORE'] ?? '') !== 'array') {
                throw new BackupFailure('BR01', 2, 'Restore network/session/cache isolation is required.');
            }
        }

        return $env;
    }

    /**
     * @param list<string> $keys */
    public static function keys(mixed $value, array $keys): void
    {
        if (! is_array($value) || array_is_list($value) || array_diff(array_keys($value), $keys) !== [] || array_diff($keys, array_keys($value)) !== []) {
            throw new BackupFailure('BR01', 2, 'JSON object has missing or unsupported fields.');
        }
    }

    public static function text(mixed $value): string
    {
        if (! is_string($value) || $value === '' || str_contains($value, "\0")) {
            throw new BackupFailure('BR01', 2, 'A non-empty string is required.');
        }

        return $value;
    }

    public static function stringList(mixed $value): void
    {
        if (! is_array($value) || ! array_is_list($value) || $value === [] || count($value) !== count(array_unique($value, SORT_STRING))) {
            throw new BackupFailure('BR01', 2, 'A unique non-empty string list is required.');
        }
        foreach ($value as $entry) {
            self::text($entry);
        }
    }
}
