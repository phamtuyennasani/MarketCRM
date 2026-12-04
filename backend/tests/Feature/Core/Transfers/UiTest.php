<?php

namespace Tests\Feature\Core\Transfers;

use App\Livewire\Transfers\DispatchForm;
use App\Livewire\Transfers\Form;
use App\Livewire\Transfers\Index;
use App\Livewire\Transfers\InspectionForm;
use App\Livewire\Transfers\ReceiveForm;
use App\Livewire\Transfers\Show;
use App\Livewire\Transfers\TransitWasteForm;
use App\Models\Permission;
use App\Models\Reason;
use App\Models\Site;
use App\Models\StockEvent;
use App\Models\StockMovement;
use App\Models\Transfer;
use App\Models\TransferDiscrepancy;
use App\Models\TransferInspection;
use App\Models\TransferReceipt;
use App\Modules\Transfers\Actions\ReceiveTransfer;
use Illuminate\Support\Facades\Event;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use RuntimeException;

class UiTest extends TransferTestCase
{
    public function test_draft_form_prepares_before_writing_and_supports_edit_cancel(): void
    {
        $this->transferStock();
        $this->web($this->site->id);
        $before = StockEvent::count();
        $component = Livewire::test(Form::class, ['site_id' => $this->site->id])->set('form.destination_site_id', $this->destination->id)
            ->set('form.lines.0.lot_id', $this->lots[0]->id)->set('form.lines.0.qty', '12')->call('save')->assertHasNoErrors()
            ->assertSet('confirmedInput.lines.0.qty', '12')->assertSee('Xác nhận lưu nháp');
        $this->assertDatabaseCount('transfers', 0);
        $component->call('post')->assertRedirect();
        $transfer = Transfer::sole();
        Livewire::test(Form::class, ['transfer' => $transfer->id])->set('form.lines.0.qty', '15')->call('save')->call('post')->assertRedirect();
        $this->assertSame('15.000', $transfer->lines()->sole()->planned_qty);
        Livewire::test(Form::class, ['transfer' => $transfer->id])->set('cancellationReason', 'Dừng chuyến chưa xuất')->call('cancel')
            ->assertSee('Xác nhận hủy nháp')->call('post')->assertRedirect();
        $this->assertSame('CANCELLED', $transfer->fresh()->status);
        $this->assertSame($before, StockEvent::count());
    }

    public function test_dispatch_receipt_one_physical_weighing_split_sellable_hold_and_excess_are_visible(): void
    {
        $this->transferStock();
        $transfer = $this->createTransfer();
        $this->web($this->site->id);
        Livewire::test(DispatchForm::class, ['transfer' => $transfer->id])->assertSee('SALE-LOT-1')->call('viewPreview')
            ->assertHasNoErrors()->assertSet('preview.totals.total_qty', '20.000')->call('post')->assertRedirect();
        $transfer->refresh();
        $this->receiptForm($transfer)->set('form.lines.0.declared_qty', '21')->set('form.lines.0.sellable_qty', '12')->set('form.lines.0.hold_qty', '8')
            ->set('form.lines.0.observed_location', 'Khu cân riêng')->set('form.lines.0.reason', 'Thừa đang xác minh')->call('viewPreview')
            ->assertHasNoErrors()->assertSet('preview.totals.total_declared_qty', '21.000')->assertSet('preview.totals.total_accepted_qty', '20.000')
            ->assertSet('preview.totals.total_excess_qty', '1.000')->call('post')->assertRedirect();
        Livewire::test(Show::class, ['transfer' => $transfer->id])->assertSee('21.000')->assertSee('Khu cân riêng')->assertSee('HOLD')->assertDontSee('Giá vốn');
        Livewire::test(Index::class)->assertSee($transfer->code);
        $this->assertSame('12.000', $this->siteQty($this->destination));
        $this->assertSame('8.000', $this->siteQty($this->destination, 'HOLD'));
        $this->assertSame(1, TransferReceipt::sole()->lines()->count());
    }

