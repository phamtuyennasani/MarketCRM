<?php

namespace Tests\Feature\Payments\Transfers;

use App\Models\CashSession;
use App\Models\Permission;
use App\Models\Reason;
use App\Models\Shift;
use App\Models\StockCount;
use App\Models\StockEvent;
use App\Models\Transfer;
use App\Models\TransferDiscrepancy;
use App\Modules\Inventory\Actions\BeginStockCount;
use App\Modules\Inventory\Actions\CancelStockCount;
use App\Modules\Transfers\Actions\CloseTransferReturnRemainder;
use App\Modules\Transfers\Actions\CompleteTransferInspection;
use App\Modules\Transfers\Actions\ConfirmTransferReturnRemainder;
use App\Modules\Transfers\Actions\CreateTransferReturn;
use App\Modules\Transfers\Actions\DispatchTransfer;
use App\Modules\Transfers\Actions\PreviewTransitWaste;
use App\Modules\Transfers\Actions\ReceiveTransfer;
use App\Modules\Transfers\Actions\ReceiveTransferReturn;
use App\Modules\Transfers\Actions\RecordTransitWaste;
use App\Modules\Transfers\Actions\ResolveTransferDifference;
use App\Modules\Transfers\Queries\TransferCompensationQuery;
use App\Modules\Transfers\Queries\TransferQuery;
use App\Modules\Transfers\Queries\TransferReturnQuery;
use PHPUnit\Framework\Attributes\DataProvider;

final class CashTransferTest extends CashTransferTestCase
{
    /** @return array<string,array{bool,bool}> */
    public static function endpointModes(): array
    {
        return ['cash to stock' => [true, false], 'stock to cash' => [false, true], 'cash to cash' => [true, true]];
    }

    #[DataProvider('endpointModes')]
    public function test_public_cash_and_mixed_endpoints_dispatch_receive_and_compensate_without_money_changes(bool $sourceCash, bool $destinationCash): void
    {
        $this->sourceCash = $sourceCash;
        $this->destinationCash = $destinationCash;
        $transfer = $this->compensationFixture(countCorrection: false);
        $money = $this->financialDigest();
        $line = $transfer->lines()->sole()->getRawOriginal();
        $this->assertSame('1.000', $this->siteQty($this->site));
        $this->assertSame('20.000', $this->siteQty($this->destination));
        $this->assertSame('1.000', $this->transferState($transfer)['totals']['excess_qty']);
        $case = $this->createCompensation($transfer);
        $this->confirmBoth($transfer, $case);
        $query = app(TransferCompensationQuery::class)->show($this->actor, $transfer->id, $case['compensation_id']);
        $this->assertTrue($query['compensation']['ready_to_apply']);
        $this->assertSame([], $query['compensation']['wait_reasons']);
        $input = $this->resolveInput($transfer, $case);
        $result = app(ResolveTransferDifference::class)->handle($this->destinationOperator,
            $transfer->id, $case['compensation_id'], 'cash-transfer-resolve', $input);
        $this->assertPostedChain($result, false);
        $this->assertSame('0.000', $this->siteQty($this->site));
        $this->assertSame('21.000', $this->siteQty($this->destination));
        $this->assertSame('0.000', $this->transferState($transfer)['totals']['excess_qty']);
        $this->assertSame('0.000', $this->transferState($transfer)['totals']['transit_qty']);
        $this->assertSame('COMPLETED', $this->transferState($transfer)['derived_status']);
        $this->assertSame($line, $transfer->lines()->sole()->getRawOriginal());
        $events = StockEvent::count();
        $this->assertSameResult($result, app(ResolveTransferDifference::class)->handle(
            $this->destinationOperator, $transfer->id, $case['compensation_id'], 'cash-transfer-resolve', $input));
        $this->assertSame($events, StockEvent::count());
        $this->assertSame($money, $this->financialDigest());
        $this->assertAllReconcile();
    }

