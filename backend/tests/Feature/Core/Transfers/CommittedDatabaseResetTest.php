<?php

namespace Tests\Feature\Core\Transfers;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Depends;
use Tests\Feature\Core\Sales\SalesTestCase;

class CommittedDatabaseResetTest extends SalesTestCase
{
    public function test_a_real_command_commits_fixture_rows_without_an_outer_test_transaction(): string
    {
        $this->stock(['20']);
        $openingId = $this->lots[0]->opening_balance_id;
        $this->assertSame(0, DB::transactionLevel());
        $this->assertSame(1, (int) DB::selectOne('SELECT @@foreign_key_checks AS value')->value);
        $this->assertDatabaseHas('opening_balances', ['id' => $openingId, 'status' => 'POSTED']);
        $this->assertDatabaseHas('request_results', ['request_key' => 'sale-opening-post']);
        $this->assertDatabaseCount('stock_events', 1);

        return $openingId;
    }

    #[Depends('test_a_real_command_commits_fixture_rows_without_an_outer_test_transaction')]
    public function test_the_next_test_has_no_prior_committed_documents_and_keeps_constraints_enabled(string $previousOpening): void
    {
        $this->assertSame(0, DB::transactionLevel());
        $this->assertSame(1, (int) DB::selectOne('SELECT @@foreign_key_checks AS value')->value);
        $this->assertDatabaseMissing('opening_balances', ['id' => $previousOpening]);
        foreach (['opening_balances', 'lots', 'transfers', 'transfer_lines', 'stock_events', 'stock_movements', 'request_results', 'audit_logs', 'notification_events'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->assertDatabaseCount('calendar_locks', 1);
        $this->assertDatabaseHas('calendar_locks', ['id' => 1]);
        // Commit the exact same command keys, rather than merely hiding rows.
        $this->stock(['20']);
        $this->assertDatabaseCount('opening_balances', 1);
        $this->assertDatabaseCount('stock_events', 1);
    }
}
