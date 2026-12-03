<?php

namespace Tests\Feature\Core\TransferCompensations;

use App\Models\InventoryAdjustmentLine;
use App\Models\RequestResult;
use App\Models\StockEvent;
use App\Models\TransferCompensation;
use App\Models\TransferCompensationPosting;
use App\Modules\Inventory\Actions\PostStockEvent;
use App\Modules\Transfers\Actions\ConfirmTransferCompensation;
use App\Modules\Transfers\Actions\ResolveTransferDifference;
use Illuminate\Support\Facades\DB;

class BoundaryTest extends TransferCompensationTestCase
{
    public function test_quantity_is_exact_and_positive_and_server_owned_stock_fields_cannot_be_supplied(): void
    {
        $transfer = $this->compensationFixture();
        $input = $this->compensationInput($transfer);
        $events = StockEvent::count();
        $requests = RequestResult::count();
        foreach ([0.4, '0.0001', '0', '-1', '1e0'] as $index => $qty) {
            $this->invalid(fn () => $this->createCompensation($transfer, [...$input, 'qty' => $qty], 'invalid-qty-'.$index));
        }
        foreach (['posting_snapshot' => [], 'stock_event_ids' => [], 'stock_lines' => [], 'status' => 'POSTED'] as $field => $value) {
            $this->invalid(fn () => $this->createCompensation($transfer, [...$input, $field => $value], 'forged-'.$field));
        }
        $this->assertSame(0, TransferCompensation::count());
        $this->assertSame($events, StockEvent::count());
        $this->assertSame($requests, RequestResult::count());
    }

    public function test_count_correction_requires_a_matching_negative_origin_and_available_stock_cannot_attach_an_origin(): void
    {
        $transfer = $this->compensationFixture();
        $input = $this->compensationInput($transfer);
        $this->invalid(fn () => $this->createCompensation($transfer, [...$input, 'correction_of_line_id' => null], 'missing-count-origin'));
        $this->invalid(fn () => $this->createCompensation($transfer, [...$input, 'mode' => 'AVAILABLE_STOCK'], 'unnecessary-count-origin'));
        $other = InventoryAdjustmentLine::factory()->create();
        $this->domain('TRANSFER_COMPENSATION_ORIGIN_INVALID', fn () => $this->createCompensation($transfer,
            [...$input, 'correction_of_line_id' => $other->id], 'another-origin-scope'));
        $this->assertSame(0, TransferCompensation::count());
        $this->assertSame(0, TransferCompensationPosting::count());
    }

    public function test_a_real_positive_count_adjustment_cannot_be_used_as_a_negative_correction_source(): void
    {
        $transfer = $this->compensationFixture(sourceActual: '2');
        $this->assertSame('1.000', $this->correctionLine->qty_delta);
        $this->domain('TRANSFER_COMPENSATION_ORIGIN_INVALID', fn () => $this->createCompensation($transfer));
        $this->assertSame(0, TransferCompensation::count());
        $this->assertSame(0, TransferCompensationPosting::count());
        $this->assertSame('2.000', $this->siteQty($this->site));
    }

    public function test_available_mode_cannot_dispatch_from_zero_source_or_manufacture_a_correction_stage(): void
    {
        $transfer = $this->compensationFixture();
        $input = [...$this->compensationInput($transfer), 'mode' => 'AVAILABLE_STOCK', 'correction_of_line_id' => null];
        $case = $this->createCompensation($transfer, $input);
        $this->confirmBoth($transfer, $case);
        $events = StockEvent::count();
        $result = $this->resolveCompensation($transfer, $case);
        $this->assertSame('WAITING', $result['status']);
        $this->assertContains('SOURCE_STOCK_INSUFFICIENT', array_column($result['wait_reasons'], 'code'));
        $this->assertSame(0, TransferCompensationPosting::count());
        $this->assertSame($events, StockEvent::count());
        $this->assertSame('0.000', $this->siteQty($this->site));
        $this->assertSame('20.000', $this->siteQty($this->destination));
    }

    public function test_two_waiting_intents_cannot_both_consume_the_same_excess_or_negative_adjustment_capacity(): void
    {
        $transfer = $this->compensationFixture();
        $first = $this->createCompensation($transfer, $this->compensationInput($transfer, '0.6', 'FIRST-06'), 'create-first-06');
        $second = $this->createCompensation($transfer, $this->compensationInput($transfer, '0.6', 'SECOND-06'), 'create-second-06');
        $this->confirmBoth($transfer, $first);
        $this->confirmCompensation($transfer, $second, true, 'source-second');
        $this->confirmCompensation($transfer, $second, false, 'destination-second');
        $oldSecondPreview = $this->resolveInput($transfer, $second);
        $this->assertSame('POSTED', $this->resolveCompensation($transfer, $first, 'post-first-06')['status']);
        $events = StockEvent::count();
        $waiting = app(ResolveTransferDifference::class)->handle($this->destinationOperator, $transfer->id, $second['compensation_id'],
            'try-second-06', $oldSecondPreview);
        $this->assertSame('WAITING', $waiting['status']);
        $this->assertContains('EXCESS_QTY_EXCEEDED', array_column($waiting['wait_reasons'], 'code'));
        $this->assertContains('ORIGIN_QTY_EXCEEDED', array_column($waiting['wait_reasons'], 'code'));
        $this->assertSame($events, StockEvent::count());
        $this->assertSame(3, TransferCompensationPosting::count());
        $this->assertSame('20.600', $this->siteQty($this->destination));
    }

