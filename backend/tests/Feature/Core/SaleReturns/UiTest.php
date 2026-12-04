<?php

namespace Tests\Feature\Core\SaleReturns;

use App\Livewire\Returns\Form;
use App\Livewire\Returns\Index;
use App\Livewire\Returns\Show;
use App\Livewire\Sales\PriceCorrectionForm;
use App\Livewire\Sales\VoidForm;
use App\Models\Permission;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

class UiTest extends SaleReturnTestCase
{
    public function test_return_void_and_price_entry_are_flutter_only_while_office_reads_documents(): void
    {
        $this->stock();
        $sale = $this->sale();
        $this->actingAs($this->actor, 'web');
        foreach ([Form::class, VoidForm::class, PriceCorrectionForm::class] as $component) {
            Livewire::test($component, ['sale' => $sale->id])->assertForbidden();
        }
        foreach (['crm.sales.return', 'crm.sales.void', 'crm.sales.price-correction'] as $route) {
            $this->get(route($route, $sale->id))->assertForbidden();
        }
        $this->assertDatabaseCount('sale_returns', 0);
        $this->assertDatabaseCount('sale_corrections', 0);
        $received = $this->receive($sale);
        Livewire::test(Show::class, ['return' => $received['document_id']])->assertSee('Chờ xử lý tài chính')->assertSee('SALE-LOT-1')->assertDontSee('Giá vốn');
        Livewire::test(Index::class)->assertSee($sale->code);
    }

    public function test_filters_keep_invalid_local_date_visible_and_readonly_links_do_not_offer_stock_bypass(): void
    {
        $this->stock();
        $sale = $this->sale();
        $return = $this->receive($sale);
        $this->actingAs($this->actor, 'web');
        Livewire::test(Index::class)->set('fromAt', '2026-02-30T12:00')->assertSet('fromAt', '2026-02-30T12:00')->assertSee('Ngày giờ tra cứu không hợp lệ');
        $this->actor->roles()->sole()->permissions()->detach(Permission::query()->whereIn('code', ['sales.return', 'sales.reverse', 'sales.prices.correct', 'stock.view'])->pluck('id'));
        $this->get(route('crm.returns.show', $return['document_id']))->assertOk()->assertSee('Chờ xử lý tài chính')->assertDontSee('/crm/lots/', false);
        $this->get(route('crm.sales.return', $sale->id))->assertForbidden();
        $this->get(route('crm.sales.price-correction', $sale->id))->assertForbidden();
        $this->get(route('crm.sales.void', $sale->id))->assertForbidden();
    }

    /** @return Testable<Form> */
}
