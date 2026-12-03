<?php

namespace Tests\Feature\Core\Transfers;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Depends;

class CommittedDatabaseResetTest extends TransferTestCase
{
    public function test_a_real_command_commits_fixture_rows_without_an_outer_test_transaction(): string
    {
        $this->transferStock();
        $transfer = $this->createTransfer();
        $this->dispatchTransfer($transfer);
        $this->assertSame(0, DB::transactionLevel());
        $this->assertSame(1, (int) DB::selectOne('SELECT @@foreign_key_checks AS value')->value);
        $this->assertDatabaseHas('transfers', ['id' => $transfer->id, 'status' => 'IN_TRANSIT']);
        $this->assertDatabaseHas('request_results', ['request_key' => 'transfer-dispatch']);
        $this->assertDatabaseCount('stock_events', 3);

        return $transfer->id;
    }

    #[Depends('test_a_real_command_commits_fixture_rows_without_an_outer_test_transaction')]
    public function test_the_next_test_has_no_prior_committed_documents_and_keeps_constraints_enabled(string $previousTransfer): void
    {
        $this->assertSame(0, DB::transactionLevel());
        $this->assertSame(1, (int) DB::selectOne('SELECT @@foreign_key_checks AS value')->value);
        $this->assertDatabaseMissing('transfers', ['id' => $previousTransfer]);
        foreach (['transfers', 'transfer_lines', 'stock_events', 'stock_movements', 'request_results', 'audit_logs', 'notification_events'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->assertDatabaseCount('calendar_locks', 1);
        $this->assertDatabaseHas('calendar_locks', ['id' => 1]);
        // Commit the exact same command keys, rather than merely hiding rows.
        $this->transferStock();
        $this->dispatchTransfer($this->createTransfer());
        $this->assertDatabaseCount('transfers', 1);
        $this->assertDatabaseCount('stock_events', 3);
    }
}
