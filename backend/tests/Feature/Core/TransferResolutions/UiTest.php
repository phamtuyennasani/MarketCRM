<?php

namespace Tests\Feature\Core\TransferResolutions;

use App\Livewire\TransferResolutions\CloseForm;
use App\Livewire\TransferResolutions\ConfirmForm;
use App\Livewire\TransferResolutions\ReceiveForm;
use App\Livewire\TransferResolutions\ReturnForm;
use App\Livewire\TransferResolutions\Show;
use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\RequestResult;
use App\Models\StockEvent;
use App\Models\StockMovement;
use App\Models\Transfer;
use App\Models\TransferDiscrepancy;
use App\Models\TransferResolution;
use App\Models\TransferReturnConfirmation;
use App\Models\TransferReturnReceipt;
use App\Models\User;
use App\Modules\Transfers\Actions\ConfirmTransferReturnRemainder;
use App\Modules\Transfers\Actions\ReceiveTransferReturn;
use Illuminate\Support\Facades\Event;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use RuntimeException;

class UiTest extends TransferResolutionTestCase
{
    public function test_crm_review_then_create_and_source_receipts_are_read_back_with_distinct_stock_states(): void
    {
        $transfer = $this->returnFixture();
        $this->web($this->destination->id);
        $component = $this->createForm($transfer)->call('review')->assertHasNoErrors();
        $code = $component->get('documentRef');
        $component->assertSet('confirmedInput.code', $code)->assertSet('confirmedInput.qty', '1.000');
        $this->assertSame(0, TransferResolution::count());
        $component->call('post')->assertRedirect();
        $resolution = TransferResolution::sole();
        $this->assertSame($code, $resolution->code);
        $this->assertSame('0.000', $this->siteQty($this->site));
        $this->assertSame('1.000', $this->transferState($transfer)['totals']['reserved_qty']);

        $this->web($this->site->id);
        $first = Livewire::test(ReceiveForm::class, ['transfer' => $transfer->id, 'resolution' => $resolution->id])
            ->set('form.qty', '0.4')->set('form.notes', 'Cân lần thứ nhất')->call('review')->assertHasNoErrors();
        $receiptRef = $first->get('documentRef');
        $first->assertSet('confirmedInput.receipt_ref', $receiptRef)->call('post')->assertRedirect();
        $this->assertSame($receiptRef, TransferReturnReceipt::sole()->receipt_ref);
        Livewire::test(ReceiveForm::class, ['transfer' => $transfer->id, 'resolution' => $resolution->id])
            ->set('form.qty', '0.6')->set('form.condition', 'HOLD')->set('form.notes', 'Cân lần hai, cần kiểm tra hàng')
            ->call('review')->assertHasNoErrors()->call('post')->assertRedirect();
        Livewire::test(Show::class, ['transfer' => $transfer->id, 'resolution' => $resolution->id])
            ->assertSee('Nguồn đã nhận đủ')->assertSee('0.400')->assertSee('0.600')->assertSee('Tạm giữ')
            ->assertDontSee('Nguồn nhận một đợt')->assertDontSee('Giá vốn');
        $this->assertSame('0.400', $this->siteQty($this->site));
        $this->assertSame('0.600', $this->siteQty($this->site, 'HOLD'));
        $this->assertSame(2, TransferReturnReceipt::count());
    }

    public function test_crm_source_confirmation_and_destination_close_show_the_remaining_transit_without_new_stock_event(): void
    {
        $transfer = $this->returnFixture();
        $resolution = $this->reserveReturn($transfer);
        $this->receiveReturn($transfer, $resolution, '0.4');
        $this->web($this->site->id);
        Livewire::test(ConfirmForm::class, ['transfer' => $transfer->id, 'resolution' => $resolution['resolution_id']])
            ->set('form.proof_note', 'Nguồn và người giao thống nhất còn 0,6kg chưa nhận')->call('review')->assertHasNoErrors()
            ->call('post')->assertRedirect();
        $confirmation = TransferReturnConfirmation::sole();
        $events = StockEvent::count();
        $this->web($this->destination->id);
        Livewire::test(CloseForm::class, ['transfer' => $transfer->id, 'resolution' => $resolution['resolution_id']])
            ->set('form.confirmation_id', $confirmation->id)->set('form.reason', 'Đóng phiếu trả, tiếp tục đối soát phần chưa về nguồn')
            ->call('review')->assertHasNoErrors()->call('post')->assertRedirect();
        Livewire::test(Show::class, ['transfer' => $transfer->id, 'resolution' => $resolution['resolution_id']])
            ->assertSee('Đã đóng phần chưa nhận')->assertSee('0.600')->assertSee('Chứng từ đóng phần dư');
        $this->assertSame($events, StockEvent::count());
        $this->assertSame('0.600', $this->transferState($transfer)['totals']['transit_qty']);
        $this->assertSame('0.000', $this->transferState($transfer)['totals']['reserved_qty']);
    }

