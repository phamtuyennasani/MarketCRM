<?php

namespace Tests\Feature\Core\Reporting;

use App\Models\Lot;
use App\Models\LotValuationRequest;
use App\Models\LotValuationRow;
use App\Models\LotValuationRun;
use App\Models\StockMovement;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\TestSandboxLease;
use Tests\Support\TestSchemaLifecycle;

class ValuationSchemaTest extends ValuationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->stock(['3', '2']);
        $this->postCost();
    }

    public function test_request_is_unique_per_exact_lot_cost_version_and_cannot_use_another_lot(): void
    {
        $request = LotValuationRequest::query()->sole();
        $this->mysql(1062, fn () => LotValuationRequest::query()->create($request->only(['lot_id', 'cost_version_id', 'status', 'requested_at'])));
        $this->mysql(1452, fn () => LotValuationRequest::query()->create([...$request->only(['cost_version_id', 'status', 'requested_at']), 'lot_id' => $this->lots[1]->id]));
        $this->assertSame(1, LotValuationRequest::count());
    }

    /** @return array<string,array{array<string,mixed>}> */
    public static function invalidRequestStates(): array
    {
        return ['running without lease' => [['status' => 'RUNNING']],
            'pending with lease' => [['status' => 'PENDING', 'lease_token' => 'a17a26d2-2eb6-4f02-819a-7d14621fac12', 'lease_until' => '2026-12-02 11:00:00']],
            'completed without time' => [['status' => 'COMPLETED']],
            'failed with completed time' => [['status' => 'FAILED', 'completed_at' => '2026-12-02 11:00:00']]];
    }

    #[DataProvider('invalidRequestStates')]
    public function test_request_state_constraints_are_enforced(array $changes): void
    {
        $this->mysql(3819, fn () => LotValuationRequest::query()->sole()->update($changes));
        $this->assertSame('PENDING', LotValuationRequest::query()->sole()->status);
    }

    public function test_run_cost_snapshot_must_match_the_requested_immutable_price_and_totals_are_an_object(): void
    {
        $values = $this->runValues(LotValuationRequest::query()->sole());
        $this->mysql(1452, fn () => LotValuationRun::query()->create([...$values, 'unit_cost_snapshot' => '1.0000']));
        $this->mysql(1452, fn () => LotValuationRun::query()->create([...$values, 'cost_version_number' => 2]));
        $this->mysql(3819, fn () => LotValuationRun::query()->create([...$values, 'totals' => []]));
        $this->mysql(3819, fn () => LotValuationRun::query()->create([...$values, 'source_fingerprint' => 'wrong']));
        $run = LotValuationRun::query()->create($values);
        $this->assertSame('10000.0000', $run->unit_cost_snapshot);
        $this->mysql(1062, fn () => LotValuationRun::query()->create($values));
    }

    public function test_rows_bind_run_lot_movement_and_exact_decimal_arithmetic(): void
    {
        $run = LotValuationRun::query()->create($this->runValues(LotValuationRequest::query()->sole()));
        $values = $this->rowValues($run);
        $this->mysql(3819, fn () => LotValuationRow::query()->create([...$values, 'exact_amount7' => '30000.0000001']));
        $this->mysql(1452, fn () => LotValuationRow::query()->create([...$values, 'unit_cost_snapshot' => '5.0000', 'exact_amount7' => '15.0000000']));
        $other = StockMovement::query()->where('lot_id', $this->lots[1]->id)->sole();
        $this->mysql(1452, fn () => LotValuationRow::query()->create([...$values, 'movement_id' => $other->id]));
        $row = LotValuationRow::query()->create($values);
        $this->assertSame('30000.0000000', $row->exact_amount7);
        $this->mysql(1062, fn () => LotValuationRow::query()->create($values));
    }

    public function test_current_run_pointer_cannot_publish_a_previous_price_version(): void
    {
        $run = LotValuationRun::query()->create($this->runValues(LotValuationRequest::query()->sole()));
        $lot = $this->lots[0]->fresh();
        $lot->update(['current_valuation_run_id' => $run->id]);
        $this->postCost('12000', 'cost-v2');
        $this->assertNull($lot->fresh()->current_valuation_run_id);
        $this->mysql(1452, fn () => Lot::query()->whereKey($lot->id)->update(['current_valuation_run_id' => $run->id]));
    }

    public function test_downgrade_refuses_durable_requests_before_dropping_any_table(): void
    {
        $migration = require database_path('migrations/core/2026_12_02_200000_create_lot_valuation_tables.php');
        try {
            TestSchemaLifecycle::runDdl(TestSandboxLease::acquire()['key'], static function () use ($migration): void {
                $migration->down();
            });
            $this->fail('Expected guarded downgrade.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('Refuse downgrade', $error->getMessage());
        }
        foreach (['lot_valuation_requests', 'lot_valuation_runs', 'lot_valuation_rows'] as $table) {
            $this->assertTrue(Schema::hasTable($table));
        }
        $this->assertSame(1, LotValuationRequest::count());
    }

    private function mysql(int $errno, Closure $mutation): void
    {
        try {
            DB::transaction($mutation);
            $this->fail('Expected MySQL rejection '.$errno);
        } catch (QueryException $error) {
            $this->assertSame($errno, (int) ($error->errorInfo[1] ?? 0));
        }
        $this->assertSame(0, DB::transactionLevel());
        $this->assertSame(1, (int) DB::selectOne('SELECT @@FOREIGN_KEY_CHECKS AS value')->value);
    }
}
