<?php

namespace App\Support\Database;

use Illuminate\Database\ConnectionInterface;
use LogicException;

/**
 * Read-only preflight; deliberately not installed on application connections.
 * MySQL 9.6 changed the default FK implementation; native mode avoids the
 * nullable covering-index failure reported at bugs.mysql.com/bug.php?id=121438.
 */
final class MySqlNativeForeignKeys
{
    public const string FIX_HINT = 'Start the MySQL 9.6.0 server with innodb_native_foreign_keys=ON and restart it through its owner; this preflight never changes or restarts a server.';

    /** @return array{server_version:string,native_foreign_keys:?bool,foreign_key_checks:bool} */
    public function inspect(ConnectionInterface $connection): array
    {
        $session = $connection->selectOne('SELECT VERSION() AS server_version, @@SESSION.foreign_key_checks AS foreign_key_checks');
        // SHOW returns no row on older versions, instead of raising unknown-variable SQL.
        $native = $connection->selectOne("SHOW GLOBAL VARIABLES LIKE 'innodb_native_foreign_keys'");

        return ['server_version' => (string) $session->server_version,
            'native_foreign_keys' => $native === null ? null : $this->enabled($native->Value),
            'foreign_key_checks' => $this->enabled($session->foreign_key_checks)];
    }

    /** @param array{server_version:string,native_foreign_keys:?bool,foreign_key_checks:bool} $settings */
    public function assertSafe(array $settings): void
    {
        if (! preg_match('/\A9\.6\.0(?:$|[-+])/', $settings['server_version'])) {
            throw new LogicException('Database preflight requires the pinned MySQL 9.6.0 server.');
        }
        if ($settings['native_foreign_keys'] !== true) {
            throw new LogicException('Unsafe MySQL foreign-key mode: innodb_native_foreign_keys must be ON. '.self::FIX_HINT);
        }
        if (! $settings['foreign_key_checks']) {
            throw new LogicException('Unsafe MySQL session: FOREIGN_KEY_CHECKS must be 1 before tests or release checks.');
        }
    }

    private function enabled(mixed $value): bool
    {
        return in_array($value, [true, 1, '1', 'ON', 'on', 'TRUE', 'true'], true);
    }
}
