<?php

namespace Tests\Feature\Core\StockCounts;

use App\Livewire\Inventory\ConditionChanges\Form as ConditionForm;
use App\Livewire\Inventory\Counts\Index;
use App\Livewire\Inventory\Counts\Show;
use App\Livewire\Inventory\Waste\Form as WasteForm;
use App\Livewire\Inventory\Waste\Show as WasteShow;
use App\Livewire\Shifts\CloseReport;
use App\Models\Permission;
use App\Models\Reason;
use App\Models\Role;
use App\Models\Shift;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\StockCount;
use App\Models\StockCountLine;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\WasteDocument;
use App\Modules\Inventory\Actions\CancelStockCount;
use App\Modules\Inventory\Actions\SaveStockCount;
use App\Modules\Shifts\Actions\CloseShift;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class UiTest extends StockCountTestCase
{
    public function test_begin_is_separately_confirmed_and_pauses_the_shift_without_changing_stock(): void
    {
        $this->stock();
        $this->webActor();
        $component = Livewire::test(Index::class)->call('prepareBegin')->assertSet('beginPrepared', true)->assertSee('Dừng giao dịch và bắt đầu đếm');
        $this->assertDatabaseCount('stock_counts', 0);
        $this->assertSame('OPEN', Shift::query()->findOrFail($this->shift)->status);
        $component->call('begin')->assertHasNoErrors()->assertRedirect();
        $count = StockCount::query()->sole();
        $this->assertSame('COUNTING', Shift::query()->findOrFail($this->shift)->status);
        $this->assertSame('38.000', StockBalance::query()->sum('qty'));
        $this->assertSame(4, $count->lines()->count());
        Livewire::test(Show::class, ['count' => $count->id])->assertSee('Trống nghĩa là chưa đếm')->assertSee('SALE-LOT-1')->assertSee('SALE-LOT-2');
    }

    public function test_begin_without_an_open_shift_shows_the_error_at_the_local_site_field(): void
    {
        $this->webActor();
        Livewire::test(Index::class)->assertViewHas('canBegin', true)->assertSet('beginSiteId', $this->site->id)
            ->call('prepareBegin')->assertHasErrors('beginSiteId')->assertSee('Sạp chưa có ca đang mở để kiểm kê.')
            ->assertSet('beginPrepared', false)->assertSet('lastInput', []);
        $this->assertDatabaseCount('stock_counts', 0);
        $this->assertDatabaseCount('shifts', 0);
    }

    public function test_multiple_sites_require_local_count_and_document_selection(): void
    {
        $this->stock();
        $other = Site::factory()->create();
        $this->actor->sites()->attach($other);
        $this->webActor();
        Livewire::test(Index::class)->assertViewHas('canBegin', true)->assertSet('beginSiteId', '')
            ->call('prepareBegin')->assertHasErrors('beginSiteId')->set('beginSiteId', $this->site->id)->call('prepareBegin')
            ->assertSet('siteId', $this->site->id)->assertSet('lastInput.site_id', $this->site->id)->assertSet('beginPrepared', true)
            ->set('beginSiteId', $other->id)->assertStatus(409);
        Livewire::test(WasteForm::class)->assertSet('siteId', '')->assertSee('Chọn sạp cho thao tác này')->assertDontSee('dusk="stock-document-review"', false);
        Livewire::withQueryParams(['site_id' => $this->site->id])->test(WasteForm::class)->assertSet('siteId', $this->site->id)->assertSee('SALE-LOT-1');
        $this->get(route('crm.waste.create', ['site_id' => Site::factory()->create()->id]))->assertForbidden();
        $this->assertDatabaseCount('stock_counts', 0);
        $this->assertDatabaseCount('waste_documents', 0);
    }

    public function test_save_submit_and_approve_do_not_post_until_explicit_close_creates_one_report(): void
    {
        $this->stock();
        $count = $this->beginCount();
        $component = $this->editor($count);
        $this->fillActuals($component, $count, [$this->lots[0]->id.'|SELLABLE' => ['actual_qty' => '5', 'new_waste_qty' => '2']]);
        $component->call('save')->assertHasNoErrors()->assertSet('dirty', false)->assertSet('pending', false)->assertSee('Đã lưu số cân');
        $this->assertSame('38.000', StockBalance::query()->sum('qty'));
        $this->assertDatabaseCount('waste_documents', 0);
        $component->call('prepare', 'submit')->call('confirm')->assertHasNoErrors()->assertSee('Chờ duyệt');
        $component->call('prepare', 'approve')->call('confirm')->assertHasNoErrors()->assertSee('Đã duyệt, chờ chốt');
        $this->assertSame('38.000', StockBalance::query()->sum('qty'));
        $this->assertDatabaseCount('inventory_adjustments', 0);
        $component->call('prepare', 'close')->assertSee('Ca đã chốt không mở lại')->call('confirm')->assertHasNoErrors()->assertRedirect(route('crm.shifts.close-report', $this->shift));
        $this->assertSame('35.000', StockBalance::query()->sum('qty'));
        $this->assertDatabaseCount('waste_documents', 1);
        $this->assertDatabaseCount('inventory_adjustments', 1);
        $this->assertDatabaseCount('shift_close_snapshots', 1);
        Livewire::test(CloseReport::class, ['shift' => $this->shift])->assertSee('35.000')->assertSee('SALE-LOT-1')->assertSee('Chưa có giá')->assertDontSee('Đơn giá vốn');
    }

    public function test_stale_begin_clears_confirmation_before_the_operator_explicitly_reads_the_shift_again(): void
    {
        $this->stock();
        $this->webActor();
        $component = Livewire::test(Index::class)->call('prepareBegin');
        $oldKey = $component->get('requestKey');
        $other = $this->beginCount('other-window-begin');
        app(CancelStockCount::class)->handle($this->actor, $other->id, 'other-window-cancel', ['version' => $other->version]);
        $component->call('begin')->assertSet('pending', false)->assertSet('beginPrepared', false)->assertSet('lastInput', [])
            ->assertDispatched('crm-command-resolved')->assertDontSee('dusk="count-begin-confirmation"', false);
        $this->assertNotSame($oldKey, $component->get('requestKey'));
        $this->assertSame('CANCELLED', $other->fresh()->status);
        $this->assertDatabaseCount('stock_counts', 1);
        $component->call('prepareBegin')->assertSet('beginPrepared', true)->call('begin')->assertHasNoErrors()->assertRedirect();
        $this->assertDatabaseCount('stock_counts', 2);
        $this->assertSame(1, StockCount::query()->where('status', 'DRAFT')->count());
        $this->assertSame('38.000', StockBalance::query()->sum('qty'));
    }

    public function test_null_actual_is_preserved_while_zero_is_a_completed_count_and_known_validation_unlocks(): void
    {
        $this->stock();
        $count = $this->beginCount();
        $component = $this->editor($count)->call('save')->assertHasNoErrors()->assertSet('pending', false);
        $component->call('prepare', 'submit')->call('confirm')->assertHasErrors()->assertSet('pending', false)->assertDispatched('crm-command-resolved');
        $this->assertNull($this->countLine($count)->fresh()->actual_qty);
        $rows = $component->get('form.lines');
        foreach ($rows as $index => $row) {
            if ($row['id'] === $this->countLine($count, 'HOLD')->id) {
                $component->call('cancelOperation')->set('form.lines.'.$index.'.actual_qty', '0')->call('save')->assertHasNoErrors();
            }
        }
        $this->assertSame('0.000', $this->countLine($count, 'HOLD')->fresh()->actual_qty);
        $this->assertNull($this->countLine($count)->fresh()->actual_qty);
        $this->assertSame('DRAFT', $count->fresh()->status);
        $this->assertSame('38.000', StockBalance::query()->sum('qty'));
    }

    public function test_stale_save_preserves_entered_values_and_requires_explicit_reload_before_using_new_version(): void
    {
        $this->stock();
        $count = $this->beginCount();
        $component = $this->editor($count);
        $this->fillActuals($component, $count);
        $firstLine = $component->get('form.lines.0.id');
        app(SaveStockCount::class)->handle($this->actor, $count->id, 'other-editor-save', ['version' => 1,
            'lines' => [['id' => $firstLine, 'actual_qty' => '0', 'new_waste_qty' => '0',
                'adjustment_reason_id' => Reason::factory()->create(['type' => 'ADJUSTMENT'])->id]]]);
        $oldForm = $component->get('form');
        $component->call('save')->assertSet('pending', false)->assertSet('expectedVersion', 1)->assertSet('form', $oldForm)->assertDispatched('crm-command-resolved');
        $this->assertNotEmpty($component->get('failure'));
        $this->assertSame(2, $count->fresh()->version);
        $component->call('reloadForReview')->assertSet('expectedVersion', 2)->assertSet('dirty', false)->assertSet('form.lines.0.actual_qty', '0.000');
    }

    public function test_dirty_count_cannot_be_submitted_and_submitted_reason_labels_are_visible_for_review(): void
    {
        $this->stock();
        $count = $this->beginCount();
        $component = $this->editor($count)->set('form.lines.0.actual_qty', '0')->call('prepare', 'submit')->assertStatus(422);
        $this->assertSame('DRAFT', $count->fresh()->status);
        $count = $this->saveCount($count, [$this->lots[0]->id.'|SELLABLE' => ['actual_qty' => '7', 'new_waste_qty' => '1']]);
        $line = $this->countLine($count);
        $reason = $line->wasteReason;
        $component = $this->editor($count)->call('prepare', 'submit')->call('confirm')->assertHasNoErrors()->assertSee($reason->name);
        $this->assertSame('SUBMITTED', $count->fresh()->status);
    }

    public function test_unknown_close_outcome_preserves_exact_payload_and_key_until_lookup_or_retry_resolves(): void
    {
        $this->stock();
        $count = $this->approveCount($this->saveCount($this->beginCount(), [$this->lots[0]->id.'|SELLABLE' => ['actual_qty' => '7', 'new_waste_qty' => '1']]));
        $component = $this->editor($count)->call('prepare', 'close');
        $key = $component->get('requestKey');
        $input = $this->closeInput($count);
        $event = 'eloquent.created: '.StockMovement::class;
        Event::listen($event, fn () => throw new RuntimeException('Unknown close outcome after writing movement.'));
        try {
            $component->call('confirm')->assertSet('pending', true)->assertSet('requestKey', $key)->assertSet('lastInput', $input)->assertNotDispatched('crm-command-resolved');
        } finally {
            Event::forget($event);
        }
        $this->assertDatabaseCount('shift_close_snapshots', 0);
        $this->assertSame('38.000', StockBalance::query()->sum('qty'));
        $component->call('lookupResult')->assertSet('pending', true)->assertSet('requestKey', $key)->assertSet('lastInput', $input)->assertSee('Chưa tìm thấy kết quả');
        $component->call('retry')->assertHasNoErrors()->assertRedirect(route('crm.shifts.close-report', $this->shift));
        $this->assertDatabaseCount('shift_close_snapshots', 1);
        $this->assertSame('37.000', StockBalance::query()->sum('qty'));
    }

    public function test_lost_committed_close_response_is_lookupable_after_write_permission_is_removed(): void
    {
        $this->stock();
        $count = $this->approveCount($this->saveCount($this->beginCount()));
        $component = $this->editor($count)->call('prepare', 'close');
        app(CloseShift::class)->handle($this->actor, $this->shift, $component->get('requestKey'), $this->closeInput($count));
        $this->actor->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'shifts.close')->sole());
        $component->call('lookupResult')->assertRedirect(route('crm.shifts.close-report', $this->shift));
        $this->assertDatabaseCount('shift_close_snapshots', 1);
        $this->assertSame('38.000', StockBalance::query()->sum('qty'));
    }

    public function test_pending_count_cannot_rotate_key_or_reload_input_before_outcome_is_known(): void
    {
        $this->stock();
        $count = $this->beginCount();
        $component = $this->editor($count)->call('lookupResult')->assertSet('pending', true);
        $key = $component->get('requestKey');
        $input = $component->get('lastInput');
        $instance = $component->instance();
        try {
            $instance->reloadForReview();
            $this->fail('Pending input must not be replaced by a fresh version.');
        } catch (HttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }
        $this->assertSame($key, $instance->requestKey);
        $this->assertSame($input, $instance->lastInput);
        $this->assertTrue($instance->pending);
        $component->call('reloadForReview')->assertStatus(409);
        $this->assertSame(1, $count->fresh()->version);
    }

    public function test_readback_failure_after_save_commit_preserves_key_and_payload_until_lookup_recovers(): void
    {
        $this->stock();
        $count = $this->beginCount();
        $component = $this->editor($count);
        $this->fillActuals($component, $count);
        $key = $component->get('requestKey');
        $armed = true;
        $event = 'eloquent.retrieved: '.StockCount::class;
        Event::listen($event, function (StockCount $retrieved) use (&$armed): void {
            if ($armed && $retrieved->getConnectionName() === 'mysql_report' && DB::connection()->transactionLevel() === 0) {
                $armed = false;
                throw new RuntimeException('Readback failed after the count save committed.');
            }
        });
        try {
            $component->call('save')->assertSet('pending', true)->assertSet('requestKey', $key)
                ->assertSet('lastInput.version', 1)->assertNotDispatched('crm-command-resolved');
        } finally {
            Event::forget($event);
        }
        $this->assertFalse($armed);
        $this->assertSame(2, $count->fresh()->version);
        $this->assertDatabaseHas('request_results', ['operation' => 'inventory.stock-count.save', 'request_key' => $key, 'result_reference' => $count->id]);
        $component->call('lookupResult')->assertSet('pending', false)->assertSet('expectedVersion', 2)->assertDispatched('crm-command-resolved');
        $this->assertSame(2, $count->fresh()->version);
        $this->assertDatabaseCount('stock_counts', 1);
        $this->assertSame('38.000', StockBalance::query()->sum('qty'));
    }

    public function test_waste_form_uses_lot_and_reason_names_and_unlocks_after_known_quantity_validation(): void
    {
        $this->stock();
        $reason = Reason::factory()->create(['type' => 'WASTE', 'name' => 'Hư hỏng đã xác minh']);
        $this->webActor();
        $component = Livewire::test(WasteForm::class)->assertSee('SALE-LOT-1')->assertSee($this->product->name)->assertSee($reason->name)
            ->assertDontSee('Mã định danh')->assertDontSee('Giá vốn')->set('form.lines.0.lot_id', $this->lots[0]->id)
            ->set('form.lines.0.reason_id', $reason->id)->set('form.lines.0.qty', '0')->call('prepareReview')->assertSet('reviewing', true);
        $this->assertDatabaseCount('waste_documents', 0);
        $component->call('save')->assertHasErrors('form.lines.0.qty')->assertSet('pending', false)->assertSet('reviewing', false)->assertDispatched('crm-command-resolved');
        $component->set('form.lines.0.qty', '1')->call('prepareReview')->call('save')->assertHasNoErrors()->assertRedirect();
        $this->assertSame('37.000', StockBalance::query()->sum('qty'));
        Livewire::test(WasteShow::class, ['document' => WasteDocument::query()->sole()->id])->assertSee($reason->name)->assertSee('SALE-LOT-1')->assertDontSee('Giá vốn');
    }

    public function test_condition_form_has_separate_review_and_preserves_total_quantity(): void
    {
        $this->stock();
        $this->webActor();
        $component = Livewire::test(ConditionForm::class)->set('form.reason', 'Tách riêng để kiểm tra chất lượng')
            ->set('form.lines.0.lot_id', $this->lots[0]->id)->set('form.lines.0.qty', '3')->call('prepareReview')->assertSet('reviewing', true)->assertSee('SALE-LOT-1');
        $this->assertDatabaseCount('stock_condition_changes', 0);
        $component->call('save')->assertHasNoErrors()->assertRedirect();
        $this->assertSame('38.000', StockBalance::query()->sum('qty'));
        $this->assertSame('3.000', StockBalance::query()->where('lot_id', $this->lots[0]->id)->where('condition', 'HOLD')->sole()->qty);
    }

    public function test_stock_reader_cannot_gain_count_approval_or_sales_amounts_from_the_ui(): void
    {
        $this->stock();
        $this->postSale($this->confirmed($this->input('1')));
        $count = $this->beginCount();
        $reader = User::factory()->create();
        $role = Role::factory()->create();
        $role->permissions()->sync(Permission::query()->whereIn('code', ['stock.view', 'shifts.view'])->pluck('id'));
        $reader->roles()->attach($role);
        $reader->sites()->attach($this->site);
        $this->actingAs($reader, 'web');
        Livewire::test(Show::class, ['count' => $count->id])->assertDontSee('Doanh thu tại mốc')->assertDontSee('Gửi duyệt')->assertDontSee('Duyệt chênh lệch')->assertDontSee('Chốt ca và ghi điều chỉnh');
        Livewire::test(Show::class, ['count' => $count->id])->call('prepare', 'approve')->assertForbidden();
        $this->assertSame('DRAFT', $count->fresh()->status);
        $reader->sites()->detach();
        Livewire::test(Show::class, ['count' => $count->id])->assertForbidden();
    }

    private function webActor(): void
    {
        $this->actingAs($this->actor, 'web');
    }

    /** @return Testable<Show> */
    private function editor(StockCount $count): Testable
    {
        $this->webActor();

        return Livewire::test(Show::class, ['count' => $count->id]);
    }

    /**
     * @param  Testable<Show>  $component
     * @param  array<string, array<string, mixed>>  $changes
     */
    private function fillActuals(Testable $component, StockCount $count, array $changes = []): void
    {
        $waste = Reason::factory()->create(['type' => 'WASTE']);
        $adjustment = Reason::factory()->create(['type' => 'ADJUSTMENT']);
        foreach ($component->get('form.lines') as $index => $row) {
            $line = StockCountLine::query()->whereKey($row['id'])->where('stock_count_id', $count->id)->sole();
            $values = ['actual_qty' => $line->book_qty, 'new_waste_qty' => '0', 'waste_reason_id' => $waste->id, 'adjustment_reason_id' => $adjustment->id,
                ...($changes[$line->lot_id.'|'.$line->condition] ?? [])];
            foreach ($values as $field => $value) {
                $component->set('form.lines.'.$index.'.'.$field, $value);
            }
        }
    }
}
