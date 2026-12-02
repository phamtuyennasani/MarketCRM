<?php

namespace App\Support\Commands;

use App\Models\RequestResult;
use App\Modules\Audit\AuditWriter;
use App\Support\Clock\Clock;
use App\Support\Errors\CommandRetryExhausted;
use App\Support\Errors\DomainError;
use App\Support\Errors\RequestInProgress;
use App\Support\Errors\RequestKeyConflict;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use LogicException;
use RuntimeException;
use Throwable;

final class CommandRunner
{
    public function __construct(
        private DatabaseManager $database,
        private CanonicalPayload $payloads,
        private AuditWriter $audit,
        private Clock $clock,
    ) {}

    /**
     * The caller resolves the active actor/device before constructing context.
     * Handler owns business locks/checks; it runs only for a new request.
     * authorizeResult must throw if the current actor cannot view the result.
     *
     * @param  array<array-key, mixed>  $payload
     * @param  Closure(CommandContext): array<string, mixed>  $handler
     * @param  Closure(array<string, mixed>, CommandContext): void  $authorizeResult
     * @return array<string, mixed>
     */
    public function run(CommandContext $context, array $payload, Closure $handler, Closure $authorizeResult): array
    {
        $previous = Log::sharedContext();
        $correlation = [
            'operation' => $context->operation,
            'request_key' => $context->requestKey,
            'actor_user_id' => $context->actorUserId,
            'site_id' => $context->siteId,
        ];
        Log::shareContext($correlation);

        try {
            $result = $this->execute($context, $payload, $handler, $authorizeResult);
            Log::info('command.completed', ['document_id' => $result['document_id']]);

            return $result;
        } catch (Throwable $exception) {
            Log::warning('command.failed', [
                'error_code' => $exception instanceof DomainError ? $exception->errorCode : class_basename($exception),
                'mysql_errno' => $exception instanceof QueryException ? ($exception->errorInfo[1] ?? null) : null,
            ]);

            throw $exception;
        } finally {
            // A long-lived worker must not attach the previous command to its next log.
            Log::withoutContext(array_keys($correlation));
            Log::flushSharedContext();
            Log::shareContext($previous);
        }
    }

    /**
     * @param  array<array-key, mixed>  $payload
     * @param  Closure(CommandContext): array<string, mixed>  $handler
     * @param  Closure(array<string, mixed>, CommandContext): void  $authorizeResult
     * @return array<string, mixed>
     */
    private function execute(CommandContext $context, array $payload, Closure $handler, Closure $authorizeResult): array
    {
        $connection = $this->database->connection();
        if ($connection->transactionLevel() !== 0) {
            throw new LogicException('CommandRunner must own the outer transaction so retries roll back the entire command.');
        }
        $hash = $this->payloads->hash(['site_id' => $context->siteId, 'payload' => $payload]);
        $connectionName = $connection->getName();
        $query = fn () => RequestResult::on($connectionName)
            ->where('operation', $context->operation)->where('request_key', $context->requestKey);

        if ($existing = $query()->first()) {
            return $this->replay($existing, $context, $hash, $authorizeResult);
        }

        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $claimingKey = true;
            try {
                return $connection->transaction(function () use ($connectionName, $context, $hash, $handler, $authorizeResult, &$claimingKey): array {
                    $request = new RequestResult;
                    $request->setConnection($connectionName);
                    $request->fill([
                        'operation' => $context->operation,
                        'request_key' => $context->requestKey,
                        'actor_user_id' => $context->actorUserId,
                        'site_id' => $context->siteId,
                        'payload_hash' => $hash,
                    ])->save();
                    $claimingKey = false;

                    $result = $handler($context);
                    // Validates JSON values and rejects money accidentally computed as float.
                    $this->payloads->normalize($result);
                    if (! is_string($result['document_id'] ?? null) || $result['document_id'] === '' || strlen($result['document_id']) > 191) {
                        throw new RuntimeException('Command result must contain a non-empty document_id of at most 191 bytes.');
                    }
                    $authorizeResult($result, $context);
                    $request->fill([
                        'result_reference' => $result['document_id'],
                        'result_payload' => $result,
                        'posted_at' => $this->clock->now(),
                    ])->save();
                    $this->audit->record($context, 'command.completed', after: ['document_id' => $result['document_id']], documentId: $result['document_id']);

                    return $result;
                }, 1);
            } catch (QueryException $exception) {
                $errno = (int) ($exception->errorInfo[1] ?? 0);
                // A duplicate source/business constraint must never be mistaken for replay.
                if ($errno === 1062 && $claimingKey && str_contains($exception->getMessage(), 'request_results_operation_key_unique')) {
                    return $connection->transaction(function () use ($query, $context, $hash, $authorizeResult): array {
                        $existing = $query()->first();
                        if (! $existing) {
                            throw new RequestInProgress($context->operation, $context->requestKey);
                        }

                        return $this->replay($existing, $context, $hash, $authorizeResult);
                    }, 1);
                }
                if (! in_array($errno, [1205, 1213], true)) {
                    throw $exception;
                }
                if ($attempt === 3) {
                    if ($claimingKey && $errno === 1205) {
                        throw new RequestInProgress($context->operation, $context->requestKey);
                    }
                    throw new CommandRetryExhausted;
                }
                usleep(random_int(10000, 30000) * $attempt);
            }
        }

        throw new LogicException('Unreachable command retry state.');
    }

    /** @param Closure(array<string, mixed>, CommandContext): void $authorizeResult
     * @return array<string, mixed>
     */
    private function replay(RequestResult $request, CommandContext $context, string $hash, Closure $authorizeResult): array
    {
        if ($request->actor_user_id !== $context->actorUserId || $request->site_id !== $context->siteId) {
            throw new AuthorizationException('Không có quyền truy cập kết quả yêu cầu này.');
        }
        if (! hash_equals($request->payload_hash, $hash)) {
            throw new RequestKeyConflict;
        }
        if ($request->result_payload === null || $request->posted_at === null) {
            throw new RequestInProgress($context->operation, $context->requestKey);
        }
        $result = $request->result_payload;
        $authorizeResult($result, $context);

        return $result;
    }
}
