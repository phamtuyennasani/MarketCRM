<?php

namespace Tests\Feature\Core\TransferResolutions;

use App\Models\Lot;
use App\Models\Site;
use App\Models\TransferCompensation;
use App\Models\TransferCompensationConfirmation;
use App\Models\TransferCompensationPosting;
use App\Models\TransferDiscrepancy;
use App\Models\User;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CompensationSchemaTest extends TestCase
{
    use CompensationSchemaFixtures;

    public function test_waiting_case_needs_no_shift_and_requires_a_valid_mode_quantity_and_posting_snapshot(): void
    {
        $case = $this->compensation()->fresh();
        $this->assertSame('WAITING', $case->status);
        $this->assertSame([], $case->wait_reasons);
        $this->assertNull($case->applied_at);
        $this->assertNull($case->posting_snapshot);
        foreach ([['qty' => '0'], ['mode' => 'COUNT_CORRECTION'], ['mode' => 'UNKNOWN'], ['receipt_condition' => 'DESTROY'],
            ['status' => 'POSTED'], ['status' => 'CANCELLED'], ['plan_version' => 0], ['version' => 0], ['reason' => ' '], ['wait_reasons' => ['site' => 'not-a-list']]] as $changes) {
            $this->rejectCompensation(fn () => $case->fresh()->update($changes), 3819);
        }
        $case->update(['status' => 'POSTING', 'applied_by' => $case->created_by,
            'applied_at' => '2026-12-02 12:01:02.123456', 'posting_snapshot' => ['source' => 'checked']]);
        $this->assertSame('123456', $case->fresh()->applied_at->format('u'));
        $case->update(['status' => 'POSTED']);
        $this->assertSame('POSTED', $case->fresh()->status);
        $cancelled = $this->compensation();
        $cancelled->update(['status' => 'CANCELLED', 'cancelled_by' => $cancelled->created_by,
            'cancelled_at' => '2026-12-02 12:01:02.123456', 'cancellation_reason' => 'Đã xác minh không áp dụng hồ sơ này']);
        $this->assertSame('CANCELLED', $cancelled->fresh()->status);
        $this->rejectCompensation(fn () => $cancelled->fresh()->update(['cancellation_reason' => ' ']), 3819);
    }

    public function test_case_reference_and_composite_foreign_keys_keep_the_original_excess_line_lot_and_endpoints(): void
    {
        $case = $this->compensation()->fresh();
        $duplicate = $case->getAttributes();
        unset($duplicate['id'], $duplicate['discrepancy_type'], $duplicate['correction_condition'], $duplicate['wait_reasons']);
        $this->rejectCompensation(fn () => TransferCompensation::query()->create($duplicate), 1062);
        $other = $this->compensation();
        $this->assertSame($case->code, $other->code);
        $this->assertNotSame($case->transfer_line_id, $other->transfer_line_id);
        $this->rejectCompensation(fn () => $case->fresh()->update(['lot_id' => Lot::factory()->create()->id]), 1452);
        $short = TransferDiscrepancy::factory()->create();
        $this->rejectCompensation(fn () => $case->fresh()->update(['discrepancy_id' => $short->id]), 1452);
        $third = Site::factory()->create();
        $this->rejectCompensation(fn () => $case->fresh()->update(['site_id' => $third->id]), 3819);
        $this->rejectCompensation(fn () => $case->fresh()->update(['source_site_id' => $third->id]), 1452);
    }

    public function test_correction_mode_references_the_same_source_lot_product_and_sellable_bucket(): void
    {
        $case = $this->compensation(true);
        $this->assertNotNull($case->correction_of_line_id);
        $this->assertSame($case->source_site_id, $case->correctionOfLine->site_id);
        $this->assertSame($case->lot_id, $case->correctionOfLine->lot_id);
        $this->rejectCompensation(fn () => $case->fresh()->update(['mode' => 'AVAILABLE_STOCK']), 3819);
        $this->rejectCompensation(fn () => $case->fresh()->update(['correction_of_line_id' => null]), 3819);
        $other = $this->compensation(true);
        $this->rejectCompensation(fn () => $case->fresh()->update(['correction_of_line_id' => $other->correction_of_line_id]), 1452);
        $hold = $this->correctionLine($case->discrepancy, 'HOLD');
        $this->rejectCompensation(fn () => $case->fresh()->update(['correction_of_line_id' => $hold->id]), 1452);
    }

    public function test_confirmation_sequence_is_per_endpoint_and_only_the_matching_endpoint_site_can_confirm(): void
    {
        $case = $this->compensation();
        $source = $this->compensationConfirmation($case)->fresh();
        $destination = $this->compensationConfirmation($case, 'DESTINATION');
        $second = $this->compensationConfirmation($case, 'SOURCE', 2);
        $this->assertSame(2, $second->sequence);
        $this->assertSame('123456', $source->confirmed_at->format('u'));
        $duplicate = $source->getAttributes();
        unset($duplicate['id'], $duplicate['source_site_id'], $duplicate['destination_site_id']);
        $this->rejectCompensation(fn () => TransferCompensationConfirmation::query()->create($duplicate), 1062);
        $this->rejectCompensation(fn () => $source->fresh()->update(['site_id' => $destination->site_id]), 1452);
        foreach ([['endpoint' => 'OTHER'], ['sequence' => 0], ['plan_version' => 0], ['basis_fingerprint' => 'invalid'], ['proof_note' => ' ']] as $changes) {
            $this->rejectCompensation(fn () => $source->fresh()->update($changes), 3819);
        }
        $this->assertNull($destination->fresh()->source_site_id);
        $this->assertSame($case->destination_site_id, $destination->fresh()->destination_site_id);
    }

    public function test_posting_binds_both_confirmations_to_the_same_case_and_correct_side_actor(): void
    {
        $case = $this->compensation();
        $attributes = $this->compensationPostingAttributes($case);
        $posting = TransferCompensationPosting::query()->create($attributes);
        $other = $this->compensation();
        $otherSource = $this->compensationConfirmation($other);
        $this->rejectCompensation(fn () => $posting->fresh()->update(['source_confirmation_id' => $otherSource->id]), 1452);
        $this->rejectCompensation(fn () => $posting->fresh()->update(['source_confirmation_id' => $attributes['destination_confirmation_id']]), 1452);
        $this->rejectCompensation(fn () => $posting->fresh()->update(['posted_by' => User::factory()->create()->id]), 1452);
        $this->rejectCompensation(fn () => TransferCompensationPosting::query()->create([...$attributes, 'code' => 'ANOTHER-CODE']), 1062);
        $this->assertSame('SOURCE', $posting->fresh()->posting_endpoint);
        $this->assertSame($attributes['source_confirmation_id'], $posting->fresh()->posting_confirmation_id);
    }

    public function test_posting_cannot_change_the_case_quantity_condition_stage_mode_or_shift_endpoint(): void
    {
        $case = $this->compensation();
        $attributes = $this->compensationPostingAttributes($case);
        $posting = TransferCompensationPosting::query()->create($attributes);
        $this->rejectCompensation(fn () => $posting->fresh()->update(['qty' => '0.999']), 1452);
        $this->rejectCompensation(fn () => $posting->fresh()->update(['condition' => 'HOLD']), 3819);
        $this->rejectCompensation(fn () => $posting->fresh()->update(['stage' => 'COUNT_CORRECTION']), 1452);
        $this->rejectCompensation(fn () => $posting->fresh()->update(['site_id' => $case->destination_site_id]), 1452);
        foreach ([['stage' => 'UNKNOWN'], ['version' => 2], ['status' => 'DRAFT']] as $changes) {
            $this->rejectCompensation(fn () => $posting->fresh()->update($changes), 3819);
        }
        $receiptCase = $this->compensation();
        $receipt = TransferCompensationPosting::query()->create($this->compensationPostingAttributes($receiptCase, 'SUPPLEMENT_RECEIPT'));
        $this->assertSame('DESTINATION', $receipt->fresh()->posting_endpoint);
        $this->assertSame('HOLD', $receipt->condition);
        $this->rejectCompensation(fn () => $receipt->fresh()->update(['condition' => 'SELLABLE']), 1452);
        $correctionCase = $this->compensation(true);
        $correction = TransferCompensationPosting::query()->create($this->compensationPostingAttributes($correctionCase, 'COUNT_CORRECTION'));
        $this->assertSame('COUNT_CORRECTION', $correction->fresh()->required_mode);
    }

    public function test_schema_preserves_uuid_decimal_timestamp_precision_and_restricts_referenced_history(): void
    {
        foreach (['transfer_compensations', 'transfer_compensation_confirmations', 'transfer_compensation_postings'] as $table) {
            foreach (DB::select('SELECT COLUMN_NAME, DATA_TYPE, CHARACTER_MAXIMUM_LENGTH, CHARACTER_SET_NAME, COLLATION_NAME, NUMERIC_PRECISION, NUMERIC_SCALE, DATETIME_PRECISION FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', [$table]) as $column) {
                if ($column->COLUMN_NAME === 'id' || str_ends_with($column->COLUMN_NAME, '_id') || in_array($column->COLUMN_NAME, ['created_by', 'posted_by', 'confirmed_by', 'applied_by', 'cancelled_by'], true)) {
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
        $case = $this->compensation();
        $confirmation = $this->compensationConfirmation($case);
        $this->rejectCompensation(fn () => $case->delete(), 1451);
        $this->rejectCompensation(fn () => $confirmation->confirmer->delete(), 1451);
    }

    private function rejectCompensation(Closure $write, int $errno): void
    {
        try {
            $write();
            $this->fail('MySQL must reject invalid compensation schema data.');
        } catch (QueryException $error) {
            $this->assertSame($errno, (int) ($error->errorInfo[1] ?? 0), $error->getMessage());
        }
    }
}
