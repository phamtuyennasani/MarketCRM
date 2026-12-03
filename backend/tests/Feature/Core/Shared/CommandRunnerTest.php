<?php

namespace Tests\Feature\Core\Shared;

use App\Models\AuditLog;
use App\Models\RequestResult;
use App\Models\Site;
use App\Models\User;
use App\Modules\Audit\AuditWriter;
use App\Support\Clock\Clock;
use App\Support\Commands\CanonicalPayload;
use App\Support\Commands\CommandContext;
use App\Support\Commands\CommandRunner;
use App\Support\Database\TestDatabaseGuard;
use App\Support\Errors\CommandRetryExhausted;
use App\Support\Errors\RequestKeyConflict;
use DateTimeImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\UsesCommittedTransferDatabase;

class CommandRunnerTest extends TestCase
{
    // The runner must own a real outer transaction; fixtures are committed.
    use DatabaseMigrations, UsesCommittedTransferDatabase {
        UsesCommittedTransferDatabase::runDatabaseMigrations insteadof DatabaseMigrations;
    }

    protected function beforeRefreshingDatabase(): void
    {
        app(TestDatabaseGuard::class)->assertSafe();
    }

    private function context(?User $actor = null, ?string $key = null, ?string $site = null): CommandContext
    {
        return new CommandContext(($actor ?? User::factory()->create())->id, 'test.post', $key ?? (string) Str::uuid(), $site);
    }

    public function test_result_audit_and_business_write_commit_once_and_replay_before_business_checks(): void
    {
        $actor = User::factory()->create(['name' => 'Before']);
        $context = $this->context($actor);
        $expected = ['document_id' => (string) Str::uuid(), 'quantity_kg' => '12.350', 'total' => '37875'];
        $result = app(CommandRunner::class)->run($context, ['quantity_kg' => '12.350'], function () use ($actor, $expected): array {
            $actor->update(['name' => 'After']);

            return $expected;
        }, fn () => null);
        $this->assertSame($expected, $result);
        $request = RequestResult::sole();
        $this->assertEquals($expected, $request->result_payload);
        $this->assertSame($expected['document_id'], $request->result_reference);
        $this->assertNotNull($request->posted_at);
        $this->assertSame(1, AuditLog::count());

        $replayed = app(CommandRunner::class)->run($context, ['quantity_kg' => '12.350'], function (): never {
            throw new RuntimeException('Current shift is already closed; handler must not run on replay.');
        }, fn () => null);
        $this->assertEquals($expected, $replayed);
        $this->assertSame('After', $actor->fresh()->name);
        $this->assertSame(1, RequestResult::count());
        $this->assertSame(1, AuditLog::count());
    }

    public function test_associative_key_order_is_canonical_but_list_order_and_decimal_strings_are_preserved(): void
    {
        $hash = app(CanonicalPayload::class);
        $this->assertSame($hash->hash(['b' => ['z' => '1.000', 'a' => '2.000'], 'a' => 'x']), $hash->hash(['a' => 'x', 'b' => ['a' => '2.000', 'z' => '1.000']]));
        $this->assertNotSame($hash->hash(['items' => ['A', 'B']]), $hash->hash(['items' => ['B', 'A']]));
        $this->assertNotSame($hash->hash(['amount' => '1.000']), $hash->hash(['amount' => '1']));
    }

    public function test_same_key_with_changed_payload_is_a_conflict_without_another_write(): void
    {
        $context = $this->context();
        $runner = app(CommandRunner::class);
        $runner->run($context, ['amount' => '10'], fn () => ['document_id' => 'sale-1'], fn () => null);
        try {
            $runner->run($context, ['amount' => '11'], fn () => ['document_id' => 'sale-2'], fn () => null);
            $this->fail('Changed payload must be rejected.');
        } catch (RequestKeyConflict $exception) {
            $this->assertSame('REQUEST_KEY_CONFLICT', $exception->errorCode);
            $this->assertSame(409, $exception->httpStatus);
        }
        $this->assertSame(1, RequestResult::count());
        $this->assertSame(1, AuditLog::count());
    }

