<?php

namespace Tests\Feature\Core\TransferResolutions;

use App\Models\Lot;
use App\Models\TransferDiscrepancy;
use App\Models\TransferResolution;
use App\Models\TransferReturnClosure;
use App\Models\TransferReturnReceipt;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SchemaTest extends TestCase
{
    use ReturnSchemaFixtures;

    public function test_resolution_tracks_reserved_received_and_released_quantities_with_valid_terminal_states(): void
    {
        $resolution = $this->resolution();
        foreach ([['qty' => '0'], ['reserved_qty' => '0'], ['released_qty' => '-0.001'], ['status' => 'RECEIVED'], ['version' => 0], ['reason' => '  ']] as $changes) {
            $this->reject(fn () => $resolution->fresh()->update($changes), 3819);
        }
        $resolution->update(['received_qty' => '0.400', 'reserved_qty' => '0.600', 'status' => 'PARTIALLY_RECEIVED']);
        $this->reject(fn () => $resolution->fresh()->update(['status' => 'CANCELLED']), 3819);
        $resolution->update(['reserved_qty' => '0', 'released_qty' => '0.600', 'status' => 'CLOSED_WITH_REMAINDER']);
        $this->assertSame('0.600', $resolution->fresh()->released_qty);
        $this->assertSame('0.400', $resolution->fresh()->received_qty);
    }

    public function test_resolution_business_reference_and_composite_foreign_keys_reject_another_lot_or_excess(): void
    {
        $resolution = $this->resolution();
        $duplicate = $resolution->getAttributes();
        unset($duplicate['id'], $duplicate['discrepancy_type']);
        $this->reject(fn () => TransferResolution::query()->create($duplicate), 1062);
        $other = $this->resolution();
        $this->assertSame($resolution->code, $other->code);
        $this->assertNotSame($resolution->transfer_line_id, $other->transfer_line_id);
        $lot = Lot::factory()->create();
        $this->reject(fn () => $resolution->fresh()->update(['lot_id' => $lot->id]), 1452);
        $excess = TransferDiscrepancy::factory()->excess()->create();
        $this->reject(fn () => $resolution->fresh()->update(['discrepancy_id' => $excess->id]), 1452);
        $shift = $this->sourceShift($resolution);
        $this->reject(fn () => $resolution->fresh()->update(['site_id' => $shift->site_id, 'shift_id' => $shift->id,
            'business_period_id' => $shift->business_period_id]), 3819);
    }

    public function test_return_receipt_has_one_stable_weighing_reference_and_only_the_original_source_can_receive(): void
    {
        $resolution = $this->resolution();
        $attributes = $this->receiptAttributes($resolution);
        $receipt = TransferReturnReceipt::query()->create($attributes);
        $this->assertSame('0.400', $receipt->fresh()->qty);
        $this->assertSame('123456', $receipt->fresh()->posted_at->format('u'));
        $this->reject(fn () => TransferReturnReceipt::query()->create([...$attributes, 'code' => 'DIFFERENT-CODE']), 1062);
        $this->reject(fn () => $receipt->fresh()->update(['site_id' => $resolution->site_id, 'shift_id' => $resolution->shift_id,
            'business_period_id' => $resolution->business_period_id]), 1452);
        foreach ([['qty' => '0'], ['condition' => 'DESTROY'], ['status' => 'DRAFT'], ['version' => 2], ['source_fingerprint' => 'invalid']] as $changes) {
            $this->reject(fn () => $receipt->fresh()->update($changes), 3819);
        }
    }

    public function test_remainder_closure_uses_a_confirmation_for_the_same_resolution_and_destination(): void
    {
        $resolution = $this->resolution();
        $confirmation = $this->confirmation($resolution);
        $this->reject(fn () => $confirmation->fresh()->update(['shift_version' => 0]), 3819);
        $this->reject(fn () => $confirmation->fresh()->update(['site_id' => $resolution->site_id,
            'shift_id' => $resolution->shift_id, 'business_period_id' => $resolution->business_period_id]), 1452);
        $other = $this->resolution();
        $otherConfirmation = $this->confirmation($other);
        $attributes = $this->closureAttributes($resolution, $otherConfirmation);
        $this->reject(fn () => TransferReturnClosure::query()->create($attributes), 1452);
        $closure = TransferReturnClosure::query()->create($this->closureAttributes($resolution, $confirmation));
        $this->reject(fn () => TransferReturnClosure::query()->create($this->closureAttributes($resolution, $confirmation)), 1062);
        $shift = $this->sourceShift($resolution);
        $this->reject(fn () => $closure->fresh()->update(['site_id' => $shift->site_id, 'shift_id' => $shift->id,
            'business_period_id' => $shift->business_period_id]), 1452);
    }

    public function test_return_schema_keeps_exact_uuid_quantity_time_precision_and_restricts_history_deletion(): void
    {
        foreach (['transfer_resolutions', 'transfer_return_receipts', 'transfer_return_confirmations', 'transfer_return_closures'] as $table) {
            foreach (DB::select('SELECT COLUMN_NAME, DATA_TYPE, CHARACTER_MAXIMUM_LENGTH, CHARACTER_SET_NAME, COLLATION_NAME, NUMERIC_PRECISION, NUMERIC_SCALE, DATETIME_PRECISION FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', [$table]) as $column) {
                if ($column->COLUMN_NAME === 'id' || str_ends_with($column->COLUMN_NAME, '_id') || in_array($column->COLUMN_NAME, ['created_by', 'posted_by', 'confirmed_by', 'closed_by'], true)) {
                    $this->assertSame('char', $column->DATA_TYPE);
                    $this->assertSame(36, $column->CHARACTER_MAXIMUM_LENGTH);
                    $this->assertSame('ascii', $column->CHARACTER_SET_NAME);
                    $this->assertSame('ascii_bin', $column->COLLATION_NAME);
                }
                if ($column->DATA_TYPE === 'decimal') {
                    $this->assertSame(18, $column->NUMERIC_PRECISION);
                    $this->assertSame(3, $column->NUMERIC_SCALE);
                }
                if (str_ends_with($column->COLUMN_NAME, '_at')) {
                    $this->assertSame(6, $column->DATETIME_PRECISION);
                }
            }
            foreach (DB::select('SELECT DELETE_RULE, UPDATE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME=?', [$table]) as $key) {
                $this->assertSame('RESTRICT', $key->DELETE_RULE);
                $this->assertSame('RESTRICT', $key->UPDATE_RULE);
            }
        }
    }

    private function reject(Closure $write, int $errno): void
    {
        try {
            $write();
            $this->fail('MySQL must reject invalid return-to-source schema data.');
        } catch (QueryException $error) {
            $this->assertSame($errno, (int) ($error->errorInfo[1] ?? 0), $error->getMessage());
        }
    }
}
