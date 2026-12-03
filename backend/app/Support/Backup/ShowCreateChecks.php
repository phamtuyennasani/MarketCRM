<?php

declare(strict_types=1);

namespace App\Support\Backup;

/** Extract executable CHECK bodies from server-generated DDL without rewriting literals. */
final class ShowCreateChecks
{
    /** @return array<string,string> */
    public static function extract(string $ddl, bool $noBackslashEscapes = false): array
    {
        $tokens = self::tokens($ddl, $noBackslashEscapes);
        $checks = [];
        foreach ($tokens as $index => $token) {
            if ($token['kind'] !== 'WORD' || strtoupper($token['value']) !== 'CONSTRAINT') {
                continue;
            }
            $name = $tokens[$index + 1] ?? null;
            $check = $tokens[$index + 2] ?? null;
            $open = $tokens[$index + 3] ?? null;
            if ($name === null || ! in_array($name['kind'], ['WORD', 'IDENTIFIER'], true) || $check === null || $check['kind'] !== 'WORD' || strtoupper($check['value']) !== 'CHECK') {
                continue;
            }
            if ($open === null || $open['value'] !== '(' || $open['kind'] !== 'PUNCTUATION') {
                throw new BackupFailure('BR02', 5, 'SHOW CREATE returned an unparseable CHECK definition.');
            }
            $depth = 1;
            $close = null;
            for ($cursor = $index + 4; $cursor < count($tokens); $cursor++) {
                if ($tokens[$cursor]['kind'] !== 'PUNCTUATION') {
                    continue;
                }
                if ($tokens[$cursor]['value'] === '(') {
                    $depth++;
                } elseif ($tokens[$cursor]['value'] === ')' && --$depth === 0) {
                    $close = $tokens[$cursor];
                    break;
                }
            }
            if ($close === null || isset($checks[$name['value']])) {
                throw new BackupFailure('BR02', 5, 'SHOW CREATE has an incomplete or duplicate CHECK constraint.');
            }
            $expression = substr($ddl, $open['end'], $close['start'] - $open['end']);
            if (trim($expression) === '') {
                throw new BackupFailure('BR02', 5, 'SHOW CREATE has an empty CHECK expression.');
            }
            $checks[$name['value']] = $expression;
        }

        return $checks;
    }

    /** @return list<array{kind:string,value:string,start:int,end:int}> */
    private static function tokens(string $ddl, bool $noBackslashEscapes): array
    {
        $tokens = [];
        $length = strlen($ddl);
        for ($index = 0; $index < $length;) {
            $char = $ddl[$index];
            if (ctype_space($char)) {
                $index++;

                continue;
            }
            $start = $index;
            if ($char === '/' && ($ddl[$index + 1] ?? '') === '*') {
                $end = strpos($ddl, '*/', $index + 2);
                if ($end === false) {
                    throw new BackupFailure('BR02', 5, 'SHOW CREATE has an unterminated comment.');
                }
                $index = $end + 2;

                continue;
            }
            if (in_array($char, ["'", '"', '`'], true)) {
                $quote = $char;
                $value = '';
                $index++;
                $closed = false;
                while ($index < $length) {
                    $current = $ddl[$index++];
                    if ($current === '\\' && $quote !== '`' && ! $noBackslashEscapes && $index < $length) {
                        $value .= $current.$ddl[$index++];
                    } elseif ($current === $quote) {
                        if (($ddl[$index] ?? '') === $quote) {
                            $value .= $quote;
                            $index++;
                        } else {
                            $closed = true;
                            break;
                        }
                    } else {
                        $value .= $current;
                    }
                }
                if (! $closed) {
                    throw new BackupFailure('BR02', 5, 'SHOW CREATE has an unterminated quoted token.');
                }
                $tokens[] = ['kind' => $quote === '`' ? 'IDENTIFIER' : 'STRING', 'value' => $value, 'start' => $start, 'end' => $index];

                continue;
            }
            if (ctype_alnum($char) || $char === '_' || $char === '$') {
                while ($index < $length && (ctype_alnum($ddl[$index]) || $ddl[$index] === '_' || $ddl[$index] === '$')) {
                    $index++;
                }
                $tokens[] = ['kind' => 'WORD', 'value' => substr($ddl, $start, $index - $start), 'start' => $start, 'end' => $index];

                continue;
            }
            $tokens[] = ['kind' => 'PUNCTUATION', 'value' => $char, 'start' => $index, 'end' => ++$index];
        }

        return $tokens;
    }
}
