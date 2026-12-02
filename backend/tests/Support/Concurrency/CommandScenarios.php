<?php

namespace Tests\Support\Concurrency;

use App\Support\Commands\CommandContext;
use App\Support\Commands\CommandRunner;
use App\Support\Errors\RequestKeyConflict;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class CommandScenarios
{
    public const TABLE = 'b02_command_fixtures';

    public static function run(string $scenario, WorkerContext $worker): array
    {
        return match ($scenario) {
            'same_key' => self::competingKey($worker, false),
            'different_payload' => self::competingKey($worker, true),
            'deadlock' => self::deadlock($worker),
            'lock_timeout' => self::lockTimeout($worker),
            'lost_response' => self::lostResponse($worker),
            default => throw new RuntimeException('Unknown concurrency scenario.'),
        };
    }

    private static function competingKey(WorkerContext $worker, bool $differentPayload): array
    {
        $context = self::commandContext($worker);
        $payload = ['quantity' => $differentPayload && $worker->role === 'b' ? '2.000' : '1.000'];
        $connectionId = (int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id;
        if ($worker->role === 'b') {
            $worker->waitFor('first_handler_entered');
            $worker->signal('competitor_connection', $connectionId);
        }

        try {
            $result = app(CommandRunner::class)->run(
                $context,
                $payload,
                function (CommandContext $context) use ($worker): array {
                    $worker->record('handler_executed');
                    DB::table(self::TABLE)->where('id', $worker->runId.'-one')->increment('value');
                    if ($worker->role === 'a') {
                        $worker->signal('first_handler_entered');
                        $worker->waitForRequestResultInsert((int) $worker->waitFor('competitor_connection'));
                    }

                    return ['document_id' => $worker->runId.'-document', 'quantity' => '1.000'];
                },
                function (array $result, CommandContext $context) use ($worker): void {
                    $worker->record('result_authorized');
                },
            );

            return ['result' => $result];
        } catch (RequestKeyConflict $exception) {
            if (! $differentPayload || $worker->role !== 'b') {
                throw $exception;
            }

            return ['error_code' => $exception->errorCode, 'http_status' => $exception->httpStatus];
        }
    }

    private static function deadlock(WorkerContext $worker): array
    {
        DB::statement('SET SESSION innodb_lock_wait_timeout = 5');
        $attempt = 0;
        $first = $worker->runId.($worker->role === 'a' ? '-one' : '-two');
        $second = $worker->runId.($worker->role === 'a' ? '-two' : '-one');
        $result = app(CommandRunner::class)->run(
            self::commandContext($worker, '-'.$worker->role),
            ['scenario' => 'deadlock', 'role' => $worker->role],
            function (CommandContext $context) use ($worker, $first, $second, &$attempt): array {
                $attempt++;
                $worker->record('handler_attempt', ['attempt' => $attempt, 'transaction_level' => DB::transactionLevel()]);
                try {
                    DB::table(self::TABLE)->where('id', $first)->lockForUpdate()->firstOrFail();
                    DB::table(self::TABLE)->where('id', $first)->increment('value');
                    if ($attempt === 1) {
                        $worker->barrier('first_row_locked');
                    }
                    DB::table(self::TABLE)->where('id', $second)->lockForUpdate()->firstOrFail();
                    DB::table(self::TABLE)->where('id', $second)->increment('value');
                } catch (QueryException $exception) {
                    $worker->record('mysql_error', ['code' => (int) ($exception->errorInfo[1] ?? 0), 'attempt' => $attempt]);
                    throw $exception;
                }

                return ['document_id' => $worker->runId.'-'.$worker->role];
            },
            fn (array $result, CommandContext $context) => null,
        );

        return ['result' => $result, 'attempts' => $attempt, 'transaction_level' => DB::transactionLevel()];
    }

    private static function lockTimeout(WorkerContext $worker): array
    {
        if ($worker->role === 'a') {
            DB::transaction(function () use ($worker): void {
                DB::table(self::TABLE)->where('id', $worker->runId.'-two')->lockForUpdate()->firstOrFail();
                $worker->signal('contended_row_locked');
                $worker->waitFor('real_timeout_observed');
            });

            return ['holder_released' => true];
        }

        $worker->waitFor('contended_row_locked');
        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');
        $attempt = 0;
        $result = app(CommandRunner::class)->run(
            self::commandContext($worker),
            ['scenario' => 'lock_timeout'],
            function (CommandContext $context) use ($worker, &$attempt): array {
                $attempt++;
                $worker->record('handler_attempt', ['attempt' => $attempt, 'transaction_level' => DB::transactionLevel()]);
                DB::table(self::TABLE)->where('id', $worker->runId.'-one')->increment('value');
                try {
                    DB::table(self::TABLE)->where('id', $worker->runId.'-two')->lockForUpdate()->firstOrFail();
                } catch (QueryException $exception) {
                    $code = (int) ($exception->errorInfo[1] ?? 0);
                    $worker->record('mysql_error', ['code' => $code, 'attempt' => $attempt]);
                    if ($code === 1205) {
                        $worker->signal('real_timeout_observed');
                    }
                    throw $exception;
                }
                DB::table(self::TABLE)->where('id', $worker->runId.'-two')->increment('value');

                return ['document_id' => $worker->runId.'-document'];
            },
            fn (array $result, CommandContext $context) => null,
        );

        return ['result' => $result, 'attempts' => $attempt, 'transaction_level' => DB::transactionLevel()];
    }

    private static function lostResponse(WorkerContext $worker): array
    {
        if ($worker->role === 'b') {
            $worker->waitFor('committed_without_response');
        }

        $result = app(CommandRunner::class)->run(
            self::commandContext($worker),
            ['scenario' => 'lost_response'],
            function (CommandContext $context) use ($worker): array {
                if ($worker->role !== 'a') {
                    throw new RuntimeException('Replay executed the command handler a second time.');
                }
                DB::table(self::TABLE)->where('id', $worker->runId.'-one')->increment('value');
                $worker->record('handler_executed');

                return ['document_id' => $worker->runId.'-document', 'quantity' => '7.500'];
            },
            function (array $result, CommandContext $context) use ($worker): void {
                $worker->record('result_authorized');
            },
        );

        if ($worker->role === 'a') {
            if (DB::transactionLevel() !== 0) {
                throw new RuntimeException('Runner returned before leaving its transaction.');
            }
            $worker->record('response_lost_after_commit');
            $worker->signal('committed_without_response');
            exit(75);
        }

        return ['result' => $result];
    }

    private static function commandContext(WorkerContext $worker, string $suffix = ''): CommandContext
    {
        return new CommandContext(
            actorUserId: $worker->parameters['actor_user_id'],
            operation: 'test.concurrent.'.$worker->runId,
            requestKey: $worker->runId.'-key'.$suffix,
            siteId: null,
        );
    }
}
