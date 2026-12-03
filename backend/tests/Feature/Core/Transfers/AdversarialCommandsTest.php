<?php

namespace Tests\Feature\Core\Transfers;

use App\Models\AuditLog;
use App\Models\NotificationEvent;
use App\Models\RequestResult;
use App\Models\TransferReceipt;
use App\Modules\Transfers\Actions\DispatchTransfer;
use App\Modules\Transfers\Actions\PreviewTransferReceipt;
use App\Modules\Transfers\Actions\ReceiveTransfer;
use App\Modules\Transfers\Notifications\TransferNotifications;
use App\Support\Clock\Clock;
use App\Support\Errors\DomainError;
use DateTimeImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Tests\Unit\Shared\FrozenClock;

class AdversarialCommandsTest extends TransferTestCase
{
    public function test_ac59_dispatch_and_receipt_keep_three_decimal_net_kilograms_without_subtracting_tare(): void
    {
        $this->transferStock(['12.350']);
        $transfer = $this->createTransfer('12.350');
        $this->dispatchTransfer($transfer);
        $this->assertSame('12.350', $this->transferState($transfer)['totals']['transit_qty']);
        $this->receiveTransfer($transfer, $this->receiptInput($transfer, '12.350'));

        $this->assertSame('0.000', $this->siteQty($this->site));
        $this->assertSame('12.350', $this->siteQty($this->destination));
        $this->assertSame('12.350', TransferReceipt::query()->sole()->total_accepted_qty);
        $this->assertSame('0.000', $this->transferState($transfer)['totals']['transit_qty']);
        $this->assertSame(0, Artisan::call('crm:reconcile-inventory'));
    }

    public function test_ac23_new_request_key_cannot_record_the_same_weighing_reference_twice(): void
    {
        $this->transferStock();
        $transfer = $this->createTransfer();
        $this->dispatchTransfer($transfer);
        $first = $this->receiveTransfer($transfer, $this->receiptInput($transfer, '12', 'same-weighing'));
        $input = $this->confirmedReceipt($transfer, $this->receiptInput($transfer, '8', 'same-weighing'));
        $before = $this->ledgerCounts();

        try {
            app(ReceiveTransfer::class)->handle($this->actor, $transfer->id, 'duplicate-weighing-new-key', $input);
            $this->fail('The same business weighing cannot be posted with another request key.');
        } catch (DomainError $error) {
            $this->assertSame('TRANSFER_RECEIPT_REF_CONFLICT', $error->errorCode);
            $this->assertSame($first['document_id'], $error->details['document_id']);
        }

        $this->assertSame($before, $this->ledgerCounts());
        $this->assertSame('12.000', $this->siteQty($this->destination));
        $this->assertSame('8.000', $this->transferState($transfer)['totals']['transit_qty']);
        $this->assertSame(0, Artisan::call('crm:reconcile-inventory'));
    }

    public function test_receipt_replay_survives_closed_shift_and_expired_preview_without_posting_again(): void
    {
        $this->transferStock();
        $transfer = $this->createTransfer();
        $this->dispatchTransfer($transfer);
        $input = $this->confirmedReceipt($transfer, $this->receiptInput($transfer));
        $first = app(ReceiveTransfer::class)->handle($this->actor, $transfer->id, 'receipt-lost-response', $input);
        $this->site = $this->destination;
        $this->shift = $this->destinationShift;
        $this->closeCount($this->approveCount($this->saveCount($this->beginCount())));
        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-03T10:00:00Z')));
        $before = $this->ledgerCounts();

        $again = app(ReceiveTransfer::class)->handle($this->actor, $transfer->id, 'receipt-lost-response', $input);

        $this->assertSameResult($first, $again);
        $this->assertSame($before, $this->ledgerCounts());
        $this->assertSame(1, TransferReceipt::query()->count());
        $this->assertSame('20.000', $this->siteQty($this->destination));
        $this->assertSame(0, Artisan::call('crm:reconcile-inventory'));
    }

    public function test_expired_dispatch_preview_rejects_new_request_without_stock_or_result(): void
    {
        $this->transferStock();
        $transfer = $this->createTransfer();
        $input = $this->confirmedDispatch($transfer);
        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-02T10:05:00.123456Z')));
        $before = $this->ledgerCounts();

        $this->domain('TRANSFER_PREVIEW_EXPIRED', fn () => app(DispatchTransfer::class)->handle(
            $this->actor, $transfer->id, 'expired-dispatch', $input,
        ));

        $this->assertSame($before, $this->ledgerCounts());
        $this->assertSame('DRAFT', $transfer->fresh()->status);
        $this->assertSame('20.000', $this->siteQty($this->site));
        $this->assertFalse(RequestResult::query()->where('request_key', 'expired-dispatch')->exists());
    }

