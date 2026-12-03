<?php

declare(strict_types=1);

namespace App\Modules\Transfers;

use App\Models\StockLocation;
use App\Models\Transfer;
use App\Models\TransferResolution;
use App\Models\TransferReturnClosure;
use App\Models\TransferReturnConfirmation;
use App\Models\TransferReturnReceipt;
use App\Models\User;
use App\Modules\Audit\AuditWriter;
use App\Modules\Inventory\Actions\PostStockEvent;
use App\Modules\Transfers\Data\TransferReturnData;
use App\Modules\Transfers\Notifications\TransferReturnNotifications;
use App\Modules\Transfers\Services\TransferInspectionWriter;
use App\Modules\Transfers\Services\TransferLedger;
use App\Modules\Transfers\Services\TransferLineState;
use App\Modules\Transfers\Services\TransferReturnPreparation;
use App\Support\Clock\Clock;
use App\Support\Commands\CommandContext;
use App\Support\Commands\CommandRunner;
use App\Support\Decimal\Quantity;
use App\Support\Errors\DomainError;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use OverflowException;

final class TransferReturnCommands
{
    public function __construct(private CommandRunner $commands, private TransferReturnPreparation $preparation, private TransferLineState $state,
        private TransferLedger $ledger, private PostStockEvent $stock, private TransferInspectionWriter $inspections,
        private TransfersAccess $reads, private TransferReturnNotifications $notifications, private AuditWriter $audit, private Clock $clock) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function handle(User $actor, string $transferId, ?string $resolutionId, string $key, array $input, string $kind): array
    {
        Validator::make(['transfer_id' => $transferId, 'resolution_id' => $resolutionId], ['transfer_id' => ['required', 'uuid'],
            'resolution_id' => $kind === 'CREATE' ? ['nullable', 'prohibited'] : ['required', 'uuid']])->validate();
        $data = TransferReturnData::command($input, $kind);
        $scope = Transfer::query()->findOrFail($transferId);
        $siteId = in_array($kind, ['CREATE', 'CLOSE'], true) ? $scope->destination_site_id : $scope->source_site_id;
        $operation = match ($kind) {
            'CREATE' => 'transfers.return.create', 'RECEIVE' => 'transfers.return.receive',
            'CONFIRM' => 'transfers.return.confirm-remainder', 'CLOSE' => 'transfers.return.close-remainder',
            default => throw new \InvalidArgumentException('Unsupported transfer return operation.'),
        };
        $context = new CommandContext($actor->id, $operation, $key, $siteId);

        return $this->commands->run($context, ['transfer_id' => $transferId, 'resolution_id' => $resolutionId, 'data' => $data],
            function () use ($actor, $transferId, $resolutionId, $kind, $data, $context): array {
                $prepared = $this->preparation->prepare($actor, $transferId, $resolutionId, $kind, $data, lock: true);
                if ($prepared['transfer']->version >= 4294967295 || ($prepared['resolution']->version ?? 1) >= 4294967295) {
                    throw new DomainError('TRANSFER_VERSION_LIMIT', 'Phiên bản nguồn đã vượt giới hạn tiếp tục.', 422);
                }
                try {
                    $result = match ($kind) {
                        'CREATE' => $this->create($actor, $prepared, $data),
                        'RECEIVE' => $this->receive($actor, $prepared, $data, $context),
                        'CONFIRM' => $this->confirm($actor, $prepared, $data),
                        'CLOSE' => $this->close($actor, $prepared, $data),
                    };
                } catch (OverflowException) {
                    throw ValidationException::withMessages(['qty' => 'Lượng trả nguồn vượt giới hạn lưu. Không ghi chứng từ một phần.']);
                }
                $this->audit->record($context, $context->operation, after: $result, documentId: $result['document_id']);

                return $result;
            }, fn (array $result) => $this->reads->view($actor, Transfer::query()->whereKey($result['transfer_id'])->firstOrFail()));
    }

