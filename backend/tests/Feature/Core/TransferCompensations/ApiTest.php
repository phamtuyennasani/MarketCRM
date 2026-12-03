<?php

namespace Tests\Feature\Core\TransferCompensations;

use App\Models\Permission;
use App\Models\StockEvent;
use App\Models\TransferCompensation;
use App\Models\TransferCompensationPosting;
use App\Modules\Transfers\Actions\ResolveTransferDifference;
use Tests\Support\AuthenticatesApiDevice;

class ApiTest extends TransferCompensationTestCase
{
    use AuthenticatesApiDevice;

    public function test_two_api_actors_confirm_and_post_the_count_chain_with_readable_child_stock_documents(): void
    {
        $transfer = $this->compensationFixture();
        $base = '/api/v1/transfers/'.$transfer->id.'/compensations';
        $this->authenticateApiDevice($this->destinationOperator);
        $this->getJson('/api/v1/transfers/'.$transfer->id.'/compensation-options?site_id='.$this->destination->id)
            ->assertOk()->assertJsonPath('data.corrections.0.id', $this->correctionLine->id);
        $created = $this->postJson($base, $this->compensationInput($transfer), ['Idempotency-Key' => 'api-compensation-create'])
            ->assertOk()->assertJsonPath('status', 'WAITING')->assertJsonPath('operation', 'transfers.compensation.create')->json();
        $path = $base.'/'.$created['compensation_id'];
        $this->authenticateApiDevice($this->sourceOperator);
        $this->getJson($path)->assertOk()->assertJsonPath('data.compensation.permissions.confirm_source', true)
            ->assertJsonPath('data.compensation.permissions.confirm_destination', false)
            ->assertJsonPath('data.compensation.correction.id', $this->correctionLine->id);
        $this->postJson($path.'/confirm', $this->confirmationInput($transfer, $created, true), ['Idempotency-Key' => 'api-source-confirm'])
            ->assertOk()->assertJsonPath('type', 'TRANSFER_COMPENSATION_CONFIRMATION');
        $this->authenticateApiDevice($this->destinationOperator);
        $this->postJson($path.'/confirm', $this->confirmationInput($transfer, $created, false), ['Idempotency-Key' => 'api-destination-confirm'])
            ->assertOk()->assertJsonPath('status', 'WAITING');
        $preview = $this->postJson($path.'/preview', ['site_id' => $this->destination->id, 'version' => 1])->assertOk()->json('data');
        $result = $this->postJson($path.'/resolve', ['site_id' => $this->destination->id, 'version' => 1, 'preview_token' => $preview['preview_token']],
            ['Idempotency-Key' => 'api-apply-compensation'])->assertOk()->assertJsonPath('status', 'POSTED')->assertJsonCount(3, 'posting_ids')->json();
        $this->getJson($path)->assertOk()->assertJsonPath('data.compensation.status', 'POSTED')
            ->assertJsonPath('data.transfer.totals.transit_qty', '0.000')->assertJsonPath('data.transfer.totals.excess_qty', '0.000')
            ->assertJsonCount(3, 'data.compensation.postings')->assertDontSee('unit_cost', false)->assertDontSee('supplier_id', false);
        $posting = TransferCompensationPosting::query()->where('compensation_id', $result['compensation_id'])->where('stage', 'COUNT_CORRECTION')->sole();
        $this->getJson($path.'/postings/'.$posting->id)->assertOk()->assertJsonPath('data.posting.event_type', 'COUNT_COMPENSATION')
            ->assertJsonPath('data.posting.movements.0.qty_delta', '1.000')->assertJsonPath('data.posting.movements.0.lot_id', $this->lots[0]->id)
            ->assertJsonCount(1, 'data.posting.movements');
        $this->assertSame('0.000', $this->siteQty($this->site));
        $this->assertSame('21.000', $this->siteQty($this->destination));
    }

    public function test_api_waits_without_a_source_shift_and_get_never_applies_the_chain_when_the_shift_becomes_ready(): void
    {
        $transfer = $this->compensationFixture(openSource: false);
        $case = $this->createCompensation($transfer);
        $this->confirmBoth($transfer, $case);
        $this->authenticateApiDevice($this->destinationOperator);
        $path = '/api/v1/transfers/'.$transfer->id.'/compensations/'.$case['compensation_id'];
        $events = StockEvent::count();
        $this->postJson($path.'/resolve', $this->resolveInput($transfer, $case), ['Idempotency-Key' => 'api-wait-source'])
            ->assertOk()->assertJsonPath('status', 'WAITING')->assertJsonCount(0, 'posting_ids')->assertJsonCount(0, 'stock_event_ids');
        $this->getJson($path)->assertOk()->assertJsonPath('data.compensation.ready_to_apply', false);
        $this->openSourceNextPeriod();
        $this->getJson($path)->assertOk()->assertJsonPath('data.compensation.ready_to_apply', true)->assertJsonCount(0, 'data.compensation.postings');
        $this->getJson($path)->assertOk()->assertJsonPath('data.compensation.status', 'WAITING');
        $this->assertSame($events, StockEvent::count());
        $this->postJson($path.'/resolve', $this->resolveInput($transfer, $case), ['Idempotency-Key' => 'api-resume-source'])
            ->assertOk()->assertJsonPath('status', 'POSTED');
        $this->assertSame($events + 3, StockEvent::count());
    }

