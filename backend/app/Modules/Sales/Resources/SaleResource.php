<?php

declare(strict_types=1);

namespace App\Modules\Sales\Resources;

use App\Models\CashSession;
use App\Models\Sale;
use App\Models\SaleGroup;
use App\Models\SaleItem;
use App\Models\Shift;
use App\Models\SitePaymentSetting;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Payments\Contracts\PaymentInformation;
use App\Modules\Sales\SalesAccess;
use App\Modules\Sales\Services\SaleCorrectionState;
use App\Support\Decimal\Quantity;

final class SaleResource
{
    public function __construct(private SalesAccess $reads, private Access $access, private SaleCorrectionState $states, private PaymentInformation $payments) {}

    /** @param array<string, mixed>|null $state
     * @return array<string, mixed>
     */
    public function summary(User $actor, Sale $sale, ?array $state = null): array
    {
        $this->reads->sale($actor, $sale);
        $paymentInfo = $this->payments->saleSummary($actor, $sale);
        $state ??= $this->states->read($sale);
        $currentShift = Shift::on($sale->getConnectionName())->with('period')->where('site_id', $sale->site_id)->whereIn('status', ['OPEN', 'COUNTING'])->first();
        $ready = $sale->site->is_active && $sale->site->opening_status === 'READY_TO_OPERATE'
            && $currentShift?->status === 'OPEN';
        $stockReady = $ready && $sale->shift->operating_mode === 'STOCK_ONLY'
            && $currentShift->operating_mode === 'STOCK_ONLY';
        $cashReady = false;
        if (config('crm.schema_profile') === 'full') {
            $setting = SitePaymentSetting::on($sale->getConnectionName())->with('batch')->where('site_id', $sale->site_id)->first();
            if (in_array($setting?->batch?->state, ['ACTIVE', 'LEGACY_FROZEN'], true)) {
                $stockReady = false;
            }
            if ($ready && $currentShift->operating_mode === 'STOCK_AND_CASH' && config('payments.enabled') === true
                && $this->access->allows($actor, 'payments.view', $sale->site_id) && $setting?->enabled
                && $setting->batch?->state === 'ACTIVE' && $setting->activation_epoch_id !== null
                && $setting->activation_epoch_id === $setting->batch->activation_epoch_id) {
                $cashReady = CashSession::on($sale->getConnectionName())->where('site_id', $sale->site_id)
                    ->where('shift_id', $currentShift->id)->where('business_period_id', $currentShift->business_period_id)
                    ->where('expected_operating_mode', 'STOCK_AND_CASH')->where('state', 'OPEN')->exists();
            }
        }
        $correctionReady = $stockReady || $cashReady;
        $remaining = Quantity::of($state['remaining_qty'])->isPositive();
        $customers = $this->access->allows($actor, 'customers.view', $sale->site_id);
        $result = ['id' => $sale->id, 'code' => $sale->code, 'status' => $sale->status, 'version' => $sale->version,
            'site_id' => $sale->site_id, 'site' => $sale->site->only(['id', 'code', 'name']),
            'shift_id' => $sale->shift_id, 'business_period_id' => $sale->business_period_id,
            'period' => ['id' => $sale->period->id, 'code' => $sale->period->code, 'label' => $sale->period->label],
            'operating_mode' => $sale->shift->operating_mode, 'sale_kind' => $sale->sale_kind, ...$paymentInfo,
            'seller' => $sale->seller->only(['id', 'name']), 'posted_at' => $sale->posted_at->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'total_qty' => $sale->total_qty, 'total_amount' => $sale->total_amount, 'notes' => $sale->notes,
            'display_status' => $state['is_voided'] ? 'VOIDED' : ($state['returned_qty'] === '0.000' ? 'POSTED' : ($remaining ? 'PARTIALLY_RETURNED' : 'FULLY_RETURNED')),
            'returned_qty' => $state['returned_qty'], 'remaining_qty' => $state['remaining_qty'], 'remaining_amount' => $state['remaining_amount'],
            'current_shift' => $currentShift ? ['id' => $currentShift->id, 'version' => $currentShift->version, 'status' => $currentShift->status, 'operating_mode' => $currentShift->operating_mode, 'period' => $currentShift->period->only(['id', 'code', 'label'])] : null,
            'permissions' => ['customers_view' => $customers, 'stock_view' => $this->access->allows($actor, 'stock.view', $sale->site_id),
                'void' => $correctionReady && ! $state['is_voided'] && $state['returned_qty'] === '0.000' && $currentShift->id === $sale->shift_id
                    && $this->access->allows($actor, 'sales.reverse', $sale->site_id),
                'return' => $correctionReady && ! $state['is_voided'] && $remaining && $this->access->allows($actor, 'sales.return', $sale->site_id),
                'prices_correct' => $stockReady && ! $state['is_voided'] && $remaining && $this->access->allows($actor, 'sales.prices.correct', $sale->site_id),
                'wastage_create' => $this->access->allows($actor, 'wastage.create', $sale->site_id)]];
        if ($customers) {
            $result['customer_id'] = $sale->customer_id;
            $result['customer'] = $sale->customer?->only(['id', 'code', 'name', 'type']);
        }

        return $result;
    }

    /** @return array<string, mixed> */
    public function make(User $actor, Sale $sale): array
    {
        $this->reads->sale($actor, $sale);
        $state = $this->states->read($sale);
        $result = $this->summary($actor, $sale, $state);
        $result['source_fingerprint'] = $state['source_fingerprint'];
        $result['corrections'] = $state['corrections'];
        $result['returns'] = $state['returns'];
        $states = array_column($state['items'], null, 'sale_item_id');
        $result['groups'] = $sale->groups()->with(['product', 'items.lot'])->orderBy('group_no')->get()->map(function (SaleGroup $group) use ($states): array {
            return ['id' => $group->id, 'group_no' => $group->group_no, 'product_id' => $group->product_id,
                'product' => $group->product->only(['id', 'code', 'name']), 'total_qty' => $group->total_qty,
                'unit_price' => $group->unit_price, 'confirmed_amount' => $group->confirmed_amount, 'rounding_rule' => $group->rounding_rule,
                'items' => $group->items->sortBy('line_no')->values()->map(fn (SaleItem $item) => ['id' => $item->id, 'line_no' => $item->line_no,
                    'lot_id' => $item->lot_id, 'lot_code' => $item->lot->lot_code, 'fifo_at' => $item->lot->fifo_at->utc()->format('Y-m-d\TH:i:s.u\Z'),
                    'qty' => $item->qty, 'unit_price' => $item->unit_price, 'exact_amount' => $item->exact_amount,
                    'line_amount' => $item->line_amount, 'rounding_allocation' => $item->rounding_allocation,
                    'returned_qty' => $states[$item->id]['returned_qty'], 'remaining_qty' => $states[$item->id]['remaining_qty'],
                    'effective_remaining_amount' => $states[$item->id]['effective_remaining_amount'], 'current_unit_price' => $states[$item->id]['current_unit_price'],
                    'price_basis' => $states[$item->id]['price_basis'] === null ? null : array_intersect_key($states[$item->id]['price_basis'], array_flip(['id', 'basis_version']))])->all()];
        })->all();

        return $result;
    }
}
