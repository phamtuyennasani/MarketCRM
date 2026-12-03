<?php

namespace Tests\Feature\Core\TransferCompensations;

use App\Models\Permission;
use App\Models\RequestResult;
use App\Models\StockEvent;
use App\Models\TransferCompensation;
use App\Models\TransferCompensationConfirmation;
use App\Models\TransferCompensationPosting;
use App\Models\TransferDiscrepancy;
use App\Models\TransferReceiptLine;
use App\Modules\Transfers\Actions\CancelTransferCompensation;
use App\Modules\Transfers\Actions\ResolveTransferDifference;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\DataProvider;

class CommandsTest extends TransferCompensationTestCase
{
    /** @return array<string, array{bool}> */
    public static function confirmationOrders(): array
    {
        return ['source first' => [true], 'destination first' => [false]];
    }

    #[DataProvider('confirmationOrders')]
    public function test_ac47_count_correction_from_zero_source_posts_a_linked_chain_without_rewriting_closed_history(bool $sourceFirst): void
    {
        $transfer = $this->compensationFixture();
        $lineBefore = $transfer->lines()->sole()->getRawOriginal();
        $receiptBefore = TransferReceiptLine::query()->sole()->getRawOriginal();
        $adjustmentBefore = $this->correctionLine->fresh()->getRawOriginal();
        $countBefore = $this->originalCount->fresh()->getRawOriginal();
        $snapshotBefore = $this->originalSnapshot->fresh()->getRawOriginal();
        $lotBefore = $this->lots[0]->fresh()->getRawOriginal();
        $events = StockEvent::count();
        $parentVersion = $transfer->version;
        $this->assertSame('0.000', $this->siteQty($this->site));
        $this->assertSame('20.000', $this->siteQty($this->destination));
        $this->assertSame('0.000', $this->transferState($transfer)['totals']['transit_qty']);
        $this->assertSame('-1.000', $this->correctionLine->qty_delta);

        $case = $this->createCompensation($transfer);
        $first = $this->confirmCompensation($transfer, $case, $sourceFirst);
        $second = $this->confirmCompensation($transfer, $case, ! $sourceFirst);
        $this->assertNotSame($first['confirmation_id'], $second['confirmation_id']);
        $this->assertSame(1, TransferCompensation::query()->sole()->version);
        $this->assertSame($parentVersion, $transfer->fresh()->version);
        $this->assertSame($events, StockEvent::count());
        $this->assertSame(['SOURCE' => true, 'DESTINATION' => true], $this->facts($transfer, $case)['confirmation_valid']);

        $result = $this->resolveCompensation($transfer, $case);
        $this->assertSame('POSTED', $result['status']);
        $this->assertSame(2, $result['version']);
        $this->assertSame($parentVersion + 1, $transfer->fresh()->version);
        $this->assertSame($events + 3, StockEvent::count());
        $this->assertPostedChain($result, true);
        $this->assertSame('0.000', $this->siteQty($this->site));
        $this->assertSame('21.000', $this->siteQty($this->destination));
        $state = $this->transferState($transfer);
        $this->assertSame('0.000', $state['totals']['transit_qty']);
        $this->assertSame('0.000', $state['totals']['excess_qty']);
        $this->assertSame('COMPLETED', $state['derived_status']);
        $this->assertSame('RESOLVED', TransferDiscrepancy::query()->sole()->status);
        $this->assertSame($lineBefore, $transfer->lines()->sole()->getRawOriginal());
        $this->assertSame($receiptBefore, TransferReceiptLine::query()->sole()->getRawOriginal());
        $this->assertSame($adjustmentBefore, $this->correctionLine->fresh()->getRawOriginal());
        $this->assertSame($countBefore, $this->originalCount->fresh()->getRawOriginal());
        $this->assertSame($snapshotBefore, $this->originalSnapshot->fresh()->getRawOriginal());
        $this->assertSame($lotBefore, $this->lots[0]->fresh()->getRawOriginal());
        $this->assertSame(0, Artisan::call('crm:reconcile-inventory'));
    }

    public function test_available_stock_uses_two_events_and_can_receive_the_original_lot_into_hold(): void
    {
        $transfer = $this->compensationFixture(countCorrection: false);
        $input = $this->compensationInput($transfer);
        $input['receipt_condition'] = 'HOLD';
        $case = $this->createCompensation($transfer, $input);
        $this->confirmBoth($transfer, $case);
        $events = StockEvent::count();
        $result = $this->resolveCompensation($transfer, $case);
        $this->assertPostedChain($result, false, condition: 'HOLD');
        $this->assertSame($events + 2, StockEvent::count());
        $this->assertSame(0, StockEvent::query()->where('type', 'COUNT_COMPENSATION')->count());
        $this->assertSame('0.000', $this->siteQty($this->site));
        $this->assertSame('20.000', $this->siteQty($this->destination));
        $this->assertSame('1.000', $this->siteQty($this->destination, 'HOLD'));
        $this->assertSame('COMPLETED', $this->transferState($transfer)['derived_status']);
        $this->assertSame(0, Artisan::call('crm:reconcile-inventory'));
    }

