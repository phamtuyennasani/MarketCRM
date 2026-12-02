<?php

declare(strict_types=1);

namespace App\Modules\Transfers;

use App\Models\Shift;
use App\Models\StockLocation;
use App\Models\Transfer;
use App\Models\TransferDiscrepancy;
use App\Models\TransferLine;
use App\Models\TransferReceipt;
use App\Models\TransferReceiptAllocation;
use App\Models\TransferReceiptLine;
use App\Models\TransferTransitWaste;
use App\Models\User;
use App\Modules\Audit\AuditWriter;
use App\Modules\Inventory\Actions\PostStockEvent;
use App\Modules\Transfers\Data\TransferData;
use App\Modules\Transfers\Notifications\TransferNotifications;
use App\Modules\Transfers\Services\TransferInspectionWriter;
use App\Modules\Transfers\Services\TransferLedger;
use App\Modules\Transfers\Services\TransferLineState;
use App\Modules\Transfers\Services\TransferPreparation;
use App\Modules\Transfers\Services\TransferToken;
use App\Support\Clock\Clock;
use App\Support\Commands\CommandContext;
use App\Support\Commands\CommandRunner;
use App\Support\Errors\DomainError;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use OverflowException;

final class TransferPostingCommands
{
    public function __construct(private CommandRunner $commands, private TransferPreparation $preparation,
        private TransferToken $tokens, private TransferLineState $state, private TransferLedger $ledger,
        private TransferInspectionWriter $inspections, private PostStockEvent $stock, private TransfersAccess $reads,
        private TransferNotifications $notifications, private AuditWriter $audit, private Clock $clock) {}

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function handle(User $actor, string $id, string $key, array $input, string $kind): array
    {
        Validator::make(['transfer_id' => $id], ['transfer_id' => ['required', 'uuid']])->validate();
        $data = TransferData::command($input, $kind, posting: true);
        $scope = Transfer::query()->whereKey($id)->firstOrFail();
        $siteId = match ($kind) {
            'DISPATCH' => $scope->source_site_id, 'RECEIPT', 'INSPECTION' => $scope->destination_site_id,
            'WASTE' => $data['responsibility_site_id'], default => throw new \InvalidArgumentException('Unsupported transfer post.'),
        };
        if (! in_array($siteId, [$scope->source_site_id, $scope->destination_site_id], true)) {
            $this->reads->view($actor, $scope);
            throw ValidationException::withMessages(['responsibility_site_id' => 'Điểm chịu trách nhiệm phải là một trong hai đầu của phiếu.']);
        }
        $operation = match ($kind) {
            'DISPATCH' => 'transfers.dispatch', 'RECEIPT' => 'transfers.receipt.post',
            'INSPECTION' => 'transfers.inspection.complete', 'WASTE' => 'transfers.transit-waste.post',
        };
        $context = new CommandContext($actor->id, $operation, $key, $siteId);

        return $this->commands->run($context, ['transfer_id' => $id, 'data' => $data], function () use ($actor, $id, $kind, $data, $context): array {
            $prepared = $this->preparation->prepare($actor, $id, $kind, $data, lock: true);
            if ($prepared['transfer']->version >= 4294967295) {
                throw new DomainError('TRANSFER_VERSION_LIMIT', 'Phiên bản phiếu đã vượt giới hạn tiếp tục.', 422);
            }
            if ($kind !== 'INSPECTION') {
                $this->tokens->confirm($actor, $id, $kind, $data, $prepared['snapshot']);
            }
            try {
                $result = match ($kind) {
                    'DISPATCH' => $this->dispatch($actor, $prepared, $context),
                    'RECEIPT' => $this->receive($actor, $prepared, $data, $context),
                    'INSPECTION' => $this->inspect($actor, $prepared, $data['reason']),
                    'WASTE' => $this->waste($actor, $prepared, $data, $context),
                };
            } catch (OverflowException) {
                throw ValidationException::withMessages(['lines' => 'Tổng lượng vượt giới hạn lưu. Không có chứng từ hoặc phát sinh nào được ghi.']);
            }
            $this->audit->record($context, $context->operation, after: $result, documentId: $result['document_id']);

            return $result;
        }, fn (array $result) => $this->reads->view($actor, Transfer::query()->whereKey($result['transfer_id'])->firstOrFail()));
    }

