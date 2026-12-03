<?php

declare(strict_types=1);

namespace App\Modules\Payments\CashClose\Services;

use App\Modules\Payments\CashClose\Support\CashCloseGuard as Guard;

/** Traverse structural source edges before any recursive origin proof. No cash projection reads. */
final class CashAncestry
{
    public function __construct(private CashCloseRows $rows) {}

    /** @param list<string> $path */
    public function assertAcyclic(string $cashId, string $connection, bool $lock = false, array $path = []): void
    {
        Guard::check(! in_array($cashId, $path, true) && count($path) < 64, 'CASH_HANDOVER_SOURCE_CYCLE');
        $path[] = $cashId;
        foreach ($this->rows->read('cash_source_uses', $connection, ['cash_session_id' => $cashId], $lock) as $use) {
            $source = $this->rows->row('cash_sources', $use['cash_source_id'], $connection, $lock);
            if ($source['source_kind'] !== 'HANDOVER_RECEIPT') {
                continue;
            }
            $receipt = $this->rows->row('cash_handover_receipts', $source['handover_receipt_id'], $connection, $lock);
            $this->assertAcyclic($receipt['source_cash_session_id'], $connection, $lock, $path);
        }
    }
}