    public function test_inspection_is_separate_zero_movement_then_waste_needs_short_and_reason(): void
    {
        $this->transferStock();
        $transfer = $this->createTransfer();
        $this->dispatchTransfer($transfer);
        $this->receiveTransfer($transfer, $this->receiptInput($transfer, '18'));
        $this->web($this->destination->id);
        $before = StockEvent::count();
        Livewire::test(InspectionForm::class, ['transfer' => $transfer->id])->call('viewPreview')->assertHasErrors('form.reason')
            ->set('form.reason', 'Đã kiểm xong thiếu 2 kg')->call('viewPreview')->assertHasNoErrors()->call('post')->assertRedirect();
        $this->assertSame($before, StockEvent::count());
        $this->assertSame(1, TransferInspection::count());
        $this->assertSame(1, TransferReceipt::count());
        $short = TransferDiscrepancy::sole();
        $reason = Reason::factory()->create(['type' => 'WASTE']);
        Livewire::test(TransitWasteForm::class, ['transfer' => $transfer->id, 'site_id' => $this->destination->id])->set('form.discrepancy_id', $short->id)
            ->set('form.qty', '2')->set('form.reason_id', $reason->id)->call('viewPreview')->assertHasNoErrors()
            ->assertSet('preview.totals.total_qty', '2.000')->call('post')->assertRedirect();
        Livewire::test(\App\Livewire\Transfers\Discrepancies\Show::class, ['discrepancy' => $short->id])->assertSee('Đã có chứng từ xử lý')->assertSee('Hao hụt vận chuyển');
        $this->assertSame('18.000', $this->siteQty($this->destination));
    }

    public function test_unknown_post_and_missing_lookup_keep_exact_payload_key_and_receipt_reference(): void
    {
        $this->transferStock();
        $transfer = $this->createTransfer();
        $this->dispatchTransfer($transfer);
        $component = $this->receiptForm($transfer)->call('viewPreview')->assertHasNoErrors();
        $key = $component->get('requestKey');
        $payload = $component->get('confirmedInput');
        $ref = $component->get('receiptRef');
        $event = 'eloquent.created: '.StockMovement::class;
        Event::listen($event, fn () => throw new RuntimeException('Injected unknown transfer receipt outcome.'));
        try {
            $component->call('post')->assertSet('pending', true)->assertSet('confirmedInput', $payload)->assertSet('requestKey', $key)
                ->assertSet('receiptRef', $ref)->assertNotDispatched('crm-command-resolved');
        } finally {
            Event::forget($event);
        }
        $component->call('lookupResult')->assertSee('Chưa tìm thấy kết quả')->assertSet('pending', true)->assertSet('confirmedInput', $payload)->assertSet('requestKey', $key);
        $this->assertSame(0, TransferReceipt::count());
        $component->call('retry')->assertRedirect();
        $this->assertSame(1, TransferReceipt::count());
    }

