<?php

namespace Tests\Feature\Core\TransferResolutions;

use App\Models\Permission;
use App\Models\StockEvent;
use App\Models\TransferResolution;
use App\Models\TransferReturnReceipt;
use App\Modules\Transfers\Actions\ReceiveTransferReturn;
use Tests\Support\AuthenticatesApiDevice;

class ApiTest extends TransferResolutionTestCase
{
    use AuthenticatesApiDevice;

    public function test_create_and_two_source_receipts_expose_the_persisted_return_and_exact_quantities(): void
    {
        $transfer = $this->returnFixture();
        $this->authenticateApiDevice($this->actor);
        $base = '/api/v1/transfers/'.$transfer->id.'/resolutions';
        $created = $this->postJson($base, $this->returnInput($transfer), ['Idempotency-Key' => 'api-return-create'])
            ->assertOk()->assertJsonPath('operation', 'transfers.return.create')->assertJsonPath('status', 'PENDING_RECEIPT')
            ->assertJsonPath('reserved_qty', '1.000')->assertJsonPath('stock_event_id', null)->json();
        $path = $base.'/'.$created['resolution_id'];
        $first = $this->postJson($path.'/receipts', $this->returnReceiptInput($transfer, $created, '0.4', 'api-scale-04'),
            ['Idempotency-Key' => 'api-return-04'])->assertOk()->assertJsonPath('operation', 'transfers.return.receive')
            ->assertJsonPath('status', 'PARTIALLY_RECEIVED')->assertJsonPath('received_qty', '0.400')->assertJsonPath('reserved_qty', '0.600')->json();
        $this->postJson($path.'/receipts', $this->returnReceiptInput($transfer, $first, '0.6', 'api-scale-06', 'HOLD'),
            ['Idempotency-Key' => 'api-return-06'])->assertOk()->assertJsonPath('status', 'RECEIVED')
            ->assertJsonPath('received_qty', '1.000')->assertJsonPath('reserved_qty', '0.000');
        $this->getJson($path)->assertOk()->assertJsonPath('data.resolution.code', 'RETURN-ONE')
            ->assertJsonPath('data.transfer.totals.transit_qty', '0.000')->assertJsonCount(2, 'data.resolution.receipts')
            ->assertJsonPath('data.resolution.receipts.0.receipt_ref', 'api-scale-04')
            ->assertJsonPath('data.resolution.receipts.1.condition', 'HOLD')->assertJsonPath('data.resolution.permissions.receive', false)
            ->assertDontSee('unit_cost', false)->assertDontSee('supplier_id', false)->assertDontSee('source_manifest', false);
        $this->assertSame('0.400', $this->siteQty($this->site));
        $this->assertSame('0.600', $this->siteQty($this->site, 'HOLD'));
        $this->assertSame('19.000', $this->siteQty($this->destination));
    }

    public function test_api_confirmation_then_close_preserves_partial_receipt_and_remaining_transit(): void
    {
        $transfer = $this->returnFixture();
        $resolution = $this->reserveReturn($transfer);
        $partial = $this->receiveReturn($transfer, $resolution, '0.4');
        $this->authenticateApiDevice($this->actor);
        $path = '/api/v1/transfers/'.$transfer->id.'/resolutions/'.$resolution['resolution_id'];
        $confirmation = $this->postJson($path.'/confirm-remainder', $this->confirmationInput($transfer, $partial),
            ['Idempotency-Key' => 'api-source-confirm'])->assertOk()->assertJsonPath('operation', 'transfers.return.confirm-remainder')->json();
        $events = StockEvent::count();
        $this->postJson($path.'/close-remainder', $this->closeRemainderInput($transfer, $partial, $confirmation['confirmation_id']),
            ['Idempotency-Key' => 'api-destination-close'])->assertOk()->assertJsonPath('operation', 'transfers.return.close-remainder')
            ->assertJsonPath('status', 'CLOSED_WITH_REMAINDER')->assertJsonPath('received_qty', '0.400')->assertJsonPath('stock_event_id', null);
        $this->getJson($path)->assertOk()->assertJsonPath('data.resolution.released_qty', '0.600')
            ->assertJsonPath('data.resolution.closure.confirmation_id', $confirmation['confirmation_id'])
            ->assertJsonPath('data.transfer.totals.transit_qty', '0.600')->assertJsonPath('data.transfer.totals.free_qty', '0.600')
            ->assertJsonPath('data.transfer.totals.return_released_qty', '0.600')
            ->assertJsonPath('data.transfer.lines.0.return_released_qty', '0.600');
        $this->assertSame($events, StockEvent::count());
    }

