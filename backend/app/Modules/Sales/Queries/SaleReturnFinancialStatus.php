<?php

declare(strict_types=1);

namespace App\Modules\Sales\Queries;

use App\Models\ReturnFinancialResolution;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\Refunds\Services\ReturnFinancialState;

/** Current presentation state is separate from the immutable stock command snapshot. */
final class SaleReturnFinancialStatus
{
    public function __construct(private Access $access, private ReadSnapshot $snapshots, private ReturnFinancialState $returns) {}

    public function current(User $actor, string $returnId, string $siteId): ?string
    {
        return $this->snapshots->run(fn (): ?string => $this->inSnapshot($actor, $returnId, $siteId));
    }

    /** Called only inside the caller's existing report snapshot. */
    public function inSnapshot(User $actor, string $returnId, string $siteId): ?string
    {
        if (! $this->access->allows($actor, 'payments.view', $siteId)) {
            return null;
        }
        $resolution = ReturnFinancialResolution::on('mysql_report')->where('source_kind', 'RETURN')
            ->where('source_id', $returnId)->where('site_id', $siteId)->first(['id']);
        if ($resolution === null) {
            return null;
        }

        return $this->returns->read($resolution->id)->body['financial_status'];
    }
}
