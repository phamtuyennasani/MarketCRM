<?php

declare(strict_types=1);

namespace App\Support\Backup;

/** Derive a native-FK import without changing the immutable mysqldump artifact. */
final class NativeRestorePlan
{
    /** @return array{algorithm:string,raw:array{bytes:int,sha256:string},structure:array{path:string,bytes:int,sha256:string},foreign_keys:array{path:string,bytes:int,sha256:string},checks:array<string,array<string,string>>,tables:int,foreign_key_count:int,removed_toggles:int} */
    public function build(string $raw, string $directory): array
    {
        (new SqlScopeGuard)->check($raw);
        $body = [];
        $foreign = [];
        $checks = [];
        $tables = [];
        $removed = 0;
        foreach ($this->statements(BackupPaths::read($raw)) as $statement) {
            if (preg_match('~\A\s*/\*![0-9]+ SET (?:@OLD_(FOREIGN_KEY_CHECKS|UNIQUE_CHECKS)=@@\1, \1=0|(FOREIGN_KEY_CHECKS|UNIQUE_CHECKS)=@OLD_\2) \*/\s*;\s*\z~D', $statement)) {
                $removed++;

                continue;
            }
            if (preg_match('~(?:\A|\n)CREATE TABLE `([A-Za-z_][A-Za-z0-9_]*)` \((.*)\) ENGINE=([^;]+);\s*\z~sD', $statement, $match, PREG_OFFSET_CAPTURE)) {
                $table = $match[1][0];
                if (isset($tables[$table])) {
                    throw new BackupFailure('BR13', 4, 'Duplicate table in native restore plan.');
                }
                $tables[$table] = true;
                $clauses = $this->clauses($match[2][0]);
                $kept = [];
                foreach ($clauses as $clause) {
                    $trimmed = trim($clause);
                    if (preg_match('/\ACONSTRAINT `([A-Za-z_][A-Za-z0-9_]*)` FOREIGN KEY /D', $trimmed)) {
                        $foreign[] = 'ALTER TABLE '.RestoreGuard::identifier($table).' ADD '.$trimmed.';';
                    } else {
                        $kept[] = $clause;
                        if (preg_match('/\ACONSTRAINT `([A-Za-z_][A-Za-z0-9_]*)` CHECK /D', $trimmed, $check)) {
                            $checks[$table][$check[1]] = $trimmed;
                        }
                    }
                }
                $statement = substr_replace($statement, implode(',', $kept), $match[2][1], strlen($match[2][0]));
            } elseif (preg_match('~\A\s*(?:/\*![0-9]+\s*)?SET\b.*\b(?:FOREIGN_KEY_CHECKS|UNIQUE_CHECKS)\b~is', $statement)) {
                throw new BackupFailure('BR13', 4, 'Unrecognized check toggle in native restore plan.');
            }
            $body[] = $statement;
        }
        if ($tables === [] || $foreign === [] || $removed !== 4) {
            throw new BackupFailure('BR13', 4, 'Unsupported mysqldump native restore structure.');
        }
        $probe = "SELECT @@foreign_key_checks AS backup_native_fk_checks;\n";
        $structure = $directory.'/native-structure-data.sql';
        $foreignPath = $directory.'/native-foreign-keys.sql';
        BackupPaths::write($structure, $probe.implode("\n", $body)."\n".$probe);
        BackupPaths::write($foreignPath, $probe.implode("\n", $foreign)."\n".$probe);
        (new SqlScopeGuard)->check($structure);
        (new SqlScopeGuard)->check($foreignPath);

        return ['algorithm' => 'mysql96-native-two-pass-exact-check-v1', 'raw' => $this->artifact($raw),
            'structure' => ['path' => $structure, ...$this->artifact($structure)], 'foreign_keys' => ['path' => $foreignPath, ...$this->artifact($foreignPath)],
            'checks' => $checks, 'tables' => count($tables), 'foreign_key_count' => count($foreign), 'removed_toggles' => $removed];
    }

    /** @return list<string> */
    private function statements(string $sql): array
    {
        return $this->split($sql, ';', true);
    }

    /** @return list<string> */
    private function clauses(string $sql): array
    {
        return $this->split($sql, ',', false);
    }

    /** Quotes/comments are preserved byte-for-byte; delimiters inside values never become commands.
     * @return list<string>
     */
    private function split(string $sql, string $delimiter, bool $statement): array
    {
        $parts = [];
        $start = 0;
        $quote = null;
        $comment = null;
        $depth = 0;
        $length = strlen($sql);
        for ($i = 0; $i < $length; $i++) {
            $char = $sql[$i];
            $next = $sql[$i + 1] ?? '';
            if ($comment === 'line') {
                if ($char === "\n") {
                    $comment = null;
                }

                continue;
            }
            if ($comment === 'block') {
                if ($char === '*' && $next === '/') {
                    $comment = null;
                    $i++;
                }

                continue;
            }
            if ($quote !== null) {
                if ($char === '\\') {
                    $i++;
                } elseif ($char === $quote) {
                    if ($next === $quote) {
                        $i++;
                    } else {
                        $quote = null;
                    }
                }

                continue;
            }
            if ($char === '/' && $next === '*') {
                $comment = 'block';
                $i++;
            } elseif ($char === '#' || ($char === '-' && $next === '-' && ctype_space($sql[$i + 2] ?? ' '))) {
                $comment = 'line';
            } elseif (in_array($char, ["'", '"', '`'], true)) {
                $quote = $char;
            } elseif (! $statement && $char === '(') {
                $depth++;
            } elseif (! $statement && $char === ')') {
                $depth--;
            } elseif ($char === $delimiter && $depth === 0) {
                $parts[] = substr($sql, $start, $i - $start + ($statement ? 1 : 0));
                $start = $i + 1;
            }
        }
        $tail = substr($sql, $start);
        if ($quote !== null || $comment === 'block' || $depth !== 0 || ($statement && trim(preg_replace('~(?:/\*.*?\*/|--[^\n]*|\#[^\n]*)~s', '', $tail) ?? '') !== '')) {
            throw new BackupFailure('BR13', 4, 'Incomplete native restore statement.');
        }
        if (! $statement || trim($tail) !== '') {
            $parts[] = $tail;
        }

        return $parts;
    }

    /** @return array{bytes:int,sha256:string} */
    private function artifact(string $path): array
    {
        return ['bytes' => BackupPaths::size($path), 'sha256' => BackupPaths::sha($path)];
    }
}