    /** @param array<string, mixed> $prepared
     * @return array<string, mixed>
     */
    private function dispatch(User $actor, array $prepared, CommandContext $context): array
    {
        $transfer = $prepared['transfer'];
        $shift = $prepared['shift'];
        $transfer->fill(['status' => 'POSTING', 'version' => $transfer->version + 1, 'dispatched_version' => $transfer->version + 1,
            'dispatch_shift_id' => $shift->id, 'dispatch_business_period_id' => $shift->business_period_id,
            'dispatched_by' => $actor->id, 'dispatched_at' => $this->clock->now()])->save();
        foreach ($prepared['allocation']['lines'] as $line) {
            TransferLine::query()->whereKey($line['transfer_line_id'])->update(['dispatched_qty' => $line['qty']]);
        }
        $source = StockLocation::query()->where('type', 'SITE')->where('site_id', $transfer->source_site_id)->firstOrFail();
        $transit = StockLocation::query()->create(['type' => 'TRANSIT', 'site_id' => null, 'transfer_id' => $transfer->id]);
        $event = $this->stock->post($actor, 'TRANSFER_DISPATCH', 'TRANSFER', $transfer->id, $this->stockKey($context, $transfer->id),
            $this->ledger->dispatch($shift, $source->id, $transit->id, $prepared['allocation']['lines']));
        $this->cacheStatus($transfer, increment: false);
        $this->notifications->dispatched($transfer);

        return ['document_id' => $transfer->id, 'transfer_id' => $transfer->id, 'type' => 'TRANSFER', 'site_id' => $shift->site_id,
            'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id, 'status' => $transfer->status,
            'version' => $transfer->version, 'dispatched_version' => $transfer->dispatched_version,
            'posted_at' => $transfer->dispatched_at->format('Y-m-d\TH:i:s.u\Z'), 'stock_event_id' => $event->id,
            'total_qty' => $prepared['allocation']['totals']['total_qty'], 'transit_location_id' => $transit->id];
    }

