<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Actions;

use App\Models\Lot;
use App\Models\LotCostVersion;
use App\Models\User;
use App\Modules\Audit\AuditWriter;
use App\Modules\Inventory\Data\LotCostData;
use App\Modules\Inventory\Services\LotCostAccess;
use App\Modules\Inventory\Services\LotValuationRequests;
use App\Support\Clock\Clock;
use App\Support\Commands\CommandContext;
use App\Support\Commands\CommandRunner;
use App\Support\Errors\DomainError;
use Illuminate\Support\Facades\Validator;

final class PostLotCostVersion
{
    public const string OPERATION = 'inventory.lot-cost.post';

    public function __construct(private CommandRunner $commands, private LotCostAccess $access, private LotValuationRequests $requests,
        private AuditWriter $audit, private Clock $clock) {}

    /**
     * @param  array<string,mixed>  $input
     * @return array<string,mixed>
     */
    public function handle(User $actor, string $lotId, string $requestKey, array $input): array
    {
        Validator::make(['lot_id' => $lotId], ['lot_id' => ['required', 'uuid']])->validate();
        $data = LotCostData::command($input);
        $context = new CommandContext($actor->id, self::OPERATION, $requestKey, $data['site_id']);

        return $this->commands->run($context, ['lot_id' => $lotId, 'data' => $data], function () use ($actor, $lotId, $data, $context): array {
            $scope = Lot::query()->whereKey($lotId)->firstOrFail();
            $this->access->manage($actor, $scope, $data['site_id']);
            $lot = Lot::query()->whereKey($lotId)->lockForUpdate()->firstOrFail();
            $this->access->manage($actor, $lot, $data['site_id']);
            if ($lot->version !== $data['version']) {
                throw new DomainError('LOT_COST_VERSION_CONFLICT', 'Lô đã thay đổi. Hãy đọc lại trước khi chốt giá.');
            }
            $last = (int) (LotCostVersion::query()->where('lot_id', $lot->id)->max('version') ?? 0);
            if ($lot->version >= 4294967295 || $last >= 4294967295) {
                throw new DomainError('LOT_COST_VERSION_LIMIT', 'Phiên bản giá lô vượt giới hạn lưu.', 422);
            }
            $before = ['version' => $lot->version, 'cost_status' => $lot->cost_status, 'current_cost_version_id' => $lot->current_cost_version_id];
            $cost = LotCostVersion::query()->create(['lot_id' => $lot->id, 'unit_cost' => $data['unit_cost'], 'version' => $last + 1,
                'recorded_by' => $actor->id, 'recorded_at' => $this->clock->now(), 'reason' => $data['reason']]);
            $lot->fill(['current_valuation_run_id' => null, 'current_cost_version_id' => $cost->id, 'cost_status' => 'KNOWN', 'version' => $lot->version + 1])->save();
            $request = $this->requests->recordWithinTransaction($lot, $cost);
            $result = ['document_id' => $cost->id, 'type' => 'LOT_COST_VERSION', 'lot_id' => $lot->id, 'site_id' => $data['site_id'], 'version' => $lot->version,
                'cost_version_id' => $cost->id, 'cost_version' => $cost->version, 'unit_cost' => $cost->unit_cost,
                'recorded_at' => $cost->recorded_at->utc()->format('Y-m-d\TH:i:s.u\Z'), 'valuation_request_id' => $request->id, 'valuation_status' => $request->status];
            $this->audit->record($context, self::OPERATION, $before, $result, $cost->id);

            return $result;
        }, fn (array $result) => $this->access->result($actor, Lot::query()->whereKey($result['lot_id'])->firstOrFail(), $result['site_id']));
    }
}