    public function test_negative_adjustment_capacity_is_shared_across_transfers_even_when_the_second_excess_is_still_sufficient(): void
    {
        $transfer = $this->compensationFixture(secondTransfer: true);
        $first = $this->createCompensation($transfer, $this->compensationInput($transfer, '0.6', 'TRANSFER-A-06'), 'create-transfer-a');
        $second = $this->createCompensation($this->otherTransfer, $this->compensationInput($this->otherTransfer, '0.6', 'TRANSFER-B-06'), 'create-transfer-b');
        $this->confirmBoth($transfer, $first);
        $this->confirmCompensation($this->otherTransfer, $second, true, 'source-transfer-b');
        $this->confirmCompensation($this->otherTransfer, $second, false, 'destination-transfer-b');
        $oldSecondPreview = $this->resolveInput($this->otherTransfer, $second);
        $this->assertSame('POSTED', $this->resolveCompensation($transfer, $first, 'post-transfer-a')['status']);
        $events = StockEvent::count();
        $waiting = app(ResolveTransferDifference::class)->handle($this->destinationOperator, $this->otherTransfer->id, $second['compensation_id'],
            'try-transfer-b', $oldSecondPreview);
        $this->assertSame('WAITING', $waiting['status']);
        $this->assertContains('ORIGIN_QTY_EXCEEDED', array_column($waiting['wait_reasons'], 'code'));
        $this->assertNotContains('EXCESS_QTY_EXCEEDED', array_column($waiting['wait_reasons'], 'code'));
        $this->assertSame($events, StockEvent::count());
        $this->assertSame(3, TransferCompensationPosting::count());
        $this->assertSame('1.000', $this->otherTransfer->discrepancies()->sole()->unresolved_qty);
    }

    public function test_stale_case_version_forged_basis_and_another_cases_preview_cannot_apply_a_chain(): void
    {
        $transfer = $this->compensationFixture();
        $case = $this->createCompensation($transfer, $this->compensationInput($transfer, '0.4', 'CASE-A'), 'create-case-a');
        $other = $this->createCompensation($transfer, $this->compensationInput($transfer, '0.4', 'CASE-B'), 'create-case-b');
        $input = $this->confirmationInput($transfer, $case, true);
        $this->domain('TRANSFER_COMPENSATION_VERSION_CONFLICT', fn () => app(ConfirmTransferCompensation::class)->handle($this->sourceOperator,
            $transfer->id, $case['compensation_id'], 'stale-case-confirm', [...$input, 'version' => 2]));
        $this->domain('TRANSFER_COMPENSATION_BASIS_CHANGED', fn () => app(ConfirmTransferCompensation::class)->handle($this->sourceOperator,
            $transfer->id, $case['compensation_id'], 'forged-case-basis', [...$input, 'basis_fingerprint' => str_repeat('0', 64)]));
        $this->confirmBoth($transfer, $case);
        $this->confirmCompensation($transfer, $other, true, 'other-source');
        $this->confirmCompensation($transfer, $other, false, 'other-destination');
        $this->domain('TRANSFER_COMPENSATION_PREVIEW_INVALID', fn () => app(ResolveTransferDifference::class)->handle($this->destinationOperator,
            $transfer->id, $case['compensation_id'], 'foreign-preview', $this->resolveInput($transfer, $other)));
        $this->assertSame(0, TransferCompensationPosting::count());
    }

    public function test_an_ordinary_stock_caller_cannot_reuse_a_posted_count_compensation_source_with_a_new_key(): void
    {
        $transfer = $this->compensationFixture();
        $case = $this->createCompensation($transfer);
        $this->confirmBoth($transfer, $case);
        $result = $this->resolveCompensation($transfer, $case);
        $posting = TransferCompensationPosting::query()->where('compensation_id', $result['compensation_id'])->where('stage', 'COUNT_CORRECTION')->sole();
        $event = StockEvent::query()->where('source_document_type', 'TRANSFER_COMPENSATION_POSTING')->where('source_document_id', $posting->id)->sole();
        $lines = $event->movements()->orderBy('line_no')->get()->map(fn ($row): array => $row->only([
            'site_id', 'location_id', 'lot_id', 'condition', 'qty_delta', 'shift_id', 'business_period_id',
        ]))->all();
        $events = StockEvent::count();
        $this->domain('STOCK_SOURCE_LINES_MISMATCH', fn () => DB::transaction(fn () => app(PostStockEvent::class)->post($this->sourceOperator,
            'COUNT_COMPENSATION', 'TRANSFER_COMPENSATION_POSTING', $posting->id, 'ordinary-caller-repost', $lines)));
        $this->assertSame($events, StockEvent::count());
        $this->assertSame('0.000', $this->siteQty($this->site));
        $this->assertSame('21.000', $this->siteQty($this->destination));
    }
}