    public function test_receive_replay_and_lookup_survive_write_revoke_but_still_require_current_transfer_read_access(): void
    {
        $transfer = $this->returnFixture();
        $resolution = $this->reserveReturn($transfer);
        $input = $this->returnReceiptInput($transfer, $resolution, '0.4');
        $this->authenticateApiDevice($this->actor);
        $path = '/api/v1/transfers/'.$transfer->id.'/resolutions/'.$resolution['resolution_id'].'/receipts';
        $first = $this->postJson($path, $input, ['Idempotency-Key' => 'api-return-once'])->assertOk()->json();
        $this->actor->roles()->sole()->permissions()->detach(Permission::where('code', 'transfers.receive')->sole());
        $this->postJson($path, [...$input, 'request_key' => 'api-return-once'])->assertOk()->assertExactJson($first);
        $this->getJson('/api/v1/request-results?operation='.ReceiveTransferReturn::OPERATION.'&request_key=api-return-once&site_id='.$this->site->id)
            ->assertOk()->assertJsonPath('resolution_id', $resolution['resolution_id']);
        $this->postJson($path, $this->returnReceiptInput($transfer, $first, '0.1', 'new-scale'), ['Idempotency-Key' => 'api-return-new'])
            ->assertForbidden();
        $this->actor->sites()->detach($this->site);
        $this->postJson($path, $input, ['Idempotency-Key' => 'api-return-once'])->assertOk()->assertExactJson($first);
        $this->getJson('/api/v1/request-results?operation='.ReceiveTransferReturn::OPERATION.'&request_key=api-return-once&site_id='.$this->site->id)
            ->assertOk()->assertJsonPath('resolution_id', $resolution['resolution_id']);
        $this->actor->sites()->detach();
        $this->postJson($path, $input, ['Idempotency-Key' => 'api-return-once'])->assertForbidden();
        $this->getJson('/api/v1/request-results?operation='.ReceiveTransferReturn::OPERATION.'&request_key=api-return-once&site_id='.$this->site->id)
            ->assertForbidden();
        $this->assertSame(1, TransferReturnReceipt::count());
        $this->assertSame('0.400', $this->siteQty($this->site));
    }

    public function test_header_body_mismatch_and_forged_server_owned_fields_do_not_create_a_reservation(): void
    {
        $transfer = $this->returnFixture();
        $this->authenticateApiDevice($this->actor);
        $path = '/api/v1/transfers/'.$transfer->id.'/resolutions';
        $input = $this->returnInput($transfer);
        $events = StockEvent::count();
        $this->postJson($path, [...$input, 'request_key' => 'body-key'], ['Idempotency-Key' => 'header-key'])->assertUnprocessable();
        $this->postJson($path, [...$input, 'reserved_qty' => '100'], ['Idempotency-Key' => 'forged-counter'])->assertUnprocessable();
        $this->postJson($path, [...$input, 'qty' => 0.4], ['Idempotency-Key' => 'float-return'])->assertUnprocessable();
        $this->assertSame(0, TransferResolution::count());
        $this->assertSame($events, StockEvent::count());
    }

    public function test_read_only_destination_cannot_receive_or_confirm_on_behalf_of_the_source(): void
    {
        $transfer = $this->returnFixture();
        $resolution = $this->reserveReturn($transfer);
        $reader = $this->endpointActor($this->destination, ['transfers.view']);
        $this->authenticateApiDevice($reader);
        $path = '/api/v1/transfers/'.$transfer->id.'/resolutions/'.$resolution['resolution_id'];
        $this->getJson($path)->assertOk()->assertJsonPath('data.transfer.source_context', null)
            ->assertJsonPath('data.resolution.permissions.receive', false)->assertJsonPath('data.resolution.permissions.confirm', false)
            ->assertJsonPath('data.resolution.permissions.close', false)->assertDontSee('unit_cost', false);
        $this->postJson($path.'/receipts', $this->returnReceiptInput($transfer, $resolution), ['Idempotency-Key' => 'wrong-endpoint-receipt'])->assertForbidden();
        $this->postJson($path.'/confirm-remainder', $this->confirmationInput($transfer, $resolution), ['Idempotency-Key' => 'wrong-endpoint-confirm'])->assertForbidden();
        $reader->sites()->detach();
        $this->getJson($path)->assertForbidden();
        $this->assertSame(0, TransferReturnReceipt::count());
    }
}
