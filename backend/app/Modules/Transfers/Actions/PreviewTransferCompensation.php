<?php

declare(strict_types=1);

namespace App\Modules\Transfers\Actions;

use App\Models\User;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Transfers\Data\TransferCompensationData;
use App\Modules\Transfers\Services\TransferCompensationFacts;
use App\Modules\Transfers\Services\TransferCompensationPreparation;
use App\Modules\Transfers\Services\TransferCompensationToken;
use App\Support\Errors\DomainError;

final class PreviewTransferCompensation
{
    public function __construct(private ReadSnapshot $reads, private TransferCompensationPreparation $preparation,
        private TransferCompensationFacts $facts, private TransferCompensationToken $tokens) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function handle(User $actor, string $transferId, string $caseId, array $input): array
    {
        $data = TransferCompensationData::command($input, 'PREVIEW');

        return $this->reads->run(function () use ($actor, $transferId, $caseId, $data): array {
            $prepared = $this->preparation->scope($actor, $transferId, $caseId, $data['site_id'], $data['version'], connection: 'mysql_report');
            $case = $prepared['case'];
            if ($case->status !== 'WAITING') {
                throw new DomainError('TRANSFER_COMPENSATION_STATE_INVALID', 'Hồ sơ không còn chờ áp dụng.');
            }
            $facts = $this->facts->read($prepared['transfer'], $case, connection: 'mysql_report');

            return ['compensation_id' => $case->id, 'transfer_id' => $case->transfer_id, 'site_id' => $data['site_id'], 'version' => $case->version,
                'transfer_version' => $prepared['transfer']->version,
                'status' => $case->status, 'chain' => $facts['chain'], 'wait_reasons' => $facts['wait_reasons'],
                ...$this->tokens->issue($actor, $case, $data['site_id'], $this->tokens->snapshot($case, $facts))];
        });
    }
}