    public function test_return_keeps_the_destination_origin_when_a_legacy_session_site_changes(): void
    {
        $transfer = $this->returnFixture();
        $this->web($this->destination->id);
        $component = $this->createForm($transfer)->call('review')->assertHasNoErrors();
        $payload = $component->get('confirmedInput');
        session()->put('crm.site_id', $this->site->id);
        $component->call('post')->assertRedirect()->assertSet('confirmedInput', $payload)->assertSet('siteId', $this->destination->id);
        $this->assertSame(1, TransferResolution::count());
        $this->assertSame($this->destination->id, TransferResolution::sole()->destination_site_id);
        $this->assertSame('1.000', $this->transferState($transfer)['totals']['reserved_qty']);
    }

    public function test_unknown_create_result_keeps_the_business_code_payload_and_request_key_until_retry(): void
    {
        $transfer = $this->returnFixture();
        $this->web($this->destination->id);
        $component = $this->createForm($transfer)->call('review')->assertHasNoErrors();
        $key = $component->get('requestKey');
        $code = $component->get('documentRef');
        $payload = $component->get('confirmedInput');
        $event = 'eloquent.created: '.AuditLog::class;
        Event::listen($event, fn () => throw new RuntimeException('Injected unknown return creation outcome.'));
        try {
            $component->call('post')->assertSet('pending', true)->assertSet('requestKey', $key)
                ->assertSet('documentRef', $code)->assertSet('confirmedInput', $payload)->assertNotDispatched('crm-command-resolved');
        } finally {
            Event::forget($event);
        }
        $this->assertSame(0, TransferResolution::count());
        $component->call('lookupResult')->assertSet('pending', true)->assertSet('requestKey', $key)->assertSet('confirmedInput', $payload);
        $component->call('retry')->assertRedirect();
        $this->assertSame(1, TransferResolution::count());
        $this->assertSame($code, TransferResolution::sole()->code);
        $this->assertSame('1.000', $this->transferState($transfer)['totals']['reserved_qty']);
    }

    public function test_write_revoke_after_review_stops_the_first_post_without_an_unknown_result_or_a_new_request(): void
    {
        $transfer = $this->returnFixture();
        $this->web($this->destination->id);
        $component = $this->createForm($transfer)->call('review')->assertHasNoErrors();
        $key = $component->get('requestKey');
        $code = $component->get('documentRef');
        $payload = $component->get('confirmedInput');
        $fields = $component->get('form');
        $requests = RequestResult::count();
        $events = StockEvent::count();
        $this->actor->roles()->sole()->permissions()->detach(Permission::where('code', 'transfers.reconcile')->sole());

        $component->call('post')->assertSet('pending', false)->assertSet('needsReview', true)
            ->assertSet('requestKey', $key)->assertSet('documentRef', $code)->assertSet('confirmedInput', $payload)
            ->assertSet('form', $fields)->assertSee('Chưa gửi yêu cầu mới')->assertDispatched('crm-command-resolved');

        $this->assertSame(0, TransferResolution::count());
        $this->assertSame($requests, RequestResult::count());
        $this->assertSame(0, RequestResult::query()->where('request_key', $key)->count());
        $this->assertSame($events, StockEvent::count());
        $this->assertSame('1.000', $this->transferState($transfer)['totals']['free_qty']);
    }

    public function test_pending_return_receipt_retries_an_already_committed_result_after_site_change_and_write_revoke(): void
    {
        $transfer = $this->returnFixture();
        $resolution = $this->reserveReturn($transfer);
        $this->web($this->site->id);
        $component = Livewire::test(ReceiveForm::class, ['transfer' => $transfer->id, 'resolution' => $resolution['resolution_id']])
            ->set('form.qty', '0.4')->call('review')->assertHasNoErrors();
        $key = $component->get('requestKey');
        $payload = $component->get('confirmedInput');
        $ref = $component->get('documentRef');
        $event = 'eloquent.created: '.StockMovement::class;
        Event::listen($event, fn () => throw new RuntimeException('Injected unknown return receipt outcome.'));
        try {
            $component->call('post')->assertSet('pending', true)->assertSet('confirmedInput', $payload)->assertSet('requestKey', $key);
        } finally {
            Event::forget($event);
        }
        $this->assertSame(0, TransferReturnReceipt::count());
        app(ReceiveTransferReturn::class)->handle($this->actor, $transfer->id, $resolution['resolution_id'], $key, $payload);
        $this->actor->roles()->sole()->permissions()->detach(Permission::where('code', 'transfers.receive')->sole());
        session()->put('crm.site_id', $this->destination->id);
        $component->call('retry')->assertRedirect();
        $this->assertSame(1, TransferReturnReceipt::count());
        $this->assertSame($ref, TransferReturnReceipt::sole()->receipt_ref);
        $this->assertSame('0.400', $this->siteQty($this->site));
    }

