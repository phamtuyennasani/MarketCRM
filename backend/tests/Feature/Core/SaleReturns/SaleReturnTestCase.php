<?php

namespace Tests\Feature\Core\SaleReturns;

use App\Models\Sale;
use App\Models\SaleItem;
use App\Modules\Sales\Actions\AdjustSalePrice;
use App\Modules\Sales\Actions\PreviewSalePriceCorrection;
use App\Modules\Sales\Actions\PreviewSaleReturn;
use App\Modules\Sales\Actions\ReceiveSaleReturn;
use App\Modules\Sales\Actions\VoidSale;
use App\Modules\Sales\Services\SaleCorrectionState;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use App\Modules\Shifts\Actions\OpenShift;
use Tests\Feature\Core\StockCounts\StockCountTestCase;

abstract class SaleReturnTestCase extends StockCountTestCase
{
    protected function sale(string $qty = '10', string $price = '10'): Sale
    {
        return Sale::query()->findOrFail($this->postSale($this->confirmed($this->input($qty, $price)))['document_id']);
    }

    /** @param list<array<string, mixed>>|null $lines
     * @return array<string, mixed>
     */
    protected function returnInput(Sale $sale, ?array $lines = null): array
    {
        $item = $sale->items()->orderBy('line_no')->firstOrFail();

        return ['site_id' => $this->site->id, 'expected_shift_id' => $this->shift, 'reason' => 'Khách trả hàng thực tế',
            'lines' => $lines ?? [['sale_item_id' => $item->id, 'qty' => '2', 'disposition' => 'SELLABLE']]];
    }

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    protected function confirmedReturn(Sale $sale, array $input): array
    {
        return [...$input, 'preview_token' => app(PreviewSaleReturn::class)->handle($this->actor, $sale->id, $input)['preview_token']];
    }

    /** @param list<array<string, mixed>>|null $lines
     * @return array<string, mixed>
     */
    protected function receive(Sale $sale, ?array $lines = null, string $key = 'return-first'): array
    {
        return app(ReceiveSaleReturn::class)->handle($this->actor, $sale->id, $key, $this->confirmedReturn($sale, $this->returnInput($sale, $lines)));
    }

    /** @return array<string, mixed> */
    protected function priceInput(Sale $sale, string $price): array
    {
        return ['site_id' => $this->site->id, 'expected_shift_id' => $this->shift, 'reason' => 'Xác nhận sửa giá bán',
            'groups' => $sale->groups()->orderBy('group_no')->get()->map(fn ($group): array => ['sale_group_id' => $group->id, 'new_unit_price' => $price])->all()];
    }

    /** @return array<string, mixed> */
    protected function reprice(Sale $sale, string $price, string $key = 'price-first'): array
    {
        $input = $this->priceInput($sale, $price);
        $preview = app(PreviewSalePriceCorrection::class)->handle($this->actor, $sale->id, $input);

        return app(AdjustSalePrice::class)->handle($this->actor, $sale->id, $key, [...$input, 'confirmed_price_change' => true, 'preview_token' => $preview['preview_token']]);
    }

    /** @return array<string, mixed> */
    protected function voidInput(Sale $sale): array
    {
        return ['site_id' => $this->site->id, 'expected_shift_id' => $this->shift, 'reason' => 'Nhập nhầm đơn, hàng chưa giao',
            'confirmed_not_delivered' => true, 'source_fingerprint' => app(SaleCorrectionState::class)->read($sale)['source_fingerprint']];
    }

    /** @return array<string, mixed> */
    protected function voidSale(Sale $sale, string $key = 'void-first'): array
    {
        return app(VoidSale::class)->handle($this->actor, $sale->id, $key, $this->voidInput($sale));
    }

    protected function nextShift(): void
    {
        $period = app(CreateBusinessPeriod::class)->handle($this->actor, 'return-next-period', ['start_date' => '2026-12-03', 'end_date' => '2026-12-04']);
        app(ActivateBusinessPeriod::class)->handle($this->actor, 'return-next-active', ['business_period_id' => $period['document_id'], 'version' => 1]);
        $this->shift = app(OpenShift::class)->handle($this->actor, 'return-next-open', ['site_id' => $this->site->id, 'business_period_id' => $period['document_id']])['document_id'];
    }

    /** @return list<array<string, mixed>> */
    protected function allReturnLines(Sale $sale, string $disposition = 'SELLABLE'): array
    {
        return $sale->items()->orderBy('line_no')->get()->map(fn (SaleItem $item): array => ['sale_item_id' => $item->id, 'qty' => $item->qty, 'disposition' => $disposition])->all();
    }
}