    public function test_cash_partial_return_and_confirmed_release_keep_transit_and_queries_consistent(): void
    {
        $this->transferStock();
        $money = $this->financialDigest();
        $transfer = $this->createTransfer();
        $this->dispatchTransfer($transfer);
        $receipt = $this->receiptInput($transfer, '15');
        $receipt['inspection_completed'] = true;
        $receipt['notes'] = 'Đã kiểm xong, còn năm kg chưa nhận.';
        $this->receiveTransfer($transfer, $receipt);
        $short = TransferDiscrepancy::query()->where('type', 'SHORT')->sole();
        $this->assertTrue(app(TransferQuery::class)->show($this->actor, $transfer->id)['permissions']['return']);
        $resolution = app(CreateTransferReturn::class)->handle($this->actor, $transfer->id, 'cash-return-create', [
            'type' => 'RETURN_TO_SOURCE', 'version' => $transfer->fresh()->version, 'expected_shift_id' => $this->destinationShift,
            'code' => 'CASH-RETURN', 'transfer_line_id' => $short->transfer_line_id, 'discrepancy_id' => $short->id,
            'qty' => '5', 'handed_over_by' => 'Người giao hàng thực tế', 'reason' => 'Gửi phần chưa nhận về nguồn.',
        ]);
        $view = app(TransferReturnQuery::class)->show($this->actor, $transfer->id, $resolution['resolution_id']);
        $this->assertSame(['receive' => true, 'confirm' => true, 'close' => true], $view['resolution']['permissions']);
        $partial = app(ReceiveTransferReturn::class)->handle($this->actor, $transfer->id, $resolution['resolution_id'], 'cash-return-receive', [
            'version' => $transfer->fresh()->version, 'resolution_version' => $resolution['resolution_version'], 'expected_shift_id' => $this->shift,
            'receipt_ref' => 'CASH-RETURN-WEIGH', 'qty' => '3', 'condition' => 'SELLABLE', 'notes' => 'Nguồn đã cân ba kg thực nhận.',
        ]);
        $confirmation = app(ConfirmTransferReturnRemainder::class)->handle($this->actor, $transfer->id, $resolution['resolution_id'], 'cash-return-confirm', [
            'version' => $transfer->fresh()->version, 'resolution_version' => $partial['resolution_version'], 'expected_shift_id' => $this->shift,
            'proof_note' => 'Xác minh hai kg còn lại chưa về nguồn.',
        ]);
        $view = app(TransferReturnQuery::class)->show($this->actor, $transfer->id, $resolution['resolution_id']);
        $this->assertTrue($view['resolution']['confirmations'][0]['current']);
        $input = ['version' => $transfer->fresh()->version, 'resolution_version' => $partial['resolution_version'],
            'expected_shift_id' => $this->destinationShift, 'confirmation_id' => $confirmation['confirmation_id'], 'reason' => 'Đóng phần chưa nhận, giữ TRANSIT để đối soát.'];
        $events = StockEvent::count();
        $closed = app(CloseTransferReturnRemainder::class)->handle($this->actor, $transfer->id, $resolution['resolution_id'], 'cash-return-close', $input);
        $this->assertSame('CLOSED_WITH_REMAINDER', $closed['status']);
        $this->assertSame('3.000', $closed['received_qty']);
        $this->assertSame('0.000', $closed['reserved_qty']);
        $this->assertSame($events, StockEvent::count());
        $this->assertSame('3.000', $this->siteQty($this->site));
        $this->assertSame('15.000', $this->siteQty($this->destination));
        $state = $this->transferState($transfer)['totals'];
        $this->assertSame('2.000', $state['transit_qty']);
        $this->assertSame('2.000', $state['free_qty']);
        $this->assertSame('2.000', $state['short_qty']);
        $this->assertSameResult($closed, app(CloseTransferReturnRemainder::class)->handle($this->actor, $transfer->id, $resolution['resolution_id'], 'cash-return-close', $input));
        $this->assertSame($money, $this->financialDigest());
        $this->assertAllReconcile();
    }

    public function test_cash_inspection_and_explicit_transit_waste_change_only_stock(): void
    {
        $this->transferStock();
        $money = $this->financialDigest();
        $transfer = $this->createTransfer();
        $this->dispatchTransfer($transfer);
        $this->receiveTransfer($transfer, $this->receiptInput($transfer, '19'));
        $query = app(TransferQuery::class)->show($this->actor, $transfer->id);
        $this->assertTrue($query['permissions']['inspection']);
        $this->assertEqualsCanonicalizing([$this->site->id, $this->destination->id], $query['permissions']['waste_sites']);
        app(CompleteTransferInspection::class)->handle($this->actor, $transfer->id, 'cash-inspection', [
            'version' => $transfer->fresh()->version, 'expected_shift_id' => $this->destinationShift, 'reason' => 'Đã kiểm, thiếu một kg cần xác minh.',
        ]);
        $transfer->refresh();
        $short = TransferDiscrepancy::query()->where('type', 'SHORT')->sole();
        $reason = Reason::factory()->create(['type' => 'WASTE']);
        $input = ['version' => $transfer->version, 'expected_shift_id' => $this->shift, 'responsibility_site_id' => $this->site->id,
            'transfer_line_id' => $short->transfer_line_id, 'discrepancy_id' => $short->id, 'qty' => '1', 'reason_id' => $reason->id];
        $input['preview_token'] = app(PreviewTransitWaste::class)->handle($this->actor, $transfer->id, $input)['preview_token'];
        $waste = app(RecordTransitWaste::class)->handle($this->actor, $transfer->id, 'cash-transit-waste', $input);
        $this->assertSameResult($waste, app(RecordTransitWaste::class)->handle($this->actor, $transfer->id, 'cash-transit-waste', $input));
        $this->assertSame('19.000', $this->siteQty($this->destination));
        $this->assertSame('0.000', $this->transferState($transfer)['totals']['transit_qty']);
        $this->assertSame('COMPLETED', $this->transferState($transfer)['derived_status']);
        $this->assertSame('RESOLVED', $short->fresh()->status);
        $this->assertSame($money, $this->financialDigest());
        $this->assertAllReconcile();
    }