    public function test_replay_denies_other_actor_and_scope_before_returning_result(): void
    {
        $actor = User::factory()->create();
        $context = $this->context($actor, site: Site::factory()->create()->id);
        $runner = app(CommandRunner::class);
        $runner->run($context, [], fn () => ['document_id' => 'restricted-document'], fn () => null);
        foreach ([new CommandContext(User::factory()->create()->id, $context->operation, $context->requestKey, $context->siteId), new CommandContext($actor->id, $context->operation, $context->requestKey, (string) Str::uuid())] as $forbidden) {
            try {
                $runner->run($forbidden, [], fn () => ['document_id' => 'wrong'], fn () => $this->fail('Scope must be checked first.'));
                $this->fail('Other actors and scopes must not read the result.');
            } catch (AuthorizationException $exception) {
                $this->assertStringNotContainsString('restricted-document', $exception->getMessage());
            }
        }
        $this->assertSame(1, RequestResult::count());
    }

    public function test_replay_checks_current_authorization_without_reexecuting_handler(): void
    {
        $context = $this->context();
        $runner = app(CommandRunner::class);
        $runner->run($context, [], fn () => ['document_id' => 'sale-1'], fn () => null);
        $this->expectException(AuthorizationException::class);
        $runner->run($context, [], fn () => $this->fail('No re-execution'), function (): never {
            throw new AuthorizationException('Permission revoked.');
        });
    }

