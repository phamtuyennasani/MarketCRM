<?php

namespace Tests\Feature\Core\SaleReturns;

use App\Livewire\Returns\Form;
use App\Livewire\Returns\Index;
use App\Livewire\Returns\Show;
use App\Livewire\Sales\PriceCorrectionForm;
use App\Livewire\Sales\VoidForm;
use App\Models\Permission;
use App\Models\Sale;
use App\Models\SaleCorrection;
use App\Models\SaleReturn;
use App\Models\StockMovement;
use App\Modules\Sales\Actions\ReceiveSaleReturn;
use Illuminate\Support\Facades\Event;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use RuntimeException;

class UiTest extends SaleReturnTestCase
{
    public function test_receive_form_uses_original_lot_labels_and_requires_review_then_confirmation(): void
    {
        $this->stock();
        $sale = $this->sale();
        $this->returnForm($sale)->assertSee('SALE-LOT-1')->assertSee($this->product->name)->call('viewPreview')->assertHasNoErrors()
            ->assertSet('preview.totals.total_qty', '2.000')->assertSet('preview.totals.total_effective_amount', '20')->call('post')->assertRedirect();
        $return = SaleReturn::query()->sole();
        Livewire::test(Show::class, ['return' => $return->id])->assertSee('Chờ xử lý tài chính')->assertSee('chưa xác nhận hoàn tiền')->assertSee('SALE-LOT-1')->assertDontSee('Giá vốn');
        Livewire::test(Index::class)->assertSee($return->code)->assertSee($sale->code);
        $this->assertSame('100', $sale->fresh()->total_amount);
    }

    public function test_return_fragments_can_separate_sellable_and_hold_without_manual_lot_ids(): void
    {
        $this->stock();
        $sale = $this->sale();
        $item = $sale->items()->orderBy('line_no')->firstOrFail();
        $this->returnForm($sale)->call('addLine')->set('form.lines.1.sale_item_id', $item->id)->set('form.lines.1.qty', '1')
            ->set('form.lines.1.disposition', 'HOLD')->call('viewPreview')->assertHasNoErrors()->assertSet('preview.totals.total_qty', '3.000')
            ->call('post')->assertRedirect();
        $return = SaleReturn::query()->sole();
        $this->assertSame(['HOLD', 'SELLABLE'], $return->lines()->orderBy('disposition')->pluck('disposition')->all());
        $this->assertSame('3.000', $return->total_qty);
    }

    public function test_preview_validation_retains_form_and_clear_field_changes_requires_new_review(): void
    {
        $this->stock();
        $sale = $this->sale();
        $component = $this->returnForm($sale)->set('form.lines.0.qty', '0')->call('viewPreview')->assertHasErrors('form.lines.0.qty')
            ->assertSet('pending', false)->assertSet('form.lines.0.qty', '0');
        $component->set('form.lines.0.qty', '2')->call('viewPreview')->assertHasNoErrors()->set('form.lines.0.qty', '3')->assertSet('preview', [])->assertSet('confirmedInput', []);
        $this->assertDatabaseCount('sale_returns', 0);
    }

    public function test_stale_return_history_is_known_rollback_and_requires_explicit_new_preview(): void
    {
        $this->stock();
        $sale = $this->sale();
        $component = $this->returnForm($sale)->call('viewPreview');
        $key = $component->get('requestKey');
        $this->receive($sale, key: 'competing-return');
        $component->call('post')->assertSet('pending', false)->assertSet('needsReview', true)->assertSet('requestKey', $key)->assertDispatched('crm-command-resolved')
            ->assertSet('form.lines.0.qty', '2');
        $this->assertDatabaseCount('sale_returns', 1);
        $component->call('viewPreview')->assertHasNoErrors()->assertSet('needsReview', false)->call('post')->assertRedirect();
        $this->assertDatabaseCount('sale_returns', 2);
    }

    public function test_unknown_outcome_and_missing_lookup_keep_exact_input_and_key_until_retry(): void
    {
        $this->stock();
        $sale = $this->sale();
        $component = $this->returnForm($sale)->call('viewPreview');
        $key = $component->get('requestKey');
        $payload = $component->get('confirmedInput');
        $event = 'eloquent.created: '.StockMovement::class;
        Event::listen($event, fn () => throw new RuntimeException('Injected unknown return outcome.'));
        try {
            $component->call('post')->assertSet('pending', true)->assertSet('requestKey', $key)->assertSet('confirmedInput', $payload)->assertNotDispatched('crm-command-resolved');
        } finally {
            Event::forget($event);
        }
        $component->call('lookupResult')->assertSet('pending', true)->assertSet('requestKey', $key)->assertSet('confirmedInput', $payload)->assertSee('Chưa tìm thấy kết quả');
        $this->assertDatabaseCount('sale_returns', 0);
        $component->call('post')->assertRedirect();
        $this->assertDatabaseCount('sale_returns', 1);
    }

