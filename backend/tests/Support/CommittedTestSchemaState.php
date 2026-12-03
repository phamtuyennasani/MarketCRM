<?php

declare(strict_types=1);

namespace Tests\Support;

use LogicException;

/** One cache per PHPUnit process, shared by every fixture class/trait consumer. */
final class CommittedTestSchemaState
{
    /** @var array<string,array{profile:string,generation:int,ready:bool,tables:list<string>}> */
    private static array $schemas = [];

    public static function needsRebuild(string $identity, string $profile, bool $laravelMigrated): bool
    {
        self::validate($identity, $profile);
        if (! isset(self::$schemas[$identity])) {
            self::$schemas[$identity] = ['profile' => $profile, 'generation' => 1, 'ready' => false, 'tables' => []];
        } elseif (self::$schemas[$identity]['profile'] !== $profile) {
            self::$schemas[$identity] = ['profile' => $profile, 'generation' => self::$schemas[$identity]['generation'] + 1, 'ready' => false, 'tables' => []];
        } elseif (! $laravelMigrated && self::$schemas[$identity]['ready']) {
            self::invalidate($identity);
        }

        return ! self::$schemas[$identity]['ready'] || ! $laravelMigrated;
    }

    /** @param list<string> $tables */
    public static function markReady(string $identity, string $profile, array $tables, ?int $expectedGeneration = null): void
    {
        self::validate($identity, $profile);
        self::needsRebuild($identity, $profile, true);
        $generation = self::$schemas[$identity]['generation'];
        if ($expectedGeneration !== null && $generation !== $expectedGeneration) {
            throw new LogicException('Schema was invalidated during migration; refusing to publish stale table inventory.');
        }
        if (! array_is_list($tables) || count($tables) !== count(array_unique($tables)) || ! in_array('migrations', $tables, true) || ! in_array('calendar_locks', $tables, true)) {
            throw new LogicException('Committed schema inventory must be unique and include migrations/calendar_locks.');
        }
        foreach ($tables as $table) {
            if (! preg_match('/\A[A-Za-z_][A-Za-z0-9_]{0,63}\z/D', $table)) {
                throw new LogicException('Unsafe table identifier in committed schema inventory.');
            }
        }
        sort($tables, SORT_STRING);
        self::$schemas[$identity] = ['profile' => $profile, 'generation' => $generation, 'ready' => true, 'tables' => $tables];
    }

    /** @return list<string> */
    public static function tables(string $identity, string $profile): array
    {
        self::validate($identity, $profile);
        if (! isset(self::$schemas[$identity]) || ! self::$schemas[$identity]['ready'] || self::$schemas[$identity]['profile'] !== $profile) {
            throw new LogicException('No valid committed schema inventory exists for this physical database/profile.');
        }

        return self::$schemas[$identity]['tables'];
    }

    public static function generation(string $identity): int
    {
        return self::$schemas[$identity]['generation'] ?? 0;
    }

    public static function invalidate(?string $identity = null): void
    {
        foreach ($identity === null ? array_keys(self::$schemas) : [$identity] as $key) {
            if (isset(self::$schemas[$key])) {
                self::$schemas[$key]['ready'] = false;
                self::$schemas[$key]['tables'] = [];
                self::$schemas[$key]['generation']++;
            }
        }
    }

    private static function validate(string $identity, string $profile): void
    {
        if (! preg_match('/\A[a-f0-9]{64}\z/D', $identity) || ! in_array($profile, ['core', 'full'], true)) {
            throw new LogicException('Committed schema state requires the physical sandbox lease key and core/full profile.');
        }
    }
}
