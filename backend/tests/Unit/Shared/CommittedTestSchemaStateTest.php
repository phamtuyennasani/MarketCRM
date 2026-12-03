<?php

namespace Tests\Unit\Shared;

use LogicException;
use PHPUnit\Framework\TestCase;
use Tests\Support\CommittedTestSchemaState;

class CommittedTestSchemaStateTest extends TestCase
{
    private string $identity;

    protected function setUp(): void
    {
        parent::setUp();
        $this->identity = hash('sha256', random_bytes(32));
    }

    public function test_inventory_is_shared_between_unrelated_fixture_consumers_in_one_process(): void
    {
        $this->assertTrue(CommittedTestSchemaState::needsRebuild($this->identity, 'core', false));
        CommittedTestSchemaState::markReady($this->identity, 'core', ['users', 'migrations', 'calendar_locks']);
        $consumer = new class
        {
            public function reads(string $identity): array
            {
                return CommittedTestSchemaState::tables($identity, 'core');
            }
        };
        $this->assertFalse(CommittedTestSchemaState::needsRebuild($this->identity, 'core', true));
        $this->assertSame(['calendar_locks', 'migrations', 'users'], $consumer->reads($this->identity));
    }

    public function test_profile_switches_never_resurrect_an_older_profile_inventory(): void
    {
        CommittedTestSchemaState::markReady($this->identity, 'core', ['migrations', 'calendar_locks', 'core_table']);
        $first = CommittedTestSchemaState::generation($this->identity);
        $this->assertTrue(CommittedTestSchemaState::needsRebuild($this->identity, 'full', true));
        CommittedTestSchemaState::markReady($this->identity, 'full', ['migrations', 'calendar_locks', 'core_table', 'payments_table']);
        $this->assertGreaterThan($first, CommittedTestSchemaState::generation($this->identity));
        $this->assertTrue(CommittedTestSchemaState::needsRebuild($this->identity, 'core', true));
        $this->expectException(LogicException::class);
        CommittedTestSchemaState::tables($this->identity, 'core');
    }

    public function test_laravel_migrated_false_invalidates_shared_inventory_even_if_identity_and_profile_match(): void
    {
        CommittedTestSchemaState::markReady($this->identity, 'core', ['migrations', 'calendar_locks']);
        $before = CommittedTestSchemaState::generation($this->identity);
        $this->assertTrue(CommittedTestSchemaState::needsRebuild($this->identity, 'core', false));
        $this->assertGreaterThan($before, CommittedTestSchemaState::generation($this->identity));
        $this->assertTrue(CommittedTestSchemaState::needsRebuild($this->identity, 'core', true));
    }

    public function test_down_or_cleanup_failure_invalidates_inventory_and_refuses_stale_publication(): void
    {
        CommittedTestSchemaState::needsRebuild($this->identity, 'core', false);
        $generation = CommittedTestSchemaState::generation($this->identity);
        CommittedTestSchemaState::invalidate($this->identity);
        $this->expectException(LogicException::class);
        CommittedTestSchemaState::markReady($this->identity, 'core', ['migrations', 'calendar_locks'], $generation);
    }

    public function test_global_invalidation_does_not_leave_another_database_marked_ready(): void
    {
        $other = hash('sha256', random_bytes(32));
        foreach ([$this->identity, $other] as $id) {
            CommittedTestSchemaState::markReady($id, 'core', ['migrations', 'calendar_locks']);
        }
        CommittedTestSchemaState::invalidate();
        foreach ([$this->identity, $other] as $id) {
            $this->assertTrue(CommittedTestSchemaState::needsRebuild($id, 'core', true));
        }
    }

    public function test_cached_table_inventory_cannot_invent_sql_or_discard_the_calendar_singleton(): void
    {
        $this->expectException(LogicException::class);
        CommittedTestSchemaState::markReady($this->identity, 'core', ['migrations', 'users; DROP DATABASE invalid']);
    }
}
