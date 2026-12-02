<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Queries;

use App\Models\Reason;
use App\Models\User;
use App\Modules\Inventory\StockCountAccess;
use Illuminate\Database\Connection;

final class StockOperationCatalog
{
    public function __construct(private StockCountAccess $reads, private ReadSnapshot $snapshot) {}

    /** @return list<array{lot_id: string, lot_code: string, product_name: string, product_code: string, condition: string, qty: string}> */
    public function balances(User $actor, string $siteId): array
    {
        $this->reads->site($actor, $siteId);

        return $this->snapshot->run(fn (Connection $db): array => array_values($db->table('stock_balances as b')
            ->join('stock_locations as p', 'p.id', '=', 'b.location_id')->join('lots as l', 'l.id', '=', 'b.lot_id')
            ->join('products as pr', 'pr.id', '=', 'l.product_id')->where('p.type', 'SITE')->where('p.site_id', $siteId)->where('b.qty', '>', 0)
            ->orderBy('pr.name')->orderBy('l.fifo_at')->orderBy('l.id')->orderBy('b.condition')
            ->get(['l.id as lot_id', 'l.lot_code', 'pr.code as product_code', 'pr.name as product_name', 'b.condition', 'b.qty'])
            ->map(fn ($row): array => ['lot_id' => $row->lot_id, 'lot_code' => $row->lot_code, 'product_name' => $row->product_name,
                'product_code' => $row->product_code, 'condition' => $row->condition, 'qty' => $row->qty])->all()));
    }

    /** @return list<array{id: string, code: string, name: string, type: string}> */
    public function reasons(User $actor, string $siteId): array
    {
        $this->reads->site($actor, $siteId);

        return array_values(Reason::query()->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name', 'type'])->map(fn (Reason $reason): array => [
            'id' => $reason->id, 'code' => $reason->code, 'name' => $reason->name, 'type' => $reason->type,
        ])->all());
    }
}