    public function test_ac49_partial_compensation_keeps_the_unresolved_excess_open_until_the_last_fraction_is_posted(): void
    {
        $transfer = $this->compensationFixture();
        $first = $this->createCompensation($transfer, $this->compensationInput($transfer, '0.4', 'COMPENSATE-04'), 'create-04');
        $this->confirmBoth($transfer, $first);
        $this->assertPostedChain($this->resolveCompensation($transfer, $first, 'resolve-04'), true, '0.400');
        $this->assertSame('0.600', TransferDiscrepancy::query()->sole()->unresolved_qty);
        $state = $this->transferState($transfer);
        $this->assertSame('0.000', $state['totals']['transit_qty']);
        $this->assertSame('0.600', $state['totals']['excess_qty']);
        $this->assertSame('DISCREPANCY', $state['derived_status']);
        $second = $this->createCompensation($transfer, $this->compensationInput($transfer, '0.6', 'COMPENSATE-06'), 'create-06');
        $this->confirmCompensation($transfer, $second, true, 'source-06');
        $this->confirmCompensation($transfer, $second, false, 'destination-06');
        $this->assertPostedChain($this->resolveCompensation($transfer, $second, 'resolve-06'), true, '0.600');
        $this->assertSame('0.000', $this->siteQty($this->site));
        $this->assertSame('21.000', $this->siteQty($this->destination));
        $this->assertSame('0.000', TransferDiscrepancy::query()->sole()->unresolved_qty);
        $this->assertSame('COMPLETED', $this->transferState($transfer)['derived_status']);
        $this->assertSame(0, Artisan::call('crm:reconcile-inventory'));
    }

    public function test_a_stable_business_code_cannot_create_another_case_with_a_new_request_key(): void
    {
        $transfer = $this->compensationFixture();
        $input = $this->compensationInput($transfer);
        $case = $this->createCompensation($transfer, $input);
        $this->domain('TRANSFER_COMPENSATION_CODE_CONFLICT', fn () => $this->createCompensation($transfer, $input, 'another-create-key'));
        $this->assertSame(1, TransferCompensation::count());
        $this->assertSame($case['compensation_id'], TransferCompensation::query()->sole()->id);
        $this->assertSame(0, TransferCompensationPosting::count());
    }

    public function test_posted_resolution_replay_survives_shift_close_and_write_revoke_without_repeating_any_stage(): void
    {
        $transfer = $this->compensationFixture();
        $case = $this->createCompensation($transfer);
        $this->confirmBoth($transfer, $case);
        $input = $this->resolveInput($transfer, $case);
        $first = app(ResolveTransferDifference::class)->handle($this->destinationOperator, $transfer->id, $case['compensation_id'], 'resolve-once', $input);
        $this->closeCount($this->approveCount($this->saveCount($this->beginCount('count-after-compensation'), [], 'save-after-compensation')),
            'close-after-compensation');
        $this->destinationOperator->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'transfers.reconcile')->sole());
        $events = StockEvent::count();
        $requests = RequestResult::count();
        $second = app(ResolveTransferDifference::class)->handle($this->destinationOperator, $transfer->id, $case['compensation_id'], 'resolve-once', $input);
        $this->assertSameResult($first, $second);
        $this->assertSame($events, StockEvent::count());
        $this->assertSame($requests, RequestResult::count());
        $this->assertSame(3, TransferCompensationPosting::count());
        $this->assertSame('21.000', $this->siteQty($this->destination));
    }

    public function test_non_posted_intent_can_be_cancelled_with_evidence_without_changing_the_parent_transfer_or_stock(): void
    {
        $transfer = $this->compensationFixture();
        $case = $this->createCompensation($transfer);
        $this->confirmCompensation($transfer, $case, true);
        $events = StockEvent::count();
        $version = $transfer->version;
        $input = ['site_id' => $this->destination->id, 'version' => 1, 'reason' => 'Hai đầu dừng hồ sơ để xác minh thêm chứng từ.'];
        $result = app(CancelTransferCompensation::class)->handle($this->destinationOperator, $transfer->id, $case['compensation_id'], 'cancel-case', $input);
        $this->assertSame('CANCELLED', $result['status']);
        $this->assertSame(2, $result['version']);
        $this->assertSame($version, $transfer->fresh()->version);
        $this->assertSame($events, StockEvent::count());
        $this->assertSame(0, TransferCompensationPosting::count());
        $this->assertSame('1.000', TransferDiscrepancy::query()->sole()->unresolved_qty);
        $this->assertSame(1, TransferCompensationConfirmation::count());
        $this->domain('TRANSFER_COMPENSATION_STATE_INVALID', fn () => $this->resolveCompensation($transfer, $case, 'resolve-cancelled'));
    }
}
