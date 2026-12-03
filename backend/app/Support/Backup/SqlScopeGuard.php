<?php

declare(strict_types=1);

namespace App\Support\Backup;

/** Lex SQL without interpreting quoted row bytes as commands. */
final class SqlScopeGuard
{
    /**
     * @return array{status:string,statements:int,scanner:string} */
    public function check(string $path): array
    {
        $file = fopen($path, 'rb');
        if ($file === false) {
            throw new BackupFailure('BR13', 5, 'SQL artifact is missing.');
        }
        $state = 'sql';
        $quote = '';
        $escape = false;
        $word = '';
        $last = [];
        $statements = 0;
        $executableComment = false;
        $pending = '';
        $push = function (string $token) use (&$last, &$statements): void {
            if ($token === ';') {
                $statements++;
                $last = [];

                return;
            }
            $last[] = strtoupper($token);
            $last = array_slice($last, -5);
            $text = implode(' ', $last);
            if (preg_match('/(?:^| )(?:USE|SOURCE|GRANT|REVOKE|PREPARE|EXECUTE|CALL|DELIMITER|SYSTEM|CONNECT|TEE|NOTEE|PAGER|LOAD|SHUTDOWN)(?: |$)/', $text)
                || preg_match('/(?:CREATE|DROP|ALTER) (?:DATABASE|SCHEMA|USER|ROLE|FUNCTION|PROCEDURE|EVENT|TRIGGER|VIEW)(?: |$)|SET (?:GLOBAL|PERSIST)|INTO (?:OUTFILE|DUMPFILE)|DEFINER|@@ GLOBAL/', $text)) {
                throw new BackupFailure('BR13', 5, 'SQL contains a forbidden server/client/definer command.');
            }
            $count = count($last);
            if ($count >= 3 && $last[$count - 2] === '.' && preg_match('/\A(?:ID:|[A-Z_])/', $last[$count - 3]) && preg_match('/\A(?:ID:|[A-Z_])/', $last[$count - 1])) {
                throw new BackupFailure('BR13', 5, 'SQL contains a qualified cross-schema reference.');
            }
        };
        try {
            while (! feof($file) || $pending !== '') {
                $buffer = $pending.(feof($file) ? '' : fread($file, 65536));
                $length = strlen($buffer);
                $limit = feof($file) ? $length : max(0, $length - 3);
                $index = 0;
                for (; $index < $limit; $index++) {
                    $char = $buffer[$index];
                    $next = $buffer[$index + 1] ?? '';
                    if ($state === 'line') {
                        if ($char === "\n") {
                            $state = 'sql';
                        }

                        continue;
                    }
                    if ($state === 'comment') {
                        if ($char === '*' && $next === '/') {
                            $index++;
                            $state = 'sql';
                        }

                        continue;
                    }
                    if ($state === 'quoted') {
                        if ($escape) {
                            $escape = false;
                        } elseif ($char === '\\') {
                            $escape = true;
                        } elseif ($char === $quote) {
                            if ($next === $quote) {
                                $index++;
                            } else {
                                $state = 'sql';
                                $push($quote === '`' ? 'ID:'.$word : 'LITERAL');
                                $word = '';
                            }
                        } elseif ($quote === '`') {
                            $word .= $char;
                        }

                        continue;
                    }
                    if (ctype_alnum($char) || $char === '_' || $char === '$') {
                        $word .= $char;

                        continue;
                    }
                    if ($word !== '') {
                        $push($word);
                        $word = '';
                    }
                    if ($executableComment && $char === '*' && $next === '/') {
                        $executableComment = false;
                        $index++;
                    } elseif ($char === '/' && $next === '*') {
                        $index++;
                        if (($buffer[$index + 1] ?? '') === '!') {
                            $index++;
                            $executableComment = true;
                            // Version prefix is a number, not a SQL command.
                        } else {
                            $state = 'comment';
                        }
                    } elseif ($char === '#' || ($char === '-' && $next === '-' && ctype_space($buffer[$index + 2] ?? ' '))) {
                        $state = 'line';
                    } elseif (in_array($char, ["'", '"', '`'], true)) {
                        $state = 'quoted';
                        $quote = $char;
                    } elseif ($char === '\\') {
                        throw new BackupFailure('BR13', 5, 'SQL contains a mysql client escape command.');
                    } elseif ($char === '.' || $char === ';') {
                        $push($char);
                    }
                }
                $pending = substr($buffer, $index);
            }
            if ($word !== '') {
                $push($word);
            }
            if (in_array($state, ['quoted', 'comment'], true) || $executableComment || $statements === 0) {
                throw new BackupFailure('BR13', 5, 'SQL artifact is incomplete.');
            }

            return ['status' => 'PASS', 'statements' => $statements, 'scanner' => 'mysql-quoted-stream-v1'];
        } finally {
            fclose($file);
        }
    }
}
