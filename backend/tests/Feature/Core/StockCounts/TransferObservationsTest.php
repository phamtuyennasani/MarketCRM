<?php

namespace Tests\Feature\Core\StockCounts;

use App\Livewire\Inventory\Counts\Show;
use App\Models\InventoryAdjustment;
use App\Models\Lot;
use App\Models\Permission;
use App\Models\Reason;
use App\Models\RequestResult;
use App\Models\Role;
use App\Models\ShiftCloseSnapshot;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\StockCount;
use App\Models\StockCountLine;
use App\Models\StockEvent;
use App\Models\Transfer;
use App\Models\TransferDiscrepancy;
use App\Models\TransferLine;
use App\Models\TransferReceipt;
use App\Models\TransferReceiptLine;
use App\Models\User;
use App\Modules\Inventory\Actions\CancelStockCount;
use App\Modules\Inventory\Actions\SaveStockCount;
use App\Modules\Inventory\Actions\SubmitStockCount;
use App\Modules\Inventory\Queries\CloseReportQuery;
use App\Modules\Inventory\Queries\StockCountQuery;
use App\Modules\Inventory\Services\StockCountBook;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\AuthenticatesApiDevice;
use Tests\Support\UsesCommittedTransferDatabase;

class TransferObservationsTest extends StockCountTestCase
{
    use AuthenticatesApiDevice, UsesCommittedTransferDatabase;

    public function test_physical_21_with_known_20_and_observed_1_closes_at_20_without_phantom_adjustment_and_freezes_the_observation(): void
    {
        $this->stock(['20']);
        $observation = $this->excess($this->lots[0]);
        $count = $this->beginCount();
        $this->assertSame('20.000', $count->cutoff_total_qty);
        $this->assertSame($observation->id, $count->cutoff_totals['transfer_observations'][0]['id']);
        $this->assertSame('1.000', $count->physicalLots()->sole()->excluded_qty);
        $this->assertDatabaseCount('stock_count_lines', 2);
        $beforeEvents = StockEvent::count();
        $this->savePhysical($count, '21', true);
        $count = $this->approveCount($count->fresh());
        $this->closeCount($count);
        $snapshot = ShiftCloseSnapshot::query()->sole();
        $this->assertSame('20.000', $snapshot->actual_total_qty);
        $this->assertSame('0.000', $snapshot->adjustment_total_qty);
        $this->assertSame('21.000', $snapshot->physical_lots[0]['physical_qty']);
        $this->assertSame('1.000', $snapshot->physical_lots[0]['excluded_qty']);
        $this->assertTrue($snapshot->physical_lots[0]['separation_confirmed']);
        $this->assertSame(0, InventoryAdjustment::query()->count());
        $this->assertSame($beforeEvents, StockEvent::count());
        $this->assertSame('20.000', StockBalance::query()->sum('qty'));
        $original = $snapshot->getAttributes();
        $observation->update(['unresolved_qty' => '0', 'status' => 'RESOLVED', 'version' => 2]);
        $read = app(CloseReportQuery::class)->show($this->actor, $this->shift);
        $this->assertSame('21.000', $read['physical_lots'][0]['physical_qty']);
        $this->assertSame('1.000', $read['physical_lots'][0]['observations'][0]['unresolved_qty']);
        $this->assertSame($original, $snapshot->fresh()->getAttributes());
        $this->artisan('crm:reconcile-inventory')->assertSuccessful();
    }

    public function test_actual_only_legacy_input_and_a_phantom_positive_adjustment_are_rejected_atomically(): void
    {
        $this->stock(['20']);
        $this->excess($this->lots[0]);
        $count = $this->beginCount();
        $input = ['version' => $count->version, 'lines' => $this->lines($count)];
        $this->invalid(fn () => app(SaveStockCount::class)->handle($this->actor, $count->id, 'legacy-actual-only', $input));
        $this->assertSame(0, RequestResult::query()->where('request_key', 'legacy-actual-only')->count());
        $this->assertSame(0, $count->lines()->whereNotNull('actual_qty')->count());
        $this->invalid(fn () => $this->savePhysical($count, '21', true, '21'));
        $this->assertSame(0, $count->lines()->whereNotNull('actual_qty')->count());
        $this->assertNull($count->physicalLots()->sole()->physical_qty);
        $this->assertSame(1, $count->version);
        $this->assertSame('20.000', StockBalance::query()->sum('qty'));
        $forged = [...$input, 'physical_lots' => [['lot_id' => $this->lots[0]->id, 'physical_qty' => '21', 'separation_confirmed' => true, 'excluded_qty' => '0']]];
        $this->invalid(fn () => app(SaveStockCount::class)->handle($this->actor, $count->id, 'forged-exclusion', $forged));
    }

