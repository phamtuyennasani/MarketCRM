<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Sales\Queries\SaleReturnFinancialStatus;
use App\Modules\Sales\SaleCorrectionCommands;

final class ReceiveSaleReturn
{
    public const string OPERATION = 'sales.return.receive';

    public function __construct(private SaleCorrectionCommands $commands, private SaleReturnFinancialStatus $financialStatus, private Access $access) {}

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function handle(User $actor, string $saleId, string $requestKey, array $input): array
    {
        $result = $this->commands->handle($actor, $saleId, $requestKey, $input, 'RETURN');
        $status = $this->financialStatus->current($actor, $result['document_id'], $result['site_id']);
        if ($status !== null) {
            $result['effective_financial_status'] = $status;
        }
        if (! $this->access->allows($actor, 'customers.view', $result['site_id'])) {
            unset($result['settlement']['recipient_reference']);
        }

        return $result;
    }
}