    public function test_cash_receipt_still_rechecks_counting_and_revoked_permission_after_preview(): void
    {
        $this->transferStock();
        $cash = CashSession::query()->orderBy('id')->get()->map(fn (CashSession $row): array => $row->only(['id', 'opening_amount', 'posted_balance', 'version', 'last_sequence', 'status']))->all();
        $transfer = $this->createTransfer();
        $this->dispatchTransfer($transfer);
        $input = $this->confirmedReceipt($transfer, $this->receiptInput($transfer));
        $counted = app(BeginStockCount::class)->handle($this->actor, 'cash-transfer-count', ['site_id' => $this->destination->id,
            'expected_shift_id' => $this->destinationShift, 'version' => Shift::query()->whereKey($this->destinationShift)->sole()->version]);
        $events = StockEvent::count();
        $countingMoney = $this->financialDigest();
        $this->domain('SHIFT_COUNTING', fn () => app(ReceiveTransfer::class)->handle($this->actor, $transfer->id, 'cash-receive-after-count', $input));
        $this->assertDatabaseMissing('request_results', ['request_key' => 'cash-receive-after-count']);
        $this->assertSame($countingMoney, $this->financialDigest());
        $this->assertFalse(app(TransferQuery::class)->show($this->actor, $transfer->id)['permissions']['receive']);
        $count = StockCount::query()->whereKey($counted['document_id'])->sole();
        app(CancelStockCount::class)->handle($this->actor, $count->id, 'cash-transfer-cancel-count', ['version' => $count->version]);
        $money = $this->financialDigest();
        $this->assertSame($cash, CashSession::query()->orderBy('id')->get()->map(fn (CashSession $row): array => $row->only(['id', 'opening_amount', 'posted_balance', 'version', 'last_sequence', 'status']))->all());
        $role = $this->actor->roles()->sole();
        $permission = Permission::query()->where('code', 'transfers.receive')->sole();
        $role->permissions()->detach($permission);
        $this->forbidden(fn () => app(ReceiveTransfer::class)->handle($this->actor, $transfer->id, 'cash-receive-revoked', $input));
        $this->assertDatabaseMissing('request_results', ['request_key' => 'cash-receive-revoked']);
        $this->assertSame($events, StockEvent::count());
        $this->assertSame('20.000', $this->transferState($transfer)['totals']['transit_qty']);
        $this->assertSame($money, $this->financialDigest());
        $this->assertAllReconcile();
    }

    public function test_cash_source_counting_rejects_dispatch_without_claim_or_stock_effect(): void
    {
        $this->transferStock();
        $transfer = $this->createTransfer();
        $input = $this->confirmedDispatch($transfer);
        $this->beginCount('cash-source-count');
        $money = $this->financialDigest();
        $events = StockEvent::count();
        $this->domain('SHIFT_COUNTING', fn () => app(DispatchTransfer::class)->handle($this->actor, $transfer->id, 'cash-dispatch-after-count', $input));
        $this->assertDatabaseMissing('request_results', ['request_key' => 'cash-dispatch-after-count']);
        $this->assertSame('DRAFT', $transfer->fresh()->status);
        $this->assertSame('20.000', $this->siteQty($this->site));
        $this->assertSame($events, StockEvent::count());
        $this->assertFalse(app(TransferQuery::class)->show($this->actor, $transfer->id)['permissions']['dispatch']);
        $this->assertSame($money, $this->financialDigest());
        $this->assertAllReconcile();
    }

    /** @return array<string,mixed> */
    protected function dispatchTransfer(Transfer $transfer, string $key = 'transfer-dispatch'): array
    {
        $this->assertTrue(app(TransferQuery::class)->show($this->actor, $transfer->id)['permissions']['dispatch']);
        $money = $this->financialDigest();
        $result = parent::dispatchTransfer($transfer, $key);
        $this->assertSame($money, $this->financialDigest());
        $this->assertTrue(app(TransferQuery::class)->show($this->actor, $transfer->id)['permissions']['receive']);

        return $result;
    }

    /** @param array<string,mixed>|null $input
     * @return array<string,mixed>
     */
    protected function receiveTransfer(Transfer $transfer, ?array $input = null, string $key = 'transfer-receive'): array
    {
        $money = $this->financialDigest();
        $result = parent::receiveTransfer($transfer, $input, $key);
        $this->assertSame($money, $this->financialDigest());

        return $result;
    }
}