    public function test_committed_lost_response_can_lookup_with_read_permission_after_write_revoke(): void
    {
        $this->stock();
        $sale = $this->sale();
        $component = $this->returnForm($sale)->call('viewPreview');
        $posted = app(ReceiveSaleReturn::class)->handle($this->actor, $sale->id, $component->get('requestKey'), $component->get('confirmedInput'));
        $this->actor->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'sales.return')->sole());
        $component->call('lookupResult')->assertRedirect(route('crm.returns.show', $posted['document_id']));
        $this->assertDatabaseCount('sale_returns', 1);
    }

    public function test_pending_form_cannot_refresh_repreview_remove_lines_or_rotate_key(): void
    {
        $this->stock();
        $sale = $this->sale();
        foreach (['refreshSource', 'viewPreview', 'addLine'] as $method) {
            $component = $this->returnForm($sale)->call('viewPreview')->call('lookupResult')->assertSet('pending', true);
            $component->call($method)->assertStatus(409);
        }
        $this->assertDatabaseCount('sale_returns', 0);
    }

    public function test_changed_selected_site_blocks_fresh_post_but_preserves_payload_and_key_for_review(): void
    {
        $this->stock();
        $sale = $this->sale();
        $component = $this->returnForm($sale)->call('viewPreview');
        $key = $component->get('requestKey');
        $input = $component->get('confirmedInput');
        session()->forget('crm.site_id');
        $component->call('post')->assertSet('pending', false)->assertSet('needsReview', true)->assertSet('requestKey', $key)->assertSet('confirmedInput', $input)
            ->assertDispatched('crm-command-resolved')->assertSee('Điểm làm việc đã thay đổi');
        $this->assertDatabaseCount('sale_returns', 0);
    }

    public function test_price_confirmation_and_zero_price_are_explicit_and_original_price_is_preserved(): void
    {
        $this->stock();
        $sale = $this->sale();
        $this->actingAs($this->actor, 'web')->withSession(['crm.site_id' => $this->site->id]);
        $component = Livewire::test(PriceCorrectionForm::class, ['sale' => $sale->id])->set('form.reason', 'Xác nhận sửa về giá không thu')
            ->set('form.groups.0.new_unit_price', '0')->call('viewPreview')->assertHasNoErrors()->assertSet('preview.totals.total_revenue_delta', '-100');
        $component->call('post')->assertHasErrors('form.confirmed_price_change')->assertSet('pending', false)->assertSet('needsReview', true)->assertDispatched('crm-command-resolved');
        $this->assertDatabaseCount('sale_corrections', 0);
        $component->call('viewPreview')->set('confirmedPriceChange', true)->call('post')->assertRedirect();
        $correction = SaleCorrection::query()->sole();
        Livewire::test(\App\Livewire\Sales\Corrections\Show::class, ['correction' => $correction->id])->assertSee('Đã ghi điều chỉnh giá')->assertSee('0.0000 đ/kg');
        $this->assertSame('100', $sale->fresh()->total_amount);
        $this->assertSame('10.0000', $sale->groups()->sole()->unit_price);
    }

    public function test_void_form_requires_not_delivered_confirmation_and_redirects_to_immutable_document(): void
    {
        $this->stock();
        $sale = $this->sale();
        $this->actingAs($this->actor, 'web')->withSession(['crm.site_id' => $this->site->id]);
        $component = Livewire::test(VoidForm::class, ['sale' => $sale->id])->set('form.reason', 'Hàng nhập nhầm chưa giao')->call('viewPreview')
            ->assertHasErrors('form.confirmed_not_delivered')->assertSet('preview', []);
        $component->set('form.confirmed_not_delivered', true)->call('viewPreview')->assertHasNoErrors()->assertSet('preview.affected_qty', '10.000')->call('post')->assertRedirect();
        Livewire::test(\App\Livewire\Sales\Corrections\Show::class, ['correction' => SaleCorrection::query()->sole()->id])
            ->assertSee('Đã đảo toàn bộ đơn')->assertSee('Đảo xuất bán chưa giao');
        Livewire::test(\App\Livewire\Sales\Show::class, ['sale' => $sale->id])->assertSee('Đã đảo toàn bộ')->assertDontSee('dusk="sale-return"', false);
        $this->assertSame('POSTED', $sale->fresh()->status);
        $this->assertDatabaseCount('sale_corrections', 1);
    }

    public function test_filters_keep_invalid_local_date_visible_and_readonly_links_do_not_offer_stock_bypass(): void
    {
        $this->stock();
        $sale = $this->sale();
        $return = $this->receive($sale);
        $this->actingAs($this->actor, 'web')->withSession(['crm.site_id' => $this->site->id]);
        Livewire::test(Index::class)->set('fromAt', '2026-02-30T12:00')->assertSet('fromAt', '2026-02-30T12:00')->assertSee('Ngày giờ tra cứu không hợp lệ');
        $this->actor->roles()->sole()->permissions()->detach(Permission::query()->whereIn('code', ['sales.return', 'sales.reverse', 'sales.prices.correct', 'stock.view'])->pluck('id'));
        $this->get(route('crm.returns.show', $return['document_id']))->assertOk()->assertSee('Chờ xử lý tài chính')->assertDontSee('/crm/lots/', false);
        $this->get(route('crm.sales.return', $sale->id))->assertForbidden();
        $this->get(route('crm.sales.price-correction', $sale->id))->assertForbidden();
        $this->get(route('crm.sales.void', $sale->id))->assertForbidden();
    }

    /** @return Testable<Form> */
    private function returnForm(Sale $sale): Testable
    {
        $this->actingAs($this->actor, 'web')->withSession(['crm.site_id' => $this->site->id]);

        return Livewire::test(Form::class, ['sale' => $sale->id])->set('form.reason', 'Nhận hàng khách trả')
            ->set('form.lines.0.sale_item_id', $sale->items()->orderBy('line_no')->firstOrFail()->id)->set('form.lines.0.qty', '2');
    }
}