    public function test_committed_lost_response_retries_after_write_revocation_and_site_change_without_duplicate(): void
    {
        $this->transferStock();
        $transfer = $this->createTransfer();
        $this->dispatchTransfer($transfer);
        $component = $this->receiptForm($transfer)->call('viewPreview');
        $posted = app(ReceiveTransfer::class)->handle($this->actor, $transfer->id, $component->get('requestKey'), $component->get('confirmedInput'));
        $this->actor->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'transfers.receive')->sole());
        session()->put('crm.site_id', $this->site->id);
        $component->call('retry')->assertRedirect(route('crm.transfers.show', $posted['transfer_id']));
        $this->assertSame(1, TransferReceipt::count());
    }

    public function test_stale_preview_requires_review_and_the_reviewed_receipt_keeps_its_document_origin(): void
    {
        $this->transferStock();
        $transfer = $this->createTransfer();
        $this->dispatchTransfer($transfer);
        $component = $this->receiptForm($transfer)->call('viewPreview');
        $key = $component->get('requestKey');
        $this->receiveTransfer($transfer, $this->receiptInput($transfer, '1', 'other-weighing'), 'other-receipt');
        $component->call('post')->assertSet('pending', false)->assertSet('needsReview', true)->assertSet('requestKey', $key)
            ->assertSet('form.lines.0.declared_qty', '18')->assertDispatched('crm-command-resolved');
        $component->call('refreshSource')->assertSet('preview', [])->assertSet('form.lines.0.declared_qty', '18')->call('viewPreview')->assertHasNoErrors();
        $payload = $component->get('confirmedInput');
        session()->forget('crm.site_id');
        $component->call('post')->assertRedirect()->assertSet('confirmedInput', $payload)->assertSet('siteId', $this->destination->id);
        $this->assertSame(2, TransferReceipt::count());
    }

    public function test_new_transfer_chooses_its_own_source_and_rejects_unassigned_sources(): void
    {
        $this->transferStock();
        $this->web($this->site->id);
        session()->put('crm.site_id', $this->destination->id);
        Livewire::test(Form::class)->assertSet('siteId', '')->assertSee('dusk="command-site-picker"', false)
            ->assertDontSee('dusk="transfer-lot-0"', false);
        Livewire::test(Form::class, ['site_id' => $this->site->id])->assertSet('siteId', $this->site->id)->assertSee('SALE-LOT-1');
        Livewire::test(Form::class, ['site_id' => Site::factory()->create()->id])->assertForbidden();
        Livewire::test(Index::class)->assertViewHas('canCreate', true);
        $this->assertSame($this->destination->id, session('crm.site_id'));
    }

    public function test_waste_responsibility_requires_a_local_endpoint_choice(): void
    {
        $this->transferStock();
        $transfer = $this->createTransfer();
        $this->dispatchTransfer($transfer);
        $this->web($this->site->id);
        Livewire::test(TransitWasteForm::class, ['transfer' => $transfer->id])->assertSet('siteId', '')
            ->assertSee('dusk="command-site-picker"', false)->assertDontSee('dusk="transit-waste-qty"', false);
        Livewire::test(TransitWasteForm::class, ['transfer' => $transfer->id, 'site_id' => Site::factory()->create()->id])->assertForbidden();
    }

    public function test_pending_form_cannot_refresh_or_change_frozen_request(): void
    {
        $this->transferStock();
        $transfer = $this->createTransfer();
        $this->dispatchTransfer($transfer);
        foreach (['refreshSource', 'viewPreview'] as $method) {
            $component = $this->receiptForm($transfer)->call('viewPreview')->call('lookupResult')->assertSet('pending', true);
            $component->call($method)->assertStatus(409);
        }
        $this->assertSame(0, TransferReceipt::count());
    }

    public function test_filters_retain_invalid_local_date_and_readonly_detail_hides_stock_links(): void
    {
        $this->transferStock();
        $transfer = $this->createTransfer();
        $this->web($this->site->id);
        Livewire::test(Index::class)->set('fromAt', '2026-02-30T12:00')->assertSet('fromAt', '2026-02-30T12:00')->assertSee('Ngày giờ tra cứu không hợp lệ');
        $this->actor->roles()->sole()->permissions()->detach(Permission::query()->whereIn('code', ['stock.view', 'transfers.create', 'transfers.receive', 'transfers.reconcile'])->pluck('id'));
        $this->get(route('crm.transfers.show', $transfer->id))->assertOk()->assertDontSee('/crm/lots/', false);
        $this->get(route('crm.transfers.edit', $transfer->id))->assertForbidden();
        $this->get(route('crm.transfers.dispatch', $transfer->id))->assertForbidden();
    }

    private function web(string $site): void
    {
        $this->actingAs($this->actor, 'web')->withSession(['crm.site_id' => $site]);
    }

    /** @return Testable<ReceiveForm> */
    private function receiptForm(Transfer $transfer): Testable
    {
        $this->web($this->destination->id);

        return Livewire::test(ReceiveForm::class, ['transfer' => $transfer->id])->set('form.lines.0.declared_qty', '18')->set('form.lines.0.sellable_qty', '18');
    }
}