    public function test_preview_cannot_be_reused_for_another_transfer_or_changed_receipt_amount(): void
    {
        $this->transferStock();
        $transfer = $this->createTransfer('10');
        $other = $this->createTransfer('10', key: 'other-transfer');
        $input = $this->confirmedDispatch($transfer);
        $this->domain('TRANSFER_PREVIEW_INVALID', fn () => app(DispatchTransfer::class)->handle(
            $this->actor, $other->id, 'forged-transfer-token', $input,
        ));
        $this->assertSame('DRAFT', $other->fresh()->status);
        $this->dispatchTransfer($transfer);
        $receipt = $this->confirmedReceipt($transfer, $this->receiptInput($transfer, '5'));
        $receipt['lines'][0]['declared_qty'] = '6';
        $receipt['lines'][0]['allocations'][0]['qty'] = '6';
        $before = $this->ledgerCounts();

        $this->domain('TRANSFER_PREVIEW_INVALID', fn () => app(ReceiveTransfer::class)->handle(
            $this->actor, $transfer->id, 'changed-receipt-token', $receipt,
        ));

        $this->assertSame($before, $this->ledgerCounts());
        $this->assertSame('0.000', $this->siteQty($this->destination));
    }

    public function test_ac23_receipt_above_remaining_transit_cannot_be_accepted_as_sellable(): void
    {
        $this->transferStock();
        $transfer = $this->createTransfer();
        $this->dispatchTransfer($transfer);
        $this->receiveTransfer($transfer, $this->receiptInput($transfer, '12'));
        $before = $this->ledgerCounts();

        $this->domain('TRANSFER_FREE_QTY_EXCEEDED', fn () => app(PreviewTransferReceipt::class)->handle(
            $this->actor, $transfer->id, $this->receiptInput($transfer, '9', 'weigh-too-much'),
        ));

        $this->assertSame($before, $this->ledgerCounts());
        $this->assertSame('12.000', $this->siteQty($this->destination));
        $this->assertSame('8.000', $this->transferState($transfer)['totals']['transit_qty']);
    }

    public function test_receipt_fault_after_outbox_rolls_back_allocations_excess_ledger_and_result_then_retries_once(): void
    {
        $this->transferStock();
        $transfer = $this->createTransfer();
        $this->dispatchTransfer($transfer);
        $input = $this->receiptInput($transfer, '21');
        $input['lines'][0]['allocations'][0]['qty'] = '20';
        $input['lines'][0] += ['observed_location' => 'Khu cân riêng', 'reason' => 'Chờ xác minh một kg thừa'];
        $input = $this->confirmedReceipt($transfer, $input);
        $before = $this->ledgerCounts();
        $version = $transfer->version;
        $hook = 'eloquent.created: '.AuditLog::class;
        Event::listen($hook, function (AuditLog $audit): void {
            if ($audit->operation === 'transfers.receipt.post' && $audit->action === 'transfers.receipt.post') {
                $this->assertSame(1, NotificationEvent::query()->where('type', TransferNotifications::RECEIVED)->count());
                $this->assertSame(1, DB::table('transfer_discrepancies')->count());
                throw new RuntimeException('Receipt fault after stock and outbox writes.');
            }
        });
        try {
            app(ReceiveTransfer::class)->handle($this->actor, $transfer->id, 'retry-failed-receipt', $input);
            $this->fail('The audit fault must roll back the entire receipt.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Receipt fault after stock and outbox writes.', $exception->getMessage());
        } finally {
            Event::forget($hook);
        }

        $this->assertSame($before, $this->ledgerCounts());
        $this->assertSame($version, $transfer->fresh()->version);
        $this->assertSame('20.000', $this->transferState($transfer)['totals']['transit_qty']);
        $this->assertSame('0.000', $this->siteQty($this->destination));
        $this->assertDatabaseCount('transfer_receipt_allocations', 0);
        $this->assertDatabaseCount('transfer_discrepancies', 0);

        $first = app(ReceiveTransfer::class)->handle($this->actor, $transfer->id, 'retry-failed-receipt', $input);
        $again = app(ReceiveTransfer::class)->handle($this->actor, $transfer->id, 'retry-failed-receipt', $input);
        $this->assertSameResult($first, $again);
        $this->assertSame('20.000', $this->siteQty($this->destination));
        $this->assertSame(1, TransferReceipt::query()->count());
        $this->assertDatabaseCount('transfer_discrepancies', 1);
        $this->assertSame(0, Artisan::call('crm:reconcile-inventory'));
    }

    /** @return array<string, int> */
    private function ledgerCounts(): array
    {
        $counts = [];
        foreach (['stock_events', 'stock_movements', 'stock_balances', 'request_results', 'audit_logs', 'notification_events',
            'transfers', 'transfer_receipts', 'transfer_receipt_lines', 'transfer_receipt_allocations', 'transfer_discrepancies'] as $table) {
            $counts[$table] = DB::table($table)->count();
        }

        return $counts;
    }
}
