<?php

namespace Tests\Feature\Core\StockCounts;

use App\Livewire\Inventory\ConditionChanges\Form as ConditionForm;
use App\Livewire\Inventory\Counts\Index;
use App\Livewire\Inventory\Counts\Show;
use App\Livewire\Inventory\Waste\Form as WasteForm;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Shift;
use App\Models\StockBalance;
use App\Models\User;
use App\Modules\Inventory\Actions\SubmitStockCount;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

class UiTest extends StockCountTestCase
{
    public function test_office_cannot_start_count_or_record_physical_stock_documents(): void
    {
        $this->stock();
        $this->webActor();
        Livewire::test(Index::class)->assertViewHas('canBegin', false)->assertDontSee('dusk="count-prepare-begin"', false)
            ->call('prepareBegin')->assertForbidden();
        Livewire::test(Index::class)->call('begin')->assertForbidden();
        foreach ([WasteForm::class, ConditionForm::class] as $component) {
            Livewire::test($component)->assertForbidden();
        }
        $this->get(route('crm.waste.create'))->assertForbidden();
        $this->get(route('crm.condition-changes.create'))->assertForbidden();
        $this->assertDatabaseCount('stock_counts', 0);
        $this->assertDatabaseCount('waste_documents', 0);
        $this->assertDatabaseCount('stock_condition_changes', 0);
    }

    public function test_office_reads_draft_quantities_but_direct_save_submit_close_and_upload_are_forbidden(): void
    {
        $this->stock();
        $count = $this->beginCount();
        $this->webActor();
        Livewire::test(Show::class, ['count' => $count->id])->assertSee('SALE-LOT-1')->assertSee('Chưa đếm')
            ->assertDontSee('dusk="count-save"', false)->assertDontSee('dusk="count-actual-0"', false)
            ->assertDontSee('dusk="count-prepare-submit"', false)->assertDontSee('dusk="count-prepare-close"', false)
            ->call('save')->assertForbidden();
        foreach (['submit', 'close'] as $action) {
            Livewire::test(Show::class, ['count' => $count->id])->call('prepare', $action)->assertForbidden();
            $instance = Livewire::test(Show::class, ['count' => $count->id])->instance();
            $instance->operation = $action;
            foreach (['confirm', 'retry'] as $method) {
                try {
                    $instance->{$method}();
                    $this->fail('A stale field confirmation must be denied.');
                } catch (HttpException $error) {
                    $this->assertSame(403, $error->getStatusCode());
                }
            }
        }
        Livewire::test(Show::class, ['count' => $count->id])->call('uploadImage')->assertForbidden();
        Livewire::test(Show::class, ['count' => $count->id])->call('removeImage', 'stale-image')->assertForbidden();
        foreach (['_startUpload' => ['image', [], false], '_finishUpload' => ['image', [], false],
            '_uploadErrored' => ['image', null, false], '_removeUpload' => ['image', 'stale-image']] as $method => $arguments) {
            Livewire::test(Show::class, ['count' => $count->id])->call($method, ...$arguments)->assertForbidden();
        }
        Livewire::test(Show::class, ['count' => $count->id])->set('form.lines.0.actual_qty', '0')->assertForbidden();
        Livewire::test(Show::class, ['count' => $count->id])->set('form', ['lines' => []])->assertForbidden();
        $this->assertSame(1, $count->fresh()->version);
        $this->assertNull($this->countLine($count)->fresh()->actual_qty);
        $this->assertSame('38.000', StockBalance::query()->sum('qty'));
    }

    public function test_office_can_approve_return_and_cancel_counts_without_closing_the_shift(): void
    {
        $this->stock();
        $count = $this->saveCount($this->beginCount());
        app(SubmitStockCount::class)->handle($this->actor, $count->id, 'submit-for-office', ['version' => $count->version]);
        $this->webActor();
        $component = Livewire::test(Show::class, ['count' => $count->id])->call('prepare', 'return')->set('returnReason', 'Kiểm tra lại số cân')
            ->call('confirm')->assertHasNoErrors()->assertSee('Kiểm tra lại số cân');
        $count->refresh();
        $this->assertSame('DRAFT', $count->status);
        $component->call('prepare', 'cancel')->call('confirm')->assertHasNoErrors();
        $this->assertSame('CANCELLED', $count->fresh()->status);
        $this->assertSame('OPEN', Shift::query()->findOrFail($this->shift)->status);
        $next = $this->saveCount($this->beginCount('count-for-approval'), key: 'save-for-approval');
        app(SubmitStockCount::class)->handle($this->actor, $next->id, 'submit-for-approval', ['version' => $next->version]);
        Livewire::test(Show::class, ['count' => $next->id])->call('prepare', 'approve')->call('confirm')->assertHasNoErrors();
        $this->assertSame('APPROVED', $next->fresh()->status);
        $this->assertSame('COUNTING', Shift::query()->findOrFail($this->shift)->status);
        $this->assertSame('38.000', StockBalance::query()->sum('qty'));
        $this->assertDatabaseCount('shift_close_snapshots', 0);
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
}
