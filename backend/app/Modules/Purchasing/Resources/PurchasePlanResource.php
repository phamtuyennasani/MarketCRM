<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Resources;

use App\Models\PurchasePlan;
use App\Models\PurchasePlanLine;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Purchasing\PurchasingAccess;
use App\Support\Decimal\Quantity;

final class PurchasePlanResource
{
    public function __construct(private PurchasingAccess $reads, private Access $access) {}

    /** @return array<string, mixed> */
    public function summary(User $actor, PurchasePlan $plan): array
    {
        $this->reads->plan($actor, $plan);
        $manage = $this->access->allows($actor, 'purchase-plans.manage', $plan->site_id);
        $active = $plan->site->is_active;
        $suppliers = $this->access->allows($actor, 'suppliers.view', $plan->site_id);
        $costs = $this->access->allows($actor, 'costs.view', $plan->site_id);
        $manageCosts = $this->access->allows($actor, 'costs.manage', $plan->site_id);
        $hasCosts = $plan->lines()->whereNotNull('optional_expected_cost')->exists();
        $result = ['id' => $plan->id, 'code' => $plan->code, 'site_id' => $plan->site_id,
            'site' => $plan->site->only(['id', 'code', 'name']), 'expected_date' => $plan->expected_date->format('Y-m-d'),
            'status' => $plan->status, 'version' => $plan->version, 'notes' => $plan->notes,
            'sent_at' => $plan->sent_at?->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'closed_at' => $plan->closed_at?->utc()->format('Y-m-d\TH:i:s.u\Z'), 'close_reason' => $plan->close_reason,
            'cancelled_at' => $plan->cancelled_at?->utc()->format('Y-m-d\TH:i:s.u\Z'), 'cancel_reason' => $plan->cancel_reason,
            'completed_at' => $plan->completed_at?->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'permissions' => ['manage' => $manage, 'edit' => $active && $manage && $suppliers && (! $hasCosts || $costs) && $plan->status === 'DRAFT',
                'send' => $active && $manage && $plan->status === 'DRAFT',
                'cancel' => $active && $manage && in_array($plan->status, ['DRAFT', 'SENT'], true),
                'close_short' => $active && $manage && in_array($plan->status, ['SENT', 'PARTIAL'], true),
                'copy' => $active && $manage && $suppliers && (! $hasCosts || ($costs && $manageCosts)),
                'receive' => $active && $plan->site->opening_status === 'READY_TO_OPERATE'
                    && in_array($plan->status, ['SENT', 'PARTIAL'], true) && $this->access->allows($actor, 'goods-receipts.create', $plan->site_id),
                'suppliers_view' => $suppliers, 'costs_view' => $costs, 'costs_manage' => $manageCosts]];
        if ($suppliers) {
            $result['supplier_id'] = $plan->supplier_id;
            $result['supplier'] = $plan->supplier->only(['id', 'code', 'name']);
        }

        return $result;
    }

    /** @return array<string, mixed> */
    public function make(User $actor, PurchasePlan $plan): array
    {
        $result = $this->summary($actor, $plan);
        $costs = $this->access->allows($actor, 'costs.view', $plan->site_id);
        $result['lines'] = $plan->lines()->with('product')->orderBy('line_no')->get()->map(function (PurchasePlanLine $line) use ($costs): array {
            $remaining = Quantity::of($line->planned_qty)->minus(Quantity::of($line->received_qty));
            $row = ['id' => $line->id, 'line_no' => $line->line_no, 'product_id' => $line->product_id,
                'product' => $line->product->only(['id', 'code', 'name']), 'expected_date' => $line->expected_date->format('Y-m-d'),
                'planned_qty' => $line->planned_qty, 'received_qty' => $line->received_qty,
                'remaining_qty' => $remaining->isNegative() ? '0.000' : $remaining->toString(),
                'proposed_sale_price' => $line->proposed_sale_price, 'notes' => $line->notes];
            if ($costs) {
                $row['optional_expected_cost'] = $line->optional_expected_cost;
            }

            return $row;
        })->all();

        return $result;
    }
}