    public function test_lost_response_before_client_pending_sync_retries_the_committed_receipt_after_write_revoke_and_site_change(): void
    {
        $transfer = $this->returnFixture();
        $resolution = $this->reserveReturn($transfer);
        $this->web($this->site->id);
        $component = Livewire::test(ReceiveForm::class, ['transfer' => $transfer->id, 'resolution' => $resolution['resolution_id']])
            ->set('form.qty', '0.4')->call('review')->assertHasNoErrors()->assertSet('pending', false)
            ->assertSee('dusk="return-retry"', false)->assertSee('dusk="return-lookup"', false);
        $key = $component->get('requestKey');
        $payload = $component->get('confirmedInput');
        $ref = $component->get('documentRef');
        $events = StockEvent::count();
        $movements = StockMovement::count();

        $committed = app(ReceiveTransferReturn::class)->handle($this->actor, $transfer->id, $resolution['resolution_id'], $key, $payload);
        $requests = RequestResult::count();
        $this->actor->roles()->sole()->permissions()->detach(Permission::where('code', 'transfers.receive')->sole());
        session()->put('crm.site_id', $this->destination->id);

        $component->assertSet('pending', false)->call('retry')->assertRedirect()
            ->assertSet('requestKey', $key)->assertSet('confirmedInput', $payload)->assertSet('documentRef', $ref);
        $this->assertSame(1, TransferReturnReceipt::count());
        $this->assertSame($committed['document_id'], TransferReturnReceipt::sole()->id);
        $this->assertSame($ref, TransferReturnReceipt::sole()->receipt_ref);
        $this->assertSame($requests, RequestResult::count());
        $this->assertSame($events + 1, StockEvent::count());
        $this->assertSame($movements + 2, StockMovement::count());
        $this->assertSame('0.400', $this->siteQty($this->site));
        $this->assertSame('0.600', $this->transferState($transfer)['totals']['reserved_qty']);
    }

    public function test_a_new_source_version_keeps_typed_input_and_requires_explicit_re_review(): void
    {
        $transfer = $this->returnFixture();
        $this->web($this->destination->id);
        $component = $this->createForm($transfer)->call('review')->assertHasNoErrors();
        $this->reserveReturn($transfer, '0.4', 'other-return', 'OTHER-RETURN');
        $component->call('post')->assertSet('pending', false)->assertSet('needsReview', true)->assertSet('form.qty', '1');
        $this->assertSame(1, TransferResolution::count());
        $component->call('refreshSource')->assertSet('confirmedInput', [])->assertSet('form.qty', '1')->assertSet('needsReview', false)
            ->set('form.qty', '0.6')->call('review')->assertHasNoErrors()->call('post')->assertRedirect();
        $this->assertSame(2, TransferResolution::count());
        $this->assertSame('1.000', $this->transferState($transfer)['totals']['reserved_qty']);
    }

    public function test_read_only_source_sees_history_but_has_no_write_routes_or_action_links(): void
    {
        $transfer = $this->returnFixture();
        $resolution = $this->reserveReturn($transfer);
        $reader = $this->endpointActor($this->site, ['transfers.view']);
        $this->web($this->site->id, $reader);
        $this->get(route('crm.transfers.returns.show', [$transfer->id, $resolution['resolution_id']]))->assertOk()
            ->assertSee('Nguồn chưa xác nhận lần cân nào')->assertDontSee('Nguồn nhận một đợt')->assertDontSee('Xác minh chưa nhận');
        $this->get(route('crm.transfers.returns.receive', [$transfer->id, $resolution['resolution_id']]))->assertForbidden();
        $this->get(route('crm.transfers.returns.confirm', [$transfer->id, $resolution['resolution_id']]))->assertForbidden();
        $this->get(route('crm.transfers.returns.create', $transfer->id))->assertForbidden();
        $this->assertSame(0, TransferReturnReceipt::count());
    }

    public function test_revoked_source_confirmer_is_not_presented_as_current_in_the_close_form(): void
    {
        $transfer = $this->returnFixture();
        $resolution = $this->reserveReturn($transfer);
        $source = $this->endpointActor($this->site, ['transfers.view', 'transfers.reconcile']);
        $confirmation = app(ConfirmTransferReturnRemainder::class)->handle($source, $transfer->id, $resolution['resolution_id'],
            'ui-confirm-before-revoke', $this->confirmationInput($transfer, $resolution));
        $source->sites()->detach($this->site);
        $this->web($this->destination->id);
        Livewire::test(CloseForm::class, ['transfer' => $transfer->id, 'resolution' => $resolution['resolution_id']])
            ->assertDontSee('value="'.$confirmation['confirmation_id'].'"', false);
    }

    private function web(string $site, ?User $actor = null): void
    {
        $this->actingAs($actor ?? $this->actor, 'web')->withSession(['crm.site_id' => $site]);
    }

    /** @return Testable<ReturnForm> */
    private function createForm(Transfer $transfer): Testable
    {
        return Livewire::test(ReturnForm::class, ['transfer' => $transfer->id])->set('form.discrepancy_id', TransferDiscrepancy::sole()->id)
            ->set('form.qty', '1')->set('form.handed_over_by', 'Người giao thử UI')->set('form.reason', 'Trả phần đang chuyển về nguồn');
    }
}