    /**
     * @param  array<string, mixed>  $prepared
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function create(User $actor, array $prepared, array $data): array
    {
        $transfer = $prepared['transfer'];
        $shift = $prepared['shift'];
        $line = $prepared['line'];
        $resolution = TransferResolution::query()->create(['type' => 'RETURN_TO_SOURCE', 'code' => $data['code'], 'transfer_id' => $transfer->id,
            'transfer_line_id' => $line['transfer_line_id'], 'discrepancy_id' => $prepared['short']->id,
            'lot_id' => $line['lot_id'], 'product_id' => $line['product_id'], 'source_site_id' => $transfer->source_site_id,
            'destination_site_id' => $transfer->destination_site_id, 'site_id' => $shift->site_id, 'shift_id' => $shift->id,
            'business_period_id' => $shift->business_period_id, 'qty' => $data['qty'], 'received_qty' => '0.000', 'released_qty' => '0.000',
            'reserved_qty' => $data['qty'], 'status' => 'PENDING_RECEIPT', 'version' => 1, 'created_by' => $actor->id,
            'handed_over_by' => $data['handed_over_by'], 'reason' => $data['reason']]);
        $this->updateTransfer($transfer);
        $this->notifications->requested($resolution);

        return $this->result($prepared, $resolution, $resolution->id, 'TRANSFER_RESOLUTION');
    }

    /**
     * @param  array<string, mixed>  $prepared
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function receive(User $actor, array $prepared, array $data, CommandContext $context): array
    {
        $resolution = $prepared['resolution'];
        $shift = $prepared['shift'];
        $receipt = TransferReturnReceipt::query()->create(['code' => 'NTR-'.$this->clock->now()->format('Ymd').'-'.strtoupper(substr((string) Str::uuid(), -12)),
            'resolution_id' => $resolution->id, 'transfer_id' => $prepared['transfer']->id, 'site_id' => $shift->site_id,
            'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id, 'receipt_ref' => $data['receipt_ref'],
            'qty' => $data['qty'], 'condition' => $data['condition'], 'source_fingerprint' => $prepared['state']['source_fingerprint'],
            'status' => 'POSTING', 'version' => 1, 'created_by' => $actor->id, 'posted_by' => $actor->id, 'posted_at' => $this->clock->now(), 'notes' => $data['notes']]);
        $source = StockLocation::query()->where('type', 'SITE')->where('site_id', $shift->site_id)->firstOrFail();
        $transit = StockLocation::query()->where('type', 'TRANSIT')->where('transfer_id', $prepared['transfer']->id)->firstOrFail();
        $lines = $this->ledger->returnReceipt($shift, $source->id, $transit->id, $resolution->lot_id, $data['qty'], $data['condition']);
        $event = $this->stock->post($actor, 'TRANSFER_RETURN_RECEIPT', 'TRANSFER_RETURN_RECEIPT', $receipt->id,
            hash('sha256', $context->operation.'|'.$context->requestKey.'|'.$receipt->id), $lines);
        $received = Quantity::of($resolution->received_qty)->plus(Quantity::of($data['qty']));
        $reserved = Quantity::of($resolution->reserved_qty)->minus(Quantity::of($data['qty']));
        $resolution->fill(['received_qty' => $received->toString(), 'reserved_qty' => $reserved->toString(),
            'status' => $reserved->isPositive() ? 'PARTIALLY_RECEIVED' : 'RECEIVED', 'version' => $resolution->version + 1])->save();
        $receipt->fill(['status' => 'POSTED'])->save();
        $this->inspections->returned($receipt);
        $this->updateTransfer($prepared['transfer']);
        $this->notifications->received($receipt);

        return [...$this->result($prepared, $resolution, $receipt->id, 'TRANSFER_RETURN_RECEIPT', $event->id),
            'receipt_ref' => $receipt->receipt_ref, 'qty' => $receipt->qty, 'condition' => $receipt->condition, 'code' => $receipt->code];
    }

    /**
     * @param  array<string, mixed>  $prepared
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function confirm(User $actor, array $prepared, array $data): array
    {
        $resolution = $prepared['resolution'];
        $shift = $prepared['shift'];
        $confirmation = TransferReturnConfirmation::query()->create(['resolution_id' => $resolution->id, 'site_id' => $shift->site_id,
            'shift_id' => $shift->id, 'shift_version' => $shift->version, 'business_period_id' => $shift->business_period_id,
            'source_fingerprint' => $prepared['state']['source_fingerprint'], 'resolution_version' => $resolution->version,
            'received_qty' => $resolution->received_qty, 'reserved_qty' => $resolution->reserved_qty, 'confirmed_by' => $actor->id,
            'proof_note' => $data['proof_note'], 'confirmed_at' => $this->clock->now()]);
        $this->notifications->confirmed($confirmation);

        return [...$this->result($prepared, $resolution, $confirmation->id, 'TRANSFER_RETURN_CONFIRMATION'), 'confirmation_id' => $confirmation->id];
    }

    /**
     * @param  array<string, mixed>  $prepared
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function close(User $actor, array $prepared, array $data): array
    {
        $resolution = $prepared['resolution'];
        $shift = $prepared['shift'];
        $closure = TransferReturnClosure::query()->create(['resolution_id' => $resolution->id, 'confirmation_id' => $prepared['confirmation']->id,
            'site_id' => $shift->site_id, 'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id,
            'qty' => $resolution->reserved_qty, 'reason' => $data['reason'], 'closed_by' => $actor->id, 'closed_at' => $this->clock->now()]);
        $resolution->fill(['released_qty' => $resolution->reserved_qty, 'reserved_qty' => '0.000',
            'status' => $resolution->received_qty === '0.000' ? 'CANCELLED' : 'CLOSED_WITH_REMAINDER', 'version' => $resolution->version + 1])->save();
        $this->updateTransfer($prepared['transfer']);
        $this->notifications->closed($closure);

        return $this->result($prepared, $resolution, $closure->id, 'TRANSFER_RETURN_CLOSURE');
    }

    private function updateTransfer(Transfer $transfer): void
    {
        $state = $this->state->read($transfer, lock: true);
        $transfer->fill(['version' => $transfer->version + 1, 'status' => $state['derived_status']])->save();
    }

    /**
     * @param  array<string, mixed>  $prepared
     * @return array<string, mixed>
     */
    private function result(array $prepared, TransferResolution $resolution, string $documentId, string $type, ?string $eventId = null): array
    {
        return ['document_id' => $documentId, 'type' => $type, 'transfer_id' => $prepared['transfer']->id, 'resolution_id' => $resolution->id,
            'site_id' => $prepared['shift']->site_id, 'shift_id' => $prepared['shift']->id, 'business_period_id' => $prepared['shift']->business_period_id,
            'status' => $resolution->status, 'version' => $prepared['transfer']->version, 'resolution_version' => $resolution->version,
            'received_qty' => $resolution->received_qty, 'reserved_qty' => $resolution->reserved_qty, 'released_qty' => $resolution->released_qty,
            'posted_at' => $this->clock->now()->format('Y-m-d\\TH:i:s.u\\Z'), 'stock_event_id' => $eventId];
    }
}