    public function test_draft_can_keep_incomplete_physical_count_but_submit_requires_raw_quantity_and_separation_confirmation(): void
    {
        $this->stock(['20']);
        $this->excess($this->lots[0]);
        $count = $this->beginCount();
        $this->savePhysical($count, null, false);
        $count->refresh();
        $this->invalid(fn () => app(SubmitStockCount::class)->handle($this->actor, $count->id, 'missing-physical-submit', ['version' => $count->version]));
        $this->savePhysical($count, '21', false);
        $count->refresh();
        $this->invalid(fn () => app(SubmitStockCount::class)->handle($this->actor, $count->id, 'not-separated-submit', ['version' => $count->version]));
        $this->assertSame('DRAFT', $count->fresh()->status);
        $this->savePhysical($count, '21', true);
        $this->assertSame('APPROVED', $this->approveCount($count->fresh())->status);
    }

    public function test_observation_only_lot_is_in_the_count_at_book_zero_and_is_fully_excluded_from_recorded_stock(): void
    {
        $this->stock(['20']);
        $unverifiedLot = Lot::factory()->create(['product_id' => $this->product->id]);
        $this->excess($unverifiedLot);
        $count = $this->beginCount();
        $this->assertSame('20.000', $count->cutoff_total_qty);
        $this->assertCount(2, $count->lines()->where('lot_id', $unverifiedLot->id)->get());
        $this->assertSame(['0.000', '0.000'], $count->lines()->where('lot_id', $unverifiedLot->id)->pluck('book_qty')->all());
        $this->savePhysical($count, '1', true);
        $this->closeCount($this->approveCount($count->fresh()));
        $this->assertSame('20.000', ShiftCloseSnapshot::query()->sole()->actual_total_qty);
        $this->assertSame(0, StockBalance::query()->where('lot_id', $unverifiedLot->id)->count());
        $this->assertSame(0, InventoryAdjustment::query()->count());
    }

    public function test_changed_observation_source_or_frozen_exclusion_requires_a_new_count_instead_of_silent_recalculation(): void
    {
        $this->stock(['20']);
        $observation = $this->excess($this->lots[0]);
        $count = $this->beginCount();
        $observation->update(['unresolved_qty' => '0.500', 'version' => 2]);
        $this->domain('STOCK_COUNT_OBSERVATIONS_CHANGED', fn () => $this->savePhysical($count, '21', true));
        app(CancelStockCount::class)->handle($this->actor, $count->id, 'cancel-stale-observation', ['version' => $count->version]);
        $new = $this->beginCount('new-observation-begin');
        $this->assertSame('0.500', $new->physicalLots()->sole()->excluded_qty);
        $new->physicalLots()->sole()->update(['excluded_qty' => '0.250']);
        $this->domain('STOCK_COUNT_OBSERVATIONS_CHANGED', fn () => $this->savePhysical($new, '20.5', true));
    }

    public function test_approval_fingerprint_covers_physical_inputs_and_the_close_rechecks_them(): void
    {
        $this->stock(['20']);
        $this->excess($this->lots[0]);
        $count = $this->beginCount();
        $this->savePhysical($count, '21', true);
        $count = $this->approveCount($count->fresh());
        $fingerprint = app(StockCountBook::class)->fingerprint($count, $count->lines()->get());
        $count->physicalLots()->sole()->update(['separation_confirmed' => false]);
        $this->assertNotSame($fingerprint, app(StockCountBook::class)->fingerprint($count, $count->lines()->get()));
        $this->invalid(fn () => $this->closeCount($count));
        $this->assertDatabaseCount('shift_close_snapshots', 0);
        $this->assertSame('20.000', StockBalance::query()->sum('qty'));
    }

