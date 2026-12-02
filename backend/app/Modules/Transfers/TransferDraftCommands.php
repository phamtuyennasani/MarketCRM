<?php

declare(strict_types=1);

namespace App\Modules\Transfers;

use App\Models\Lot;
use App\Models\StockBalance;
use App\Models\Transfer;
use App\Models\TransferLine;
use App\Models\User;
use App\Modules\Audit\AuditWriter;
use App\Modules\Identity\Access;
use App\Modules\Transfers\Data\TransferData;
use App\Modules\Transfers\Services\TransferLocks;
use App\Support\Clock\Clock;
use App\Support\Commands\CommandContext;
use App\Support\Commands\CommandRunner;
use App\Support\Errors\DomainError;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class TransferDraftCommands
{
    public function __construct(private CommandRunner $commands, private TransferLocks $locks, private TransfersAccess $reads,
        private Access $access, private AuditWriter $audit, private Clock $clock) {}

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function save(User $actor, string $key, array $input, ?string $id = null): array
    {
        Validator::make(['transfer_id' => $id], ['transfer_id' => ['nullable', 'uuid']])->validate();
        $data = TransferData::draft($input, $id !== null);
        $context = new CommandContext($actor->id, $id === null ? 'transfers.create' : 'transfers.update', $key, $data['source_site_id']);

        return $this->commands->run($context, ['transfer_id' => $id, 'data' => $data], function () use ($actor, $id, $data, $context): array {
            $this->reads->viewSite($actor, $data['source_site_id']);
            $this->access->authorize($actor, 'transfers.create', $data['source_site_id']);
            $this->access->authorize($actor, 'stock.view', $data['source_site_id']);
            $scope = $id === null ? null : Transfer::query()->whereKey($id)->firstOrFail();
            if ($scope && $scope->source_site_id !== $data['source_site_id']) {
                $this->reads->view($actor, $scope);
                throw ValidationException::withMessages(['source_site_id' => 'Không chuyển nguồn của phiếu đã tạo sang điểm khác.']);
            }
            $sites = $this->locks->sites([$data['source_site_id'], $data['destination_site_id'], ...($scope ? [$scope->destination_site_id] : [])], lock: true);
            $this->reads->viewSite($actor, $data['source_site_id']);
            $this->access->authorize($actor, 'transfers.create', $data['source_site_id']);
            $this->access->authorize($actor, 'stock.view', $data['source_site_id']);
            if (! $sites[$data['source_site_id']]->is_active || ! $sites[$data['destination_site_id']]->is_active) {
                throw ValidationException::withMessages(['destination_site_id' => 'Hai đầu của phiếu mới phải đang hoạt động.']);
            }
            $transfer = $id === null ? new Transfer : Transfer::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            if ($scope !== null) {
                if ($transfer->source_site_id !== $scope->source_site_id || $transfer->destination_site_id !== $scope->destination_site_id) {
                    throw new DomainError('TRANSFER_CHANGED', 'Phiếu đã đổi hai đầu. Hãy đọc lại trước khi lưu.');
                }
                $this->draftVersion($transfer, $data['version']);
            }
            $lotIds = array_column($data['lines'], 'lot_id');
            $lots = Lot::query()->with('product')->whereIn('id', $lotIds)->get()->keyBy('id');
            $sourceLots = StockBalance::query()->join('stock_locations', 'stock_locations.id', '=', 'stock_balances.location_id')
                ->where('stock_locations.type', 'SITE')->where('stock_locations.site_id', $data['source_site_id'])
                ->where('stock_balances.condition', 'SELLABLE')->where('stock_balances.qty', '>', '0')
                ->whereIn('stock_balances.lot_id', $lotIds)->pluck('stock_balances.lot_id')->all();
            foreach ($data['lines'] as $index => $line) {
                $lot = $lots->get($line['lot_id']);
                if (! $lot || ! $lot->product->is_active || ! in_array($line['lot_id'], $sourceLots, true)) {
                    throw ValidationException::withMessages(['lines.'.$index.'.lot_id' => 'Chọn lô bán được hiện có tại nguồn.']);
                }
            }
            $before = $transfer->exists ? $this->result($transfer) : [];
            $transfer->fill(['code' => $transfer->exists ? $transfer->code : $this->code(),
                'source_site_id' => $data['source_site_id'], 'destination_site_id' => $data['destination_site_id'],
                'status' => 'DRAFT', 'version' => $transfer->exists ? $transfer->version + 1 : 1,
                'created_by' => $transfer->exists ? $transfer->created_by : $actor->id, 'notes' => $data['notes']])->save();
            $transfer->lines()->delete();
            foreach ($data['lines'] as $index => $line) {
                TransferLine::query()->create(['transfer_id' => $transfer->id, 'line_no' => $index + 1,
                    'lot_id' => $line['lot_id'], 'product_id' => $lots->get($line['lot_id'])->product_id,
                    'planned_qty' => $line['qty'], 'dispatched_qty' => null]);
            }
            $result = $this->result($transfer);
            $this->audit->record($context, $context->operation, $before, $result, $transfer->id);

            return $result;
        }, fn (array $result) => $this->reads->view($actor, Transfer::query()->whereKey($result['document_id'])->firstOrFail()));
    }

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function cancel(User $actor, string $id, string $key, array $input): array
    {
        Validator::make(['transfer_id' => $id], ['transfer_id' => ['required', 'uuid']])->validate();
        $data = TransferData::command($input, 'CANCEL');
        $scope = Transfer::query()->whereKey($id)->firstOrFail();
        $context = new CommandContext($actor->id, 'transfers.cancel', $key, $scope->source_site_id);

        return $this->commands->run($context, ['transfer_id' => $id, 'data' => $data], function () use ($actor, $id, $data, $scope, $context): array {
            $this->reads->viewSite($actor, $scope->source_site_id);
            $this->access->authorize($actor, 'transfers.create', $scope->source_site_id);
            $this->locks->sites([$scope->source_site_id, $scope->destination_site_id], lock: true);
            $this->reads->viewSite($actor, $scope->source_site_id);
            $this->access->authorize($actor, 'transfers.create', $scope->source_site_id);
            $transfer = Transfer::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            if ($transfer->source_site_id !== $scope->source_site_id || $transfer->destination_site_id !== $scope->destination_site_id) {
                throw new DomainError('TRANSFER_CHANGED', 'Phiếu đã đổi hai đầu. Hãy đọc lại trước khi hủy.');
            }
            $this->draftVersion($transfer, $data['version']);
            $transfer->fill(['status' => 'CANCELLED', 'version' => $transfer->version + 1, 'cancelled_by' => $actor->id,
                'cancelled_at' => $this->clock->now(), 'cancellation_reason' => $data['reason']])->save();
            $result = $this->result($transfer);
            $this->audit->record($context, 'transfers.cancelled', after: $result, documentId: $transfer->id);

            return $result;
        }, fn (array $result) => $this->reads->view($actor, Transfer::query()->whereKey($result['document_id'])->firstOrFail()));
    }

    private function draftVersion(Transfer $transfer, int $version): void
    {
        if ($transfer->version !== $version) {
            throw new DomainError('TRANSFER_VERSION_CONFLICT', 'Phiếu đã có thay đổi. Hãy đọc lại trước khi thao tác.');
        }
        if ($transfer->status !== 'DRAFT') {
            throw new DomainError('TRANSFER_STATE_INVALID', 'Chỉ sửa hoặc hủy phiếu nháp chưa xuất.');
        }
        if ($version >= 4294967295) {
            throw new DomainError('TRANSFER_VERSION_LIMIT', 'Phiên bản phiếu đã vượt giới hạn tiếp tục.', 422);
        }
    }

    /** @return array<string, mixed> */
    private function result(Transfer $transfer): array
    {
        return ['document_id' => $transfer->id, 'transfer_id' => $transfer->id, 'type' => 'TRANSFER',
            'site_id' => $transfer->source_site_id, 'source_site_id' => $transfer->source_site_id,
            'destination_site_id' => $transfer->destination_site_id, 'status' => $transfer->status, 'version' => $transfer->version];
    }

    private function code(): string
    {
        return 'DC-'.$this->clock->now()->setTimezone(new \DateTimeZone('Asia/Ho_Chi_Minh'))->format('Ymd').'-'.strtoupper(substr((string) Str::uuid(), -12));
    }
}