    public function test_api_replay_and_lookup_use_current_parent_read_scope_after_write_revoke_and_endpoint_reassignment(): void
    {
        $transfer = $this->compensationFixture();
        $case = $this->createCompensation($transfer);
        $this->confirmBoth($transfer, $case);
        $input = $this->resolveInput($transfer, $case);
        $this->authenticateApiDevice($this->destinationOperator);
        $path = '/api/v1/transfers/'.$transfer->id.'/compensations/'.$case['compensation_id'].'/resolve';
        $first = $this->postJson($path, $input, ['Idempotency-Key' => 'api-resolve-once'])->assertOk()->json();
        $this->destinationOperator->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'transfers.reconcile')->sole());
        $lookup = '/api/v1/request-results?operation='.ResolveTransferDifference::OPERATION.'&request_key=api-resolve-once&site_id='.$this->destination->id;
        $events = StockEvent::count();
        $this->postJson($path, $input, ['Idempotency-Key' => 'api-resolve-once'])->assertOk()->assertExactJson($first);
        $this->getJson($lookup)->assertOk()->assertJsonPath('compensation_id', $case['compensation_id']);
        $this->destinationOperator->sites()->detach($this->destination);
        $this->destinationOperator->sites()->attach($this->site);
        $this->postJson($path, $input, ['Idempotency-Key' => 'api-resolve-once'])->assertOk()->assertExactJson($first);
        $this->getJson($lookup)->assertOk()->assertJsonPath('status', 'POSTED');
        $this->destinationOperator->sites()->detach();
        $this->postJson($path, $input, ['Idempotency-Key' => 'api-resolve-once'])->assertForbidden();
        $this->getJson($lookup)->assertForbidden();
        $this->assertSame($events, StockEvent::count());
        $this->assertSame(3, TransferCompensationPosting::count());
    }

    public function test_api_rejects_conflicting_keys_floating_quantities_and_forged_server_state_without_creating_an_intent(): void
    {
        $transfer = $this->compensationFixture();
        $this->authenticateApiDevice($this->destinationOperator);
        $path = '/api/v1/transfers/'.$transfer->id.'/compensations';
        $input = $this->compensationInput($transfer);
        $this->postJson($path, [...$input, 'request_key' => 'different-body-key'], ['Idempotency-Key' => 'header-key'])->assertUnprocessable();
        $this->postJson($path, [...$input, 'qty' => 0.4], ['Idempotency-Key' => 'float-quantity'])->assertUnprocessable();
        $this->postJson($path, [...$input, 'posting_snapshot' => []], ['Idempotency-Key' => 'forged-snapshot'])->assertUnprocessable();
        $this->assertSame(0, TransferCompensation::count());
        $this->assertSame(0, TransferCompensationPosting::count());
    }

    public function test_read_only_endpoint_can_see_the_case_but_cannot_discover_write_options_confirm_preview_or_cancel(): void
    {
        $transfer = $this->compensationFixture();
        $case = $this->createCompensation($transfer);
        $reader = $this->operator($this->site, ['transfers.view']);
        $this->authenticateApiDevice($reader);
        $path = '/api/v1/transfers/'.$transfer->id.'/compensations/'.$case['compensation_id'];
        $this->getJson($path)->assertOk()->assertJsonPath('data.compensation.permissions.confirm_source', false)
            ->assertJsonPath('data.compensation.permissions.confirm_destination', false)->assertJsonCount(0, 'data.compensation.permissions.resolve_sites');
        $base = ['site_id' => $this->site->id, 'version' => 1];
        $this->getJson('/api/v1/transfers/'.$transfer->id.'/compensation-options?site_id='.$this->site->id)->assertForbidden();
        $this->postJson($path.'/confirm', $this->confirmationInput($transfer, $case, true), ['Idempotency-Key' => 'reader-confirm'])->assertForbidden();
        $this->postJson($path.'/preview', $base)->assertForbidden();
        $this->postJson($path.'/cancel', [...$base, 'reason' => 'Không đủ quyền để hủy.'], ['Idempotency-Key' => 'reader-cancel'])->assertForbidden();
        $this->assertSame(0, TransferCompensationPosting::count());
    }
}
