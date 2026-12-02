<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Models\User;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Sales\Data\SaleCorrectionData;
use App\Modules\Sales\Services\SaleCorrectionPreparation;
use App\Modules\Sales\Services\SaleCorrectionToken;
use Illuminate\Support\Facades\Validator;

final class PreviewSalePriceCorrection
{
    public function __construct(private ReadSnapshot $reads, private SaleCorrectionPreparation $preparation, private SaleCorrectionToken $tokens) {}

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function handle(User $actor, string $saleId, array $input): array
    {
        Validator::make(['sale_id' => $saleId], ['sale_id' => ['required', 'uuid']])->validate();
        $data = SaleCorrectionData::from($input, 'PRICE');

        return $this->reads->run(function () use ($actor, $saleId, $data): array {
            $prepared = $this->preparation->prepare($actor, $saleId, 'PRICE', $data, connection: 'mysql_report');
            $known = array_column($prepared['state']['items'], null, 'sale_item_id');
            $items = [];
            foreach ($prepared['allocation']['items'] as $line) {
                $source = $known[$line['sale_item_id']];
                $items[] = [...$line, 'lot_code' => $source['lot_code'], 'unit_price' => $source['unit_price'], 'current_unit_price' => $source['current_unit_price'],
                    'product' => ['id' => $source['product_id'], 'code' => $source['product_code'], 'name' => $source['product_name']]];
            }

            return ['site_id' => $data['site_id'], 'sale_id' => $saleId, 'expected_shift_id' => $prepared['shift']->id,
                'source_fingerprint' => $prepared['state']['source_fingerprint'], 'groups' => $prepared['allocation']['groups'],
                'items' => $items, 'totals' => $prepared['allocation']['totals'],
                ...$this->tokens->issue($actor, $saleId, 'PRICE', $data, $prepared['snapshot'])];
        });
    }
}