    public function test_api_and_livewire_show_physical_exclusion_but_hide_transfer_source_ids_without_current_permission(): void
    {
        $this->stock(['20']);
        $this->excess($this->lots[0]);
        $count = $this->beginCount();
        $reader = User::factory()->create();
        $role = Role::factory()->create();
        $role->permissions()->attach(Permission::query()->whereIn('code', ['stock.view', 'shifts.view'])->pluck('id'));
        $reader->roles()->attach($role);
        $reader->sites()->attach($this->site);
        $this->authenticateApiDevice($reader);
        $body = $this->getJson('/api/v1/stock-counts/'.$count->id)->assertOk()->assertJsonPath('data.physical_lots.0.excluded_qty', '1.000')->json('data.physical_lots.0');
        $this->assertArrayNotHasKey('transfer_id', $body['observations'][0]);
        $this->assertArrayNotHasKey('discrepancy_id', $body['observations'][0]);
        $this->assertArrayNotHasKey('observation_manifest', $body);
        $this->actingAs($this->actor);
        Livewire::test(Show::class, ['count' => $count->id])
            ->assertSee('Hàng quan sát chưa xác minh')->assertSee('1.000 kg')
            ->set('form.physical_lots.0.physical_qty', '21')->set('form.physical_lots.0.separation_confirmed', true)
            ->set('form.lines.0.actual_qty', '20')->set('form.lines.1.actual_qty', '0')->call('save')->assertHasNoErrors();
        $this->assertSame('21.000', $count->physicalLots()->sole()->physical_qty);
        $this->assertSame('20.000', StockBalance::query()->sum('qty'));
        $entry = app(StockCountQuery::class)->show($this->actor, $count->id);
        $this->assertTrue($entry['physical_lots'][0]['separation_confirmed']);
    }

    /** Persisted observation fixture; transfer action/ledger invariants are covered by B09 action tests. */
    private function excess(Lot $lot): TransferDiscrepancy
    {
        $transfer = Transfer::factory()->dispatched()->create(['source_site_id' => Site::factory(), 'destination_site_id' => $this->site->id, 'created_by' => $this->actor->id]);
        $line = TransferLine::factory()->create(['transfer_id' => $transfer->id, 'lot_id' => $lot->id]);
        $receipt = TransferReceipt::factory()->create(['transfer_id' => $transfer->id, 'site_id' => $this->site->id, 'shift_id' => $this->shift,
            'total_declared_qty' => '1', 'total_accepted_qty' => '0', 'total_excess_qty' => '1']);
        $receiptLine = TransferReceiptLine::factory()->excess()->create(['transfer_line_id' => $line->id, 'transfer_receipt_id' => $receipt->id,
            'declared_qty' => '1', 'accepted_qty' => '0', 'excess_qty' => '1']);

        return TransferDiscrepancy::factory()->excess()->create(['transfer_receipt_line_id' => $receiptLine->id, 'created_by' => $this->actor->id]);
    }

    /** @return list<array<string, mixed>> */
    private function lines(StockCount $count, ?string $sellable = null): array
    {
        return $count->lines()->orderBy('line_no')->get()->map(function (StockCountLine $line) use ($sellable): array {
            $changed = $sellable !== null && $line->condition === 'SELLABLE' && $line->lot_id === $this->lots[0]->id;

            return ['id' => $line->id, 'actual_qty' => $changed ? $sellable : $line->book_qty, 'new_waste_qty' => '0',
                ...($changed ? ['adjustment_reason_id' => Reason::factory()->create(['type' => 'ADJUSTMENT'])->id, 'verification_note' => 'Đã xác minh lượng trước khi thử kiểm soát phần quan sát'] : [])];
        })->all();
    }

    private function savePhysical(StockCount $count, ?string $physical, bool $separated, ?string $sellable = null): void
    {
        app(SaveStockCount::class)->handle($this->actor, $count->id, 'physical-save-'.$count->id.'-'.$count->version,
            ['version' => $count->version, 'lines' => $this->lines($count, $sellable), 'physical_lots' => [[
                'lot_id' => $count->physicalLots()->sole()->lot_id, 'physical_qty' => $physical, 'separation_confirmed' => $separated,
            ]]]);
    }

    private function invalid(\Closure $action): void
    {
        try {
            $action();
            $this->fail('Expected validation failure.');
        } catch (ValidationException $error) {
            $this->assertNotEmpty($error->errors());
        }
    }
}
