<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Sources;

use App\Models\AdminStockAdjustment;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Identity\StaffSitePolicy;
use App\Support\Errors\DomainError;
use Illuminate\Auth\Access\AuthorizationException;

final class AdminStockAdjustmentStockSourceResolver implements StockSourceResolver
{
    public function __construct(private Access $access, private StaffSitePolicy $staffSitePolicy) {}

    public function siteIds(string $documentId): array
    {
        return [AdminStockAdjustment::query()->whereKey($documentId)->firstOrFail()->site_id];
    }

    public function authorize(User $actor, string $type, string $documentId, array $lines): void
    {
        $adjustment = AdminStockAdjustment::query()->whereKey($documentId)->lockForUpdate()->firstOrFail();
        if ($this->staffSitePolicy->requiresSingleSiteForUser($actor)) {
            throw new AuthorizationException('Tài khoản nhân viên sạp không được thực hiện điều chỉnh tồn quản trị.');
        }
        $this->access->authorize($actor, 'inventory.adjust', $adjustment->site_id);
        if ($type !== 'ADMIN_STOCK_ADJUSTMENT' || $adjustment->status !== 'POSTED' || $adjustment->posted_by !== $actor->id) {
            throw new DomainError('STOCK_SOURCE_NOT_POSTED', 'Chứng từ điều chỉnh tồn chưa được ghi sổ bởi người xác nhận.');
        }
        $sourceLines = $adjustment->lines()->orderBy('line_no')->lockForUpdate()->get();
        $expected = [];
        foreach ($sourceLines as $source) {
            $expected[$source->lot_id.'|'.$source->condition] = $source->qty_delta;
        }
        $actual = [];
        foreach ($lines as $line) {
            if ($line['site_id'] !== $adjustment->site_id || $line['shift_id'] !== null || $line['business_period_id'] !== null) {
                throw new DomainError('STOCK_SOURCE_SCOPE_MISMATCH', 'Phát sinh điều chỉnh tồn quản trị phải khớp sạp chứng từ và không gắn ca POS.');
            }
            $key = $line['lot_id'].'|'.$line['condition'];
            if (isset($actual[$key])) {
                throw new DomainError('STOCK_SOURCE_LINES_MISMATCH', 'Dòng điều chỉnh tồn bị lặp.');
            }
            $actual[$key] = $line['qty_delta'];
        }
        ksort($expected);
        ksort($actual);
        if ($expected === [] || $expected !== $actual) {
            throw new DomainError('STOCK_SOURCE_LINES_MISMATCH', 'Sổ kho phải khớp đầy đủ các dòng điều chỉnh tồn quản trị.');
        }
    }
}
