<?php

namespace Tests\Feature\Core\Sales;

use App\Livewire\Sales\Create;
use Livewire\Livewire;

class CheckoutFieldsTest extends SalesTestCase
{
    public function test_stock_only_checkout_is_also_a_flutter_only_operation(): void
    {
        $this->stock();
        $this->actingAs($this->actor);
        Livewire::test(Create::class)->assertForbidden();
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('payment_receipts', 0);
    }
}
