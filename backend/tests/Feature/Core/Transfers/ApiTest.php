<?php

namespace Tests\Feature\Core\Transfers;

use App\Models\Permission;
use App\Models\Reason;
use App\Models\Role;
use App\Models\Site;
use App\Models\StockEvent;
use App\Models\Transfer;
use App\Models\TransferDiscrepancy;
use App\Models\TransferReceipt;
use App\Models\User;
use Tests\Support\AuthenticatesApiDevice;

class ApiTest extends TransferTestCase
{
    use AuthenticatesApiDevice;

    public function test_draft_create_update_cancel_contract_never_moves_stock(): void
    {
        $this->transferStock();
        $this->authenticateApiDevice($this->actor);
        $before = StockEvent::count();
        $input = ['source_site_id' => $this->site->id, 'destination_site_id' => $this->destination->id,
            'lines' => [['lot_id' => $this->lots[0]->id, 'qty' => '12']]];
        $created = $this->postJson('/api/v1/transfers', $input, ['Idempotency-Key' => 'api-create'])->assertOk()
            ->assertJsonPath('operation', 'transfers.create')->assertJsonPath('status', 'DRAFT')->json();
        $id = $created['document_id'];
        $input['lines'][0]['qty'] = '15';
        $updated = $this->patchJson('/api/v1/transfers/'.$id, [...$input, 'version' => 1], ['Idempotency-Key' => 'api-update'])->assertOk()
            ->assertJsonPath('version', 2)->json();
        $this->getJson('/api/v1/transfers/'.$id)->assertOk()->assertJsonPath('data.lines.0.planned_qty', '15.000')
            ->assertJsonPath('data.source_site.name', $this->site->name)->assertJsonMissingPath('data.lines.0.lot.unit_cost');
        $this->postJson('/api/v1/transfers/'.$id.'/cancel', ['version' => $updated['version'], 'reason' => 'Không còn nhu cầu chuyển'], ['Idempotency-Key' => 'api-cancel'])
            ->assertOk()->assertJsonPath('operation', 'transfers.cancel')->assertJsonPath('status', 'CANCELLED');
        $this->assertSame($before, StockEvent::count());
        $this->assertSame('20.000', $this->siteQty($this->site));
    }

    public function test_dispatch_receive_reports_one_weighing_with_sellable_hold_and_unverified_excess(): void
    {
        $this->transferStock();
        $transfer = $this->createTransfer();
        $this->authenticateApiDevice($this->actor);
        $dispatch = ['version' => $transfer->version, 'expected_shift_id' => $this->shift];
        $preview = $this->postJson('/api/v1/transfers/'.$transfer->id.'/dispatch/preview', $dispatch)->assertOk()
            ->assertJsonPath('data.totals.total_qty', '20.000')->assertJsonPath('data.lines.0.lot_code', 'SALE-LOT-1')->json('data');
        $this->postJson('/api/v1/transfers/'.$transfer->id.'/dispatch', [...$dispatch, 'preview_token' => $preview['preview_token']], ['Idempotency-Key' => 'api-dispatch'])
            ->assertOk()->assertJsonPath('operation', 'transfers.dispatch');
        $transfer->refresh();
        $input = $this->receiptInput($transfer, '21');
        $input['lines'][0] += ['observed_location' => 'Khu cân chưa xác minh', 'reason' => 'Số cân cao hơn nguồn xuất'];
        $input['lines'][0]['allocations'] = [['condition' => 'SELLABLE', 'qty' => '12'], ['condition' => 'HOLD', 'qty' => '8']];
        $receipt = $this->postJson('/api/v1/transfers/'.$transfer->id.'/receipts/preview', $input)->assertOk()
            ->assertJsonPath('data.totals.total_declared_qty', '21.000')->assertJsonPath('data.totals.total_accepted_qty', '20.000')
            ->assertJsonPath('data.totals.total_excess_qty', '1.000')->json('data');
        $this->postJson('/api/v1/transfers/'.$transfer->id.'/receipts', [...$input, 'preview_token' => $receipt['preview_token']], ['Idempotency-Key' => 'api-receipt'])
            ->assertOk()->assertJsonPath('operation', 'transfers.receipt.post');
        $this->getJson('/api/v1/transfers/'.$transfer->id)->assertOk()->assertJsonPath('data.receipts.0.lines.0.declared_qty', '21.000')
            ->assertJsonCount(2, 'data.receipts.0.lines.0.allocations')->assertJsonPath('data.totals.transit_qty', '0.000')
            ->assertJsonPath('data.totals.excess_qty', '1.000')->assertJsonPath('data.discrepancies.0.type', 'EXCESS');
        $this->assertSame('12.000', $this->siteQty($this->destination));
        $this->assertSame('8.000', $this->siteQty($this->destination, 'HOLD'));
        $this->assertSame(1, TransferReceipt::count());
    }

