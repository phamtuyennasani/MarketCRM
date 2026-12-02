<?php

namespace App\Modules\Inventory\Resources;

use App\Models\Lot;
use App\Models\OpeningBalance;
use App\Models\Product;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Inventory\InventoryAccess;

final class OpeningResource
{
    public function __construct(private InventoryAccess $reads, private Access $access, private LotResource $lots) {}

    /** @return array<string, mixed> */
    public function summary(User $actor, OpeningBalance $document): array
    {
        $this->reads->opening($actor, $document);
        $canEdit = $document->status === 'DRAFT' && $this->access->allows($actor, 'opening-balances.manage', $document->site_id);
        $canPost = $canEdit;
        foreach ($document->draft_lines ?? [] as $line) {
            $hasCost = ($line['unit_cost'] ?? null) !== null || ($line['cost_due_date'] ?? null) !== null;
            if (($hasCost && ! $this->reads->costs($actor, $document->site_id))
                || (($line['supplier_id'] ?? null) !== null && ! $this->access->allows($actor, 'suppliers.view', $document->site_id))) {
                $canEdit = false;
            }
            if ($hasCost && ! $this->access->allows($actor, 'costs.manage', $document->site_id)) {
                $canPost = false;
            }
        }

        return ['id' => $document->id, 'code' => $document->code, 'site_id' => $document->site_id,
            'site' => ['id' => $document->site_id, 'code' => $document->site->code, 'name' => $document->site->name],
            'status' => $document->status, 'version' => $document->version, 'opening_at' => $document->opening_at->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'total_qty' => $document->total_qty, 'counted_total_qty' => $document->counted_total_qty, 'count_confirmed' => $document->count_confirmed,
            'posted_at' => $document->posted_at?->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'permissions' => ['edit' => $canEdit, 'post' => $canPost, 'manage' => $this->access->allows($actor, 'opening-balances.manage', $document->site_id), 'costs_view' => $this->reads->costs($actor, $document->site_id), 'costs_manage' => $this->access->allows($actor, 'costs.manage', $document->site_id)]];
    }

    /** @return array<string, mixed> */
    public function make(User $actor, OpeningBalance $document): array
    {
        $summary = $this->summary($actor, $document);
        $costs = $this->reads->costs($actor, $document->site_id);
        $suppliers = $this->access->allows($actor, 'suppliers.view', $document->site_id);
        $lines = [];
        if ($document->status === 'DRAFT') {
            foreach ($document->draft_lines ?? [] as $line) {
                $row = array_intersect_key($line, array_flip(['lot_id', 'lot_code', 'product_id', 'condition', 'qty', 'origin_received_at', 'fifo_at', 'fifo_date_estimated', 'fifo_estimation_reason', 'notes']));
                if (isset($line['product_id'])) {
                    $product = Product::on($document->getConnectionName())->whereKey($line['product_id'])->first();
                    $row['product'] = $product?->only(['id', 'code', 'name']);
                }
                if ($costs) {
                    $row += array_intersect_key($line, array_flip(['unit_cost', 'cost_due_date']));
                }
                if ($suppliers) {
                    $row += array_intersect_key($line, ['supplier_id' => true]);
                }
                if (($line['lot_id'] ?? null) !== null) {
                    $lot = Lot::on($document->getConnectionName())->whereKey($line['lot_id'])->first();
                    if ($lot) {
                        // Before posting at the destination, access comes from the
                        // original opening. Read sensitive fields under that scope.
                        $origin = $lot->openingBalance;
                        $visible = $origin && $origin->status === 'POSTED'
                            && ($this->access->allows($actor, 'opening-balances.manage', $origin->site_id) || $this->access->allows($actor, 'stock.view', $origin->site_id));
                        if ($visible) {
                            $metadata = $this->lots->make($actor, $lot, $origin->site_id);
                            if (! $costs) {
                                unset($metadata['unit_cost'], $metadata['cost_status'], $metadata['cost_due_date']);
                            }
                            if (! $suppliers) {
                                unset($metadata['supplier']);
                            }
                            $row['lot'] = $metadata;
                        }
                    }
                }
                $lines[] = $row;
            }
        } else {
            foreach ($document->lines()->with('lot.product')->orderBy('line_no')->get() as $line) {
                $row = ['id' => $line->id, 'lot_id' => $line->lot_id, 'lot' => $this->lots->make($actor, $line->lot, $document->site_id), 'condition' => $line->condition, 'qty' => $line->qty, 'notes' => $line->notes];
                if ($costs) {
                    $row['unit_cost'] = $line->unit_cost;
                }
                $lines[] = $row;
            }
        }

        return [...$summary, 'notes' => $document->notes, 'lines' => $lines];
    }
}
