<?php

declare(strict_types=1);

namespace App\Modules\Transfers\Queries;

use App\Models\Shift;
use App\Models\Site;
use App\Models\StockEvent;
use App\Models\Transfer;
use App\Models\TransferResolution;
use App\Models\TransferReturnClosure;
use App\Models\TransferReturnConfirmation;
use App\Models\TransferReturnReceipt;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Transfers\Resources\TransferResource;
use App\Modules\Transfers\TransfersAccess;

final class TransferReturnQuery
{
    public function __construct(private ReadSnapshot $snapshot, private TransferResource $resource,
        private TransfersAccess $reads, private Access $access) {}

    /** @return array<string, mixed> */
    public function show(User $actor, string $transferId, ?string $resolutionId = null): array
    {
        return $this->snapshot->run(function () use ($actor, $transferId, $resolutionId): array {
            $transfer = Transfer::on('mysql_report')->findOrFail($transferId);
            $this->reads->view($actor, $transfer);
            $entry = $this->resource->make($actor, $transfer);
            $resolution = $resolutionId === null ? null : TransferResolution::on('mysql_report')
                ->where('transfer_id', $transferId)->whereKey($resolutionId)->firstOrFail();
            $result = $resolution === null ? null : $this->detail($actor, $transfer, $resolution, $entry);

            return ['transfer' => $entry, 'resolution' => $result];
        });
    }

    /** @param array<string, mixed> $entry
     * @return array<string, mixed>
     */
    private function detail(User $actor, Transfer $transfer, TransferResolution $resolution, array $entry): array
    {
        $result = $resolution->only(['id', 'type', 'code', 'transfer_id', 'transfer_line_id', 'discrepancy_id', 'lot_id', 'product_id',
            'source_site_id', 'destination_site_id', 'qty', 'received_qty', 'reserved_qty', 'released_qty', 'status', 'version',
            'handed_over_by', 'reason', 'created_by', 'site_id', 'shift_id', 'business_period_id']);
        $result['created_at'] = $resolution->created_at?->utc()->format('Y-m-d\TH:i:s.u\Z');
        $result['receipts'] = TransferReturnReceipt::on('mysql_report')->where('resolution_id', $resolution->id)->where('status', 'POSTED')
            ->orderBy('posted_at')->orderBy('id')->get()->map(function (TransferReturnReceipt $receipt): array {
                return [...$receipt->only(['id', 'code', 'receipt_ref', 'qty', 'condition', 'status', 'site_id', 'shift_id', 'business_period_id', 'posted_by', 'notes']),
                    'posted_at' => $receipt->posted_at->utc()->format('Y-m-d\TH:i:s.u\Z'),
                    'stock_event_id' => StockEvent::on('mysql_report')->where('source_document_type', 'TRANSFER_RETURN_RECEIPT')
                        ->where('source_document_id', $receipt->id)->value('id')];
            })->all();
        $result['confirmations'] = TransferReturnConfirmation::on('mysql_report')->where('resolution_id', $resolution->id)
            ->orderBy('confirmed_at')->orderBy('id')->get()->map(fn (TransferReturnConfirmation $confirmation): array => [
                ...$confirmation->only(['id', 'resolution_version', 'shift_version', 'source_fingerprint', 'received_qty', 'reserved_qty', 'confirmed_by', 'site_id', 'shift_id', 'business_period_id', 'proof_note']),
                'confirmed_at' => $confirmation->confirmed_at->utc()->format('Y-m-d\TH:i:s.u\Z'),
                'current' => $this->currentConfirmation($confirmation, $resolution, $entry),
            ])->all();
        $closure = TransferReturnClosure::on('mysql_report')->where('resolution_id', $resolution->id)->first();
        $result['closure'] = $closure === null ? null : [...$closure->only(['id', 'confirmation_id', 'qty', 'reason', 'closed_by', 'site_id', 'shift_id', 'business_period_id']),
            'closed_at' => $closure->closed_at->utc()->format('Y-m-d\TH:i:s.u\Z')];
        $pending = in_array($resolution->status, ['PENDING_RECEIPT', 'PARTIALLY_RECEIVED'], true);
        $sourceOpen = ($entry['source_context']['shift']['status'] ?? null) === 'OPEN'
            && in_array($entry['source_context']['shift']['operating_mode'] ?? null, ['STOCK_ONLY', 'STOCK_AND_CASH'], true) && ($entry['source_context']['ready'] ?? false);
        $destinationOpen = ($entry['destination_context']['shift']['status'] ?? null) === 'OPEN'
            && in_array($entry['destination_context']['shift']['operating_mode'] ?? null, ['STOCK_ONLY', 'STOCK_AND_CASH'], true) && ($entry['destination_context']['ready'] ?? false);
        $result['permissions'] = [
            'receive' => $pending && $sourceOpen && $this->reads->allowsAt($actor, $transfer, 'transfers.receive', $transfer->source_site_id),
            'confirm' => $pending && $sourceOpen && $this->reads->allowsAt($actor, $transfer, 'transfers.reconcile', $transfer->source_site_id),
            'close' => $pending && $destinationOpen && $this->reads->allowsAt($actor, $transfer, 'transfers.reconcile', $transfer->destination_site_id),
        ];

        return $result;
    }

    /** @param array<string, mixed> $entry */
    private function currentConfirmation(TransferReturnConfirmation $confirmation, TransferResolution $resolution, array $entry): bool
    {
        $confirmer = User::on('mysql_report')->whereKey($confirmation->confirmed_by)->first();

        return $confirmation->resolution_version === $resolution->version
            && hash_equals($entry['source_fingerprint'], $confirmation->source_fingerprint)
            && Shift::on('mysql_report')->whereKey($confirmation->shift_id)->where('version', $confirmation->shift_version)
                ->where('status', 'OPEN')->whereIn('operating_mode', ['STOCK_ONLY', 'STOCK_AND_CASH'])->exists()
            && Site::on('mysql_report')->whereKey($resolution->source_site_id)->where('is_active', true)->where('opening_status', 'READY_TO_OPERATE')->exists()
            && $confirmer !== null && $this->access->allows($confirmer, 'transfers.view', $resolution->source_site_id)
            && $this->access->allows($confirmer, 'transfers.reconcile', $resolution->source_site_id);
    }
}
