<?php

declare(strict_types=1);

namespace Tests\Feature\Core\Payments;

use App\Models\Shift;
use Tests\Feature\Core\StockCounts\StockCountTestCase;

final class CashCloseSurfaceTest extends StockCountTestCase
{
    public function test_stock_only_count_and_crm_cycle_closes_without_creating_cash_documents(): void
    {
        $this->stock();
        $count = $this->approveCount($this->saveCount($this->beginCount()));
        $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);
        $this->get('/crm/stock-counts/'.$count->id)->assertOk()->assertDontSee('Đối chiếu quỹ và chốt cùng kho');
        $this->closeCount($count);
        $this->assertSame(['STOCK_ONLY', 'CLOSED'], [Shift::query()->whereKey($this->shift)->firstOrFail()->operating_mode,
            Shift::query()->whereKey($this->shift)->firstOrFail()->status]);
        $this->assertDatabaseCount('cash_counts', 0);
        $this->assertDatabaseCount('cash_handovers', 0);
        $this->assertDatabaseCount('cash_fund_movements', 0);
    }
}
