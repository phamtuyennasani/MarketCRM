<?php

namespace Tests\Concurrency\Core\Shared;

use App\Models\User;
use App\Support\Database\TestDatabaseGuard;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\Concurrency\CommandScenarios;
use Tests\Support\Concurrency\ProcessHarness;
use Tests\Support\TestSandboxLease;
use Tests\Support\TestSchemaLifecycle;

/**
 * No RefreshDatabase transaction: all fixtures must be visible to both processes.
 */
class CommandConcurrencyTest extends TestCase
{
    private string $runId;

    private User $actor;

    private string $sandboxIdentity;

    protected function setUp(): void
    {
        parent::setUp();
        app(TestDatabaseGuard::class)->assertSafe();
        if (! in_array(config('crm.schema_profile'), ['core', 'full'], true) || DB::transactionLevel() !== 0) {
            throw new RuntimeException('Concurrency suite needs an isolated test database with a valid profile and no outer transaction.');
        }
        $this->sandboxIdentity = TestSandboxLease::acquire()['key'];
        TestSchemaLifecycle::runDdl($this->sandboxIdentity, function (): void {
            if (Artisan::call('migrate', ['--force' => true]) !== 0) {
                throw new RuntimeException('Concurrency fixture migration failed: '.Artisan::output());
            }
            TestSandboxLease::verifyOwned(DB::connection());
            if (! Schema::hasTable(CommandScenarios::TABLE)) {
                Schema::create(CommandScenarios::TABLE, function (Blueprint $table): void {
                    $table->string('id', 100)->primary();
                    $table->unsignedInteger('value')->default(0);
                });
            }
        });
        $this->runId = str_replace('-', '', (string) Str::uuid());
        $this->actor = User::factory()->create();
        DB::table(CommandScenarios::TABLE)->insert([
            ['id' => $this->runId.'-one', 'value' => 0],
            ['id' => $this->runId.'-two', 'value' => 0],
        ]);
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->runId) && isset($this->actor)) {
                app(TestDatabaseGuard::class)->assertSafe();
                if (TestSandboxLease::verifyOwned(DB::connection())['key'] !== $this->sandboxIdentity) {
                    throw new RuntimeException('Refusing cleanup after the connected sandbox changed.');
                }
                DB::table('audit_logs')->where('actor_user_id', $this->actor->id)->delete();
                DB::table('request_results')->where('actor_user_id', $this->actor->id)->delete();
                DB::table(CommandScenarios::TABLE)->whereIn('id', [$this->runId.'-one', $this->runId.'-two'])->delete();
                $this->actor->delete();
            }
        } finally {
            parent::tearDown();
        }
    }

    public function test_two_processes_contend_on_same_key_and_replay_one_committed_result(): void
    {
        $workers = $this->runScenario('same_key');

        $expected = ['document_id' => $this->runId.'-document', 'quantity' => '1.000'];
        $this->assertCommandResult($expected, $workers['a']['result']['result']);
        $this->assertCommandResult($expected, $workers['b']['result']['result']);
        $this->assertContains('database_contention_observed', array_column($workers['a']['events'], 'event'));
        $this->assertSame(1, $this->eventCount($workers, 'handler_executed'));
        $this->assertContains('result_authorized', array_column($workers['b']['events'], 'event'));
        $this->assertFixtureValue('one', 1);
        $this->assertCommittedCommands(1);
    }

    public function test_competing_same_key_with_different_payload_is_rejected_after_first_commit(): void
    {
        $workers = $this->runScenario('different_payload');

        $this->assertSame('REQUEST_KEY_CONFLICT', $workers['b']['result']['error_code']);
        $this->assertSame(409, $workers['b']['result']['http_status']);
        $this->assertContains('database_contention_observed', array_column($workers['a']['events'], 'event'));
        $this->assertSame(1, $this->eventCount($workers, 'handler_executed'));
        $this->assertFixtureValue('one', 1);
        $this->assertCommittedCommands(1);
    }

    public function test_real_mysql_deadlock_retries_whole_command_in_a_fresh_transaction(): void
    {
        $workers = $this->runScenario('deadlock');

        $codes = $this->mysqlErrorCodes($workers);
        $this->assertContains(1213, $codes, 'The fixture must produce a real InnoDB deadlock.');
        $this->assertNotContains(1205, $codes, 'A timeout is not proof of a deadlock.');
        $attempts = $workers['a']['result']['attempts'] + $workers['b']['result']['attempts'];
        $this->assertGreaterThanOrEqual(3, $attempts);
        $this->assertSame(0, $workers['a']['result']['transaction_level']);
        $this->assertSame(0, $workers['b']['result']['transaction_level']);
        foreach (array_merge($workers['a']['events'], $workers['b']['events']) as $event) {
            if ($event['event'] === 'handler_attempt') {
                $this->assertSame(1, $event['transaction_level']);
            }
        }
        $this->assertFixtureValue('one', 2);
        $this->assertFixtureValue('two', 2);
        $this->assertCommittedCommands(2);
    }

    public function test_real_lock_timeout_rolls_back_the_earlier_write_before_retry(): void
    {
        $workers = $this->runScenario('lock_timeout');

        $this->assertContains(1205, $this->mysqlErrorCodes($workers));
        $this->assertTrue($workers['a']['result']['holder_released']);
        $this->assertGreaterThanOrEqual(2, $workers['b']['result']['attempts']);
        $this->assertSame(0, $workers['b']['result']['transaction_level']);
        $this->assertFixtureValue('one', 1);
        $this->assertFixtureValue('two', 1);
        $this->assertCommittedCommands(1);
    }

    public function test_process_can_lose_response_after_commit_then_replay_without_writing_again(): void
    {
        $workers = $this->runScenario('lost_response', ['a' => 75]);

        $this->assertSame(75, $workers['a']['exit_code']);
        $this->assertNull($workers['a']['result']);
        $this->assertContains('response_lost_after_commit', array_column($workers['a']['events'], 'event'));
        $this->assertCommandResult([
            'document_id' => $this->runId.'-document', 'quantity' => '7.500',
        ], $workers['b']['result']['result']);
        $this->assertContains('result_authorized', array_column($workers['b']['events'], 'event'));
        $this->assertSame(1, $this->eventCount($workers, 'handler_executed'));
        $this->assertFixtureValue('one', 1);
        $this->assertCommittedCommands(1);
    }

    private function runScenario(string $scenario, array $expectedExits = []): array
    {
        $workers = (new ProcessHarness)->run($scenario, $this->runId, ['actor_user_id' => $this->actor->id], $expectedExits);
        foreach ($workers as $worker) {
            $bootEvents = array_values(array_filter($worker['events'], fn (array $event) => $event['event'] === 'worker_booted'));
            $this->assertSame([['event' => 'worker_booted', 'schema_profile' => config('crm.schema_profile')]], $bootEvents);
        }

        return $workers;
    }

    private function assertFixtureValue(string $suffix, int $expected): void
    {
        $this->assertSame($expected, (int) DB::table(CommandScenarios::TABLE)->where('id', $this->runId.'-'.$suffix)->value('value'));
    }

    private function assertCommittedCommands(int $expected): void
    {
        $this->assertSame($expected, DB::table('request_results')->where('actor_user_id', $this->actor->id)->count());
        $this->assertSame($expected, DB::table('audit_logs')->where('actor_user_id', $this->actor->id)->count());
        $this->assertSame(0, DB::transactionLevel());
    }

    private function assertCommandResult(array $expected, array $actual): void
    {
        // MySQL JSON may reorder object keys; values and their types must match.
        ksort($expected);
        ksort($actual);
        $this->assertSame($expected, $actual);
    }

    private function eventCount(array $workers, string $name): int
    {
        return count(array_filter(
            array_merge($workers['a']['events'], $workers['b']['events']),
            fn (array $event) => $event['event'] === $name,
        ));
    }

    private function mysqlErrorCodes(array $workers): array
    {
        return array_column(array_filter(
            array_merge($workers['a']['events'], $workers['b']['events']),
            fn (array $event) => $event['event'] === 'mysql_error',
        ), 'code');
    }
}