    public function test_inspection_creates_short_without_movement_and_transit_waste_is_explicit(): void
    {
        $this->transferStock();
        $transfer = $this->createTransfer();
        $this->dispatchTransfer($transfer);
        $this->receiveTransfer($transfer, $this->receiptInput($transfer, '18'));
        $this->authenticateApiDevice($this->actor);
        $before = StockEvent::count();
        $this->postJson('/api/v1/transfers/'.$transfer->id.'/inspections', ['version' => $transfer->version,
            'expected_shift_id' => $this->destinationShift, 'reason' => 'Đã kiểm toàn bộ, còn thiếu hai kg'], ['Idempotency-Key' => 'api-inspection'])
            ->assertOk()->assertJsonPath('operation', 'transfers.inspection.complete');
        $this->assertSame($before, StockEvent::count());
        $short = TransferDiscrepancy::sole();
        $this->getJson('/api/v1/transfer-discrepancies/'.$short->id)->assertOk()->assertJsonPath('data.type', 'SHORT')->assertJsonPath('data.unresolved_qty', '2.000');
        $reason = Reason::factory()->create(['type' => 'WASTE']);
        $input = ['version' => $transfer->fresh()->version, 'responsibility_site_id' => $this->site->id, 'expected_shift_id' => $this->shift,
            'transfer_line_id' => $short->transfer_line_id, 'discrepancy_id' => $short->id, 'qty' => '2', 'reason_id' => $reason->id];
        $preview = $this->postJson('/api/v1/transfers/'.$transfer->id.'/transit-wastes/preview', $input)->assertOk()->json('data');
        $this->postJson('/api/v1/transfers/'.$transfer->id.'/transit-wastes', [...$input, 'preview_token' => $preview['preview_token']], ['Idempotency-Key' => 'api-waste'])
            ->assertOk()->assertJsonPath('operation', 'transfers.transit-waste.post');
        $this->getJson('/api/v1/transfer-discrepancies/'.$short->id)->assertOk()->assertJsonPath('data.status', 'RESOLVED')
            ->assertJsonPath('data.links.0.type', 'TRANSIT_WASTE')->assertJsonPath('data.links.0.qty', '2.000');
        $this->assertSame('0.000', $this->siteQty($this->site));
        $this->assertSame('18.000', $this->siteQty($this->destination));
    }