    public function test_handler_failure_rolls_back_business_audit_and_request_claim(): void
    {
        $actor = User::factory()->create(['name' => 'Before']);
        $context = $this->context($actor);
        try {
            app(CommandRunner::class)->run($context, [], function () use ($actor, $context): never {
                $actor->update(['name' => 'Must roll back']);
                app(AuditWriter::class)->record($context, 'test.partial-write');
                throw new RuntimeException('Injected between ledger and balance.');
            }, fn () => null);
            $this->fail('Expected failure.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Injected between ledger and balance.', $exception->getMessage());
        }
        $this->assertSame('Before', $actor->fresh()->name);
        $this->assertSame(0, RequestResult::count());
        $this->assertSame(0, AuditLog::count());
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_result_authorization_failure_rolls_back_the_entire_new_command(): void
    {
        $context = $this->context();
        try {
            app(CommandRunner::class)->run($context, [], fn () => ['document_id' => 'sale-1'], function (): never {
                throw new AuthorizationException('No access.');
            });
            $this->fail('Expected authorization failure.');
        } catch (AuthorizationException) {
            $this->assertSame(0, RequestResult::count());
            $this->assertSame(0, AuditLog::count());
        }
    }

    public function test_float_payload_is_rejected_before_any_request_is_claimed(): void
    {
        $context = $this->context();
        try {
            app(CommandRunner::class)->run($context, ['nested' => ['quantity_kg' => 1.235]], fn () => ['document_id' => 'sale-1'], fn () => null);
            $this->fail('Float must not enter a command.');
        } catch (InvalidArgumentException) {
            $this->assertSame(0, RequestResult::count());
        }
    }

    public function test_audit_redacts_nested_secrets_and_personal_fields_but_retains_business_values(): void
    {
        $context = $this->context();
        DB::transaction(function () use ($context): void {
            app(AuditWriter::class)->record($context, 'test.redact', after: [
                'amount' => '37875',
                'headers' => ['Authorization' => 'Bearer secret'],
                'records' => [['api_token' => 'secret', 'password_confirmation' => 'secret', 'clientSecret' => 'secret', 'phone' => '0901234567', 'quantity_kg' => '3.030']],
            ]);
        });
        $after = AuditLog::sole()->after_data;
        $this->assertSame('[REDACTED]', $after['headers']['Authorization']);
        foreach (['api_token', 'password_confirmation', 'clientSecret', 'phone'] as $field) {
            $this->assertSame('[REDACTED]', $after['records'][0][$field]);
        }
        $this->assertSame('37875', $after['amount']);
        $this->assertSame('3.030', $after['records'][0]['quantity_kg']);
    }

    public function test_audit_writer_rejects_writes_outside_business_transaction(): void
    {
        $context = $this->context();
        $this->expectException(LogicException::class);
        app(AuditWriter::class)->record($context, 'test.untransactional');
    }

    public function test_business_duplicate_key_propagates_and_is_not_treated_as_request_replay(): void
    {
        $actor = User::factory()->create();
        $context = $this->context($actor);
        try {
            app(CommandRunner::class)->run($context, [], fn () => User::factory()->create(['email' => $actor->email])->toArray(), fn () => null);
            $this->fail('Duplicate email must fail.');
        } catch (QueryException $exception) {
            $this->assertSame(1062, $exception->errorInfo[1]);
        }
        $this->assertSame(0, RequestResult::count());
        $this->assertSame(0, AuditLog::count());
    }

    #[DataProvider('retryableMysqlErrors')]
    public function test_retry_starts_a_new_transaction_and_rolls_back_every_prior_write(int $errno): void
    {
        $actor = User::factory()->create(['name' => 'Before']);
        $context = $this->context($actor);
        $attempts = 0;
        $seenNames = [];
        $result = app(CommandRunner::class)->run($context, [], function () use ($actor, $context, $errno, &$attempts, &$seenNames): array {
            $attempts++;
            $seenNames[] = User::findOrFail($actor->id)->name;
            User::whereKey($actor->id)->update(['name' => 'After']);
            app(AuditWriter::class)->record($context, 'test.before-retry');
            if ($attempts === 1) {
                throw $this->mysqlFailure($errno);
            }

            return ['document_id' => 'sale-after-retry'];
        }, fn () => null);
        $this->assertSame(['Before', 'Before'], $seenNames);
        $this->assertSame(2, $attempts);
        $this->assertSame('After', $actor->fresh()->name);
        $this->assertSame('sale-after-retry', $result['document_id']);
        $this->assertSame(1, RequestResult::count());
        $this->assertSame(2, AuditLog::count());
        $this->assertSame(0, DB::transactionLevel());
    }

    public static function retryableMysqlErrors(): array
    {
        return ['lock timeout' => [1205], 'deadlock' => [1213]];
    }

    public function test_retry_is_bounded_to_three_attempts_and_does_not_leave_partial_data(): void
    {
        $actor = User::factory()->create(['name' => 'Before']);
        $context = $this->context($actor);
        $attempts = 0;
        try {
            app(CommandRunner::class)->run($context, [], function () use ($actor, &$attempts): never {
                $attempts++;
                User::whereKey($actor->id)->update(['name' => 'Partial']);
                throw $this->mysqlFailure(1205);
            }, fn () => null);
            $this->fail('Expected bounded retry failure.');
        } catch (CommandRetryExhausted $exception) {
            $this->assertSame('COMMAND_RETRY_EXHAUSTED', $exception->errorCode);
        }
        $this->assertSame(3, $attempts);
        $this->assertSame('Before', $actor->fresh()->name);
        $this->assertSame(0, RequestResult::count());
        $this->assertSame(0, AuditLog::count());
    }

    public function test_connection_loss_is_not_automatically_retried_as_an_uncommitted_command(): void
    {
        $context = $this->context();
        $attempts = 0;
        try {
            app(CommandRunner::class)->run($context, [], function () use (&$attempts): never {
                $attempts++;
                throw $this->mysqlFailure(2013);
            }, fn () => null);
            $this->fail('Expected lost connection.');
        } catch (QueryException $exception) {
            $this->assertSame(2013, $exception->errorInfo[1]);
        }
        $this->assertSame(1, $attempts);
    }

    public function test_nested_transaction_is_rejected_to_preserve_whole_command_retry(): void
    {
        $context = $this->context();
        DB::beginTransaction();
        try {
            app(CommandRunner::class)->run($context, [], fn () => ['document_id' => 'sale-1'], fn () => null);
            $this->fail('Expected nested transaction refusal.');
        } catch (LogicException) {
            $this->assertSame(1, DB::transactionLevel());
            $this->assertSame(0, RequestResult::count());
        } finally {
            DB::rollBack();
        }
    }

    public function test_request_keys_are_case_sensitive_and_operation_scoped(): void
    {
        $actor = User::factory()->create();
        $runner = app(CommandRunner::class);
        foreach ([['test.post', 'CaseSensitive'], ['test.post', 'casesensitive'], ['test.other', 'CaseSensitive']] as $index => [$operation, $key]) {
            $context = new CommandContext($actor->id, $operation, $key);
            $runner->run($context, [], fn () => ['document_id' => 'document-'.$index], fn () => null);
        }
        $this->assertSame(3, RequestResult::count());
        $this->assertSame(3, AuditLog::count());
    }

    public function test_invalid_handler_result_rolls_back_business_changes_and_claim(): void
    {
        $actor = User::factory()->create(['name' => 'Before']);
        $context = $this->context($actor);
        try {
            app(CommandRunner::class)->run($context, [], function () use ($actor): array {
                $actor->update(['name' => 'Partial']);

                return ['total' => '100'];
            }, fn () => null);
            $this->fail('A successful command must identify its committed document.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('document_id', $exception->getMessage());
        }
        $this->assertSame('Before', $actor->fresh()->name);
        $this->assertSame(0, RequestResult::count());
        $this->assertSame(0, AuditLog::count());
    }

    public function test_recorded_request_and_audit_use_injected_clock_with_utc_microseconds(): void
    {
        $this->app->instance(Clock::class, new class implements Clock
        {
            public function now(): DateTimeImmutable
            {
                return new DateTimeImmutable('2026-12-02T01:02:03.456789+00:00');
            }
        });
        app(CommandRunner::class)->run($this->context(), [], fn () => ['document_id' => 'clock-document'], fn () => null);
        $this->assertSame('2026-12-02 01:02:03.456789+00:00', RequestResult::sole()->posted_at->format('Y-m-d H:i:s.uP'));
        $this->assertSame('2026-12-02 01:02:03.456789+00:00', AuditLog::sole()->recorded_at->format('Y-m-d H:i:s.uP'));
    }

    public function test_command_log_context_is_scoped_across_success_replay_and_failure(): void
    {
        $previous = Log::sharedContext();
        Log::flushSharedContext();
        Log::shareContext(['request_id' => 'http-trace']);
        try {
            $context = $this->context();
            $runner = app(CommandRunner::class);
            $runner->run($context, [], function () use ($context): array {
                $this->assertSame($context->requestKey, Log::sharedContext()['request_key']);
                $this->assertSame($context->operation, Log::sharedContext()['operation']);
                $this->assertSame($context->actorUserId, Log::sharedContext()['actor_user_id']);
                $this->assertSame('http-trace', Log::sharedContext()['request_id']);

                return ['document_id' => 'log-document'];
            }, fn () => null);
            $this->assertSame(['request_id' => 'http-trace'], Log::sharedContext());
            $runner->run($context, [], fn () => $this->fail('Replay must not re-execute.'), function () use ($context): void {
                $this->assertSame($context->requestKey, Log::sharedContext()['request_key']);
            });
            $this->assertSame(['request_id' => 'http-trace'], Log::sharedContext());
            try {
                $runner->run($this->context(), [], function (): never {
                    throw new RuntimeException('Injected log cleanup failure.');
                }, fn () => null);
                $this->fail('Expected handler failure.');
            } catch (RuntimeException $exception) {
                $this->assertSame('Injected log cleanup failure.', $exception->getMessage());
            }
            $this->assertSame(['request_id' => 'http-trace'], Log::sharedContext());
        } finally {
            Log::flushSharedContext();
            Log::shareContext($previous);
        }
    }

    private function mysqlFailure(int $errno): QueryException
    {
        $pdo = new PDOException('Injected test database failure.');
        $pdo->errorInfo = ['HY000', $errno, 'Injected failure'];

        return new QueryException('mysql', 'injected test failure', [], $pdo);
    }
}