    /** @param array<string, mixed> $prepared
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function receive(User $actor, array $prepared, array $data, CommandContext $context): array
    {
        $transfer = $prepared['transfer'];
        $shift = $prepared['shift'];
        if ($previous = TransferReceipt::query()->where('transfer_id', $transfer->id)->where('receipt_ref', $data['receipt_ref'])->first()) {
            throw new DomainError('TRANSFER_RECEIPT_REF_CONFLICT', 'Lần cân này đã có phiếu nhận. Hãy mở phiếu cũ, không ghi lại bằng mã yêu cầu khác.', 409,
                ['document_id' => $previous->id]);
        }
        $receipt = TransferReceipt::query()->create(['code' => $this->code('NC'), 'transfer_id' => $transfer->id,
            ...$this->postedFields($actor, $shift, $prepared['state']['source_fingerprint']), 'status' => 'POSTING',
            'receipt_ref' => $data['receipt_ref'], 'inspection_completed' => $data['inspection_completed'], 'notes' => $data['notes'],
            ...$prepared['allocation']['totals']]);
        $sources = [];
        foreach ($prepared['allocation']['lines'] as $index => $line) {
            $source = TransferReceiptLine::query()->create(['transfer_receipt_id' => $receipt->id, 'transfer_id' => $transfer->id,
                'transfer_line_id' => $line['transfer_line_id'], 'lot_id' => $line['lot_id'], 'product_id' => $line['product_id'],
                'line_no' => $index + 1, 'declared_qty' => $line['declared_qty'], 'accepted_qty' => $line['accepted_qty'], 'excess_qty' => $line['excess_qty'],
                'observed_location' => $line['observed_location'], 'reason' => $line['reason']]);
            foreach ($line['allocations'] as $allocationIndex => $allocation) {
                TransferReceiptAllocation::query()->create(['transfer_receipt_line_id' => $source->id,
                    'line_no' => $allocationIndex + 1, 'condition' => $allocation['condition'], 'qty' => $allocation['qty']]);
            }
            $sources[] = $source;
        }
        $destination = StockLocation::query()->firstOrCreate(['type' => 'SITE', 'site_id' => $shift->site_id], ['transfer_id' => null]);
        $transit = StockLocation::query()->where('type', 'TRANSIT')->where('transfer_id', $transfer->id)->firstOrFail();
        $movements = $this->ledger->receipt($shift, $destination->id, $transit->id, $prepared['allocation']['lines']);
        $eventId = $movements === [] ? null : $this->stock->post($actor, 'TRANSFER_RECEIPT', 'TRANSFER_RECEIPT', $receipt->id,
            $this->stockKey($context, $receipt->id), $movements)->id;
        $receipt->fill(['status' => 'POSTED'])->save();
        $newDiscrepancies = [];
        foreach ($sources as $source) {
            $this->inspections->receivedAdditional($source);
            if ($source->excess_qty !== '0.000') {
                $newDiscrepancies[] = TransferDiscrepancy::query()->create(['transfer_id' => $transfer->id, 'transfer_line_id' => $source->transfer_line_id,
                    'lot_id' => $source->lot_id, 'product_id' => $source->product_id, 'line_no' => $source->line_no,
                    'destination_site_id' => $shift->site_id, 'type' => 'EXCESS', 'transfer_receipt_line_id' => $source->id,
                    'transfer_inspection_line_id' => null, 'declared_qty' => $source->excess_qty, 'unresolved_qty' => $source->excess_qty,
                    'status' => 'OPEN', 'observed_location' => $source->observed_location, 'reason' => $source->reason,
                    'created_by' => $actor->id, 'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id, 'version' => 1]);
            }
        }
        $inspection = null;
        if ($data['inspection_completed']) {
            $recorded = $this->inspections->record($actor, $transfer, $shift, $data['notes'] ?? 'Đã kiểm xong theo phiếu nhận '.$receipt->code);
            $inspection = $recorded['inspection'];
            $newDiscrepancies = [...$newDiscrepancies, ...$recorded['discrepancies']];
        }
        $this->cacheStatus($transfer);
        $this->notifications->received($receipt);
        foreach ($newDiscrepancies as $discrepancy) {
            $this->notifications->discrepancy($discrepancy);
        }

        return ['document_id' => $receipt->id, 'transfer_id' => $transfer->id, 'type' => 'TRANSFER_RECEIPT', 'site_id' => $shift->site_id,
            'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id, 'status' => 'POSTED', 'version' => 1,
            'transfer_version' => $transfer->version, 'transfer_status' => $transfer->status, 'receipt_ref' => $receipt->receipt_ref,
            'posted_at' => $receipt->posted_at->format('Y-m-d\TH:i:s.u\Z'), 'stock_event_id' => $eventId,
            'inspection_id' => $inspection?->id, 'discrepancy_ids' => array_map(fn (TransferDiscrepancy $source): string => $source->id, $newDiscrepancies),
            ...$prepared['allocation']['totals']];
    }

    /** @param array<string, mixed> $prepared
     * @return array<string, mixed>
     */
    private function inspect(User $actor, array $prepared, string $reason): array
    {
        $transfer = $prepared['transfer'];
        $recorded = $this->inspections->record($actor, $transfer, $prepared['shift'], $reason);
        $this->cacheStatus($transfer);
        foreach ($recorded['discrepancies'] as $discrepancy) {
            $this->notifications->discrepancy($discrepancy);
        }
        $inspection = $recorded['inspection'];

        return ['document_id' => $inspection->id, 'transfer_id' => $transfer->id, 'type' => 'TRANSFER_INSPECTION',
            'site_id' => $inspection->site_id, 'shift_id' => $inspection->shift_id, 'business_period_id' => $inspection->business_period_id,
            'status' => 'POSTED', 'version' => 1, 'transfer_version' => $transfer->version, 'transfer_status' => $transfer->status,
            'posted_at' => $inspection->posted_at->format('Y-m-d\TH:i:s.u\Z'), 'stock_event_id' => null,
            'discrepancy_ids' => array_map(fn (TransferDiscrepancy $source): string => $source->id, $recorded['discrepancies'])];
    }

