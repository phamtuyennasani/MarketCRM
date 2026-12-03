<?php

namespace Tests\Feature\Core\TransferResolutions;

use App\Models\AuditLog;
use App\Models\NotificationEvent;
use App\Modules\Transfers\Actions\ReceiveTransferReturn;
use App\Modules\Transfers\Notifications\TransferReturnNotifications;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use RuntimeException;

class AtomicityTest extends TransferResolutionTestCase
{
    public function test_fault_after_return_stock_and_outbox_rolls_back_reservation_short_and_receipt_then_retries_once(): void
    {
        $transfer = $this->returnFixture();
        $resolution = $this->reserveReturn($transfer);
        $input = $this->returnReceiptInput($transfer, $resolution, '0.4', 'one-physical-weighing', 'HOLD');
        $before = $this->counts();
        $state = $this->transferState($transfer);
        $version = $transfer->fresh()->version;
        $hook = 'eloquent.created: '.AuditLog::class;
        Event::listen($hook, function (AuditLog $audit): void {
            if ($audit->operation === 'transfers.return.receive' && $audit->action === 'transfers.return.receive') {
                $this->assertDatabaseCount('transfer_return_receipts', 1);
                $this->assertSame(1, NotificationEvent::query()->where('type', TransferReturnNotifications::RECEIVED)->count());
                throw new RuntimeException('Return failure after stock and outbox.');
            }
        });
        try {
            app(ReceiveTransferReturn::class)->handle($this->actor, $transfer->id, $resolution['resolution_id'], 'atomic-return', $input);
            $this->fail('An audit failure must roll back the complete return receipt.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Return failure after stock and outbox.', $exception->getMessage());
        } finally {
            Event::forget($hook);
        }
        $this->assertSame($before, $this->counts());
        $this->assertSame($version, $transfer->fresh()->version);
        $this->assertSame($state, $this->transferState($transfer));
        $this->assertSame('0.000', $this->siteQty($this->site));
        $result = app(ReceiveTransferReturn::class)->handle($this->actor, $transfer->id, $resolution['resolution_id'], 'atomic-return', $input);
        $replay = app(ReceiveTransferReturn::class)->handle($this->actor, $transfer->id, $resolution['resolution_id'], 'atomic-return', $input);
        $this->assertSameResult($result, $replay);
        $this->assertDatabaseCount('transfer_return_receipts', 1);
        $this->assertSame('0.400', $result['received_qty']);
        $this->assertSame('0.600', $result['reserved_qty']);
        $this->assertReturnMovement($result['stock_event_id'], '0.400', 'HOLD');
        $this->assertSame(0, Artisan::call('crm:reconcile-inventory'));
    }

    /** @return array<string, int> */
    private function counts(): array
    {
        $result = [];
        foreach (['stock_events', 'stock_movements', 'stock_balances', 'request_results', 'audit_logs', 'notification_events',
            'transfer_resolutions', 'transfer_return_receipts', 'transfer_return_confirmations', 'transfer_return_closures', 'transfer_discrepancy_links'] as $table) {
            $result[$table] = DB::table($table)->count();
        }

        return $result;
    }
}
