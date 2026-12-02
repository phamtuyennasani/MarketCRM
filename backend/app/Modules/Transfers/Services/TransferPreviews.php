<?php

declare(strict_types=1);

namespace App\Modules\Transfers\Services;

use App\Models\User;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Transfers\Data\TransferData;
use Illuminate\Support\Facades\Validator;

final class TransferPreviews
{
    public function __construct(private ReadSnapshot $reads, private TransferPreparation $preparation, private TransferToken $tokens) {}

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function handle(User $actor, string $id, array $input, string $kind): array
    {
        Validator::make(['transfer_id' => $id], ['transfer_id' => ['required', 'uuid']])->validate();
        $data = TransferData::command($input, $kind);

        return $this->reads->run(function () use ($actor, $id, $data, $kind): array {
            $prepared = $this->preparation->prepare($actor, $id, $kind, $data, connection: 'mysql_report');

            return ['transfer_id' => $id, 'site_id' => $prepared['shift']->site_id, 'version' => $prepared['transfer']->version,
                'expected_shift_id' => $prepared['shift']->id, 'source_fingerprint' => $prepared['state']['source_fingerprint'],
                'lines' => $prepared['allocation']['lines'], 'totals' => $prepared['allocation']['totals'],
                ...$this->tokens->issue($actor, $id, $kind, $data, $prepared['snapshot'])];
        });
    }
}