    /** @param array<string, mixed> $prepared
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function waste(User $actor, array $prepared, array $data, CommandContext $context): array
    {
        $transfer = $prepared['transfer'];
        $shift = $prepared['shift'];
        $line = $prepared['allocation']['lines'][0];
        $waste = TransferTransitWaste::query()->create(['code' => $this->code('HVC'), 'transfer_id' => $transfer->id,
            'transfer_line_id' => $line['transfer_line_id'], 'lot_id' => $line['lot_id'], 'product_id' => $line['product_id'],
            'discrepancy_id' => $line['discrepancy_id'], 'responsibility_site_id' => $shift->site_id,
            'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id, 'qty' => $line['qty'], 'reason_id' => $data['reason_id'],
            'source_fingerprint' => $prepared['state']['source_fingerprint'], 'status' => 'POSTING', 'version' => 1,
            'created_by' => $actor->id, 'posted_by' => $actor->id, 'posted_at' => $this->clock->now(), 'notes' => $data['notes']]);
        $transit = StockLocation::query()->where('type', 'TRANSIT')->where('transfer_id', $transfer->id)->firstOrFail();
        $event = $this->stock->post($actor, 'TRANSIT_WASTE', 'TRANSFER_TRANSIT_WASTE', $waste->id, $this->stockKey($context, $waste->id),
            $this->ledger->waste($shift, $transit->id, $line['lot_id'], $line['qty']));
        $waste->fill(['status' => 'POSTED'])->save();
        $this->inspections->wasted($waste);
        $this->cacheStatus($transfer);

        return ['document_id' => $waste->id, 'transfer_id' => $transfer->id, 'type' => 'TRANSFER_TRANSIT_WASTE', 'site_id' => $shift->site_id,
            'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id, 'status' => 'POSTED', 'version' => 1,
            'transfer_version' => $transfer->version, 'transfer_status' => $transfer->status, 'qty' => $waste->qty,
            'posted_at' => $waste->posted_at->format('Y-m-d\TH:i:s.u\Z'), 'stock_event_id' => $event->id, 'discrepancy_id' => $waste->discrepancy_id];
    }

    private function cacheStatus(Transfer $transfer, bool $increment = true): void
    {
        $state = $this->state->read($transfer, lock: true);
        $transfer->fill(['status' => $state['derived_status'], 'version' => $transfer->version + ($increment ? 1 : 0)])->save();
    }

    /** @return array<string, mixed> */
    private function postedFields(User $actor, Shift $shift, string $fingerprint): array
    {
        return ['site_id' => $shift->site_id, 'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id,
            'version' => 1, 'created_by' => $actor->id, 'posted_by' => $actor->id, 'posted_at' => $this->clock->now(), 'source_fingerprint' => $fingerprint];
    }

    private function stockKey(CommandContext $context, string $sourceId): string
    {
        return hash('sha256', $context->operation.'|'.$context->requestKey.'|'.$sourceId);
    }

    private function code(string $prefix): string
    {
        return $prefix.'-'.$this->clock->now()->setTimezone(new \DateTimeZone('Asia/Ho_Chi_Minh'))->format('Ymd').'-'.strtoupper(substr((string) Str::uuid(), -12));
    }
}