    public function test_receipt_replay_header_body_and_lookup_require_current_endpoint_read_after_write_revoke(): void
    {
        $this->transferStock();
        $transfer = $this->createTransfer();
        $this->dispatchTransfer($transfer);
        $input = $this->confirmedReceipt($transfer, $this->receiptInput($transfer));
        $this->authenticateApiDevice($this->actor);
        $path = '/api/v1/transfers/'.$transfer->id.'/receipts';
        $first = $this->postJson($path, $input, ['Idempotency-Key' => 'api-receipt-once'])->assertOk()->json();
        $this->actor->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'transfers.receive')->sole());
        $this->postJson($path, [...$input, 'request_key' => 'api-receipt-once'])->assertOk()->assertExactJson($first);
        $this->getJson('/api/v1/request-results?operation=transfers.receipt.post&request_key=api-receipt-once&site_id='.$this->destination->id)
            ->assertOk()->assertJsonPath('document_id', $first['document_id']);
        $this->postJson($path, $input, ['Idempotency-Key' => 'api-receipt-new'])->assertForbidden();
        $this->actor->sites()->detach();
        $this->postJson($path, $input, ['Idempotency-Key' => 'api-receipt-once'])->assertForbidden();
        $this->assertSame(1, TransferReceipt::count());
    }

    public function test_read_is_scoped_to_either_endpoint_and_never_exposes_other_endpoint_shift_or_cost(): void
    {
        $this->transferStock();
        $transfer = $this->createTransfer();
        $this->dispatchTransfer($transfer);
        $reader = $this->reader($this->destination);
        $this->authenticateApiDevice($reader);
        $response = $this->getJson('/api/v1/transfers/'.$transfer->id)->assertOk()->assertJsonPath('data.source_context', null)
            ->assertJsonPath('data.destination_context.shift.id', $this->destinationShift)->assertJsonPath('data.permissions.dispatch', false);
        foreach (['unit_cost', 'supplier_id', 'source_manifest', 'private_path'] as $hidden) {
            $response->assertDontSee($hidden, false);
        }
        $this->getJson('/api/v1/transfers?site_id='.$this->destination->id.'&direction=INCOMING')->assertOk()->assertJsonPath('pagination.total', 1);
        $this->getJson('/api/v1/transfers?site_id='.$this->site->id)->assertForbidden();
        $reader->sites()->detach();
        $this->getJson('/api/v1/transfers/'.$transfer->id)->assertForbidden();
    }

    public function test_source_catalog_lists_other_active_destinations_without_requiring_destination_assignment(): void
    {
        $this->transferStock();
        $other = Site::factory()->create();
        Site::factory()->create(['is_active' => false]);
        $this->actor->sites()->detach($this->destination);
        $this->authenticateApiDevice($this->actor);
        $options = $this->getJson('/api/v1/transfer-options?site_id='.$this->site->id)->assertOk()
            ->assertJsonPath('data.lots.0.available_qty', '20.000')->assertJsonMissingPath('data.lots.0.unit_cost')->json('data');
        $this->assertContains($this->destination->id, array_column($options['destinations'], 'id'));
        $this->assertContains($other->id, array_column($options['destinations'], 'id'));
        $this->assertNotContains($this->site->id, array_column($options['destinations'], 'id'));
        $this->getJson('/api/v1/transfer-options?site_id='.$this->site->id.'&include_cost=true')->assertUnprocessable();
    }

    public function test_invalid_filters_and_strict_receipt_shapes_cannot_broaden_scope_or_write(): void
    {
        $this->transferStock();
        $transfer = $this->createTransfer();
        $this->dispatchTransfer($transfer);
        $this->authenticateApiDevice($this->actor);
        foreach (['', '?site_id='.$this->site->id.'&direction=SIDEWAYS', '?site_id='.$this->site->id.'&from_at=2026-02-30T00:00:00Z', '?site_id='.$this->site->id.'&cost=true'] as $query) {
            $this->getJson('/api/v1/transfers'.$query)->assertUnprocessable();
        }
        $this->getJson('/api/v1/transfers?site_id='.$this->site->id.'&search=%25')->assertOk()->assertJsonPath('pagination.total', 0);
        $input = $this->receiptInput($transfer);
        $input['inspection_completed'] = 'false';
        $this->postJson('/api/v1/transfers/'.$transfer->id.'/receipts/preview', $input)->assertUnprocessable();
        $input = $this->receiptInput($transfer);
        $input['lines'][0]['declared_qty'] = 20;
        $this->postJson('/api/v1/transfers/'.$transfer->id.'/receipts/preview', $input)->assertUnprocessable();
        $input = $this->receiptInput($transfer);
        $input['lines'][0]['allocations'][] = ['condition' => 'SELLABLE', 'qty' => '1'];
        $this->postJson('/api/v1/transfers/'.$transfer->id.'/receipts/preview', $input)->assertUnprocessable();
        $this->assertSame(0, TransferReceipt::count());
    }

    public function test_inactive_historical_endpoint_remains_readable_but_cannot_receive_new_stock(): void
    {
        $this->transferStock();
        $transfer = $this->createTransfer();
        $this->dispatchTransfer($transfer);
        $this->destination->update(['is_active' => false]);
        $this->authenticateApiDevice($this->actor);
        $this->getJson('/api/v1/transfers/'.$transfer->id)->assertOk()->assertJsonPath('data.permissions.receive', false);
        $this->postJson('/api/v1/transfers/'.$transfer->id.'/receipts/preview', $this->receiptInput($transfer))->assertConflict();
        $this->assertSame(0, TransferReceipt::count());
    }

    public function test_source_only_sender_and_destination_only_receiver_write_only_at_their_endpoint(): void
    {
        $this->transferStock();
        $this->actor->sites()->detach($this->destination);
        $this->authenticateApiDevice($this->actor);
        $created = $this->postJson('/api/v1/transfers', ['source_site_id' => $this->site->id, 'destination_site_id' => $this->destination->id,
            'lines' => [['lot_id' => $this->lots[0]->id, 'qty' => '20']]], ['Idempotency-Key' => 'source-only-create'])->assertOk()->json();
        $transfer = Transfer::findOrFail($created['document_id']);
        $dispatch = $this->confirmedDispatch($transfer);
        $this->postJson('/api/v1/transfers/'.$transfer->id.'/dispatch', $dispatch, ['Idempotency-Key' => 'source-only-dispatch'])->assertOk();
        $transfer->refresh();
        $this->postJson('/api/v1/transfers/'.$transfer->id.'/receipts/preview', $this->receiptInput($transfer))->assertForbidden();
        $receiver = $this->reader($this->destination);
        $receiver->roles()->sole()->permissions()->attach(Permission::where('code', 'transfers.receive')->sole());
        $this->authenticateApiDevice($receiver);
        $input = $this->receiptInput($transfer);
        $preview = $this->postJson('/api/v1/transfers/'.$transfer->id.'/receipts/preview', $input)->assertOk()->json('data');
        $this->postJson('/api/v1/transfers/'.$transfer->id.'/receipts', [...$input, 'preview_token' => $preview['preview_token']],
            ['Idempotency-Key' => 'destination-only-receipt'])->assertOk();
        $this->getJson('/api/v1/transfers/'.$transfer->id)->assertOk()->assertJsonPath('data.status', 'COMPLETED');
        $this->assertSame('20.000', $this->siteQty($this->destination));
    }

    private function reader(Site $site): User
    {
        $reader = User::factory()->create();
        $role = Role::factory()->create();
        $role->permissions()->sync(Permission::query()->where('code', 'transfers.view')->pluck('id'));
        $reader->roles()->attach($role);
        $reader->sites()->attach($site);

        return $reader;
    }
}
