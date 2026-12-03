<?php

declare(strict_types=1);

namespace App\Modules\Transfers\Services;

use App\Models\Shift;
use App\Models\StockBalance;
use App\Models\StockLocation;
use App\Models\Transfer;
use App\Models\TransferCompensation;
use App\Models\TransferCompensationConfirmation;
use App\Models\TransferDiscrepancy;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Support\Commands\CanonicalPayload;
use App\Support\Decimal\Quantity;
use OverflowException;

final class TransferCompensationFacts
{
    public function __construct(private CanonicalPayload $payloads, private Access $access, private TransferCompensationLedger $ledger,
        private TransferCompensationOrigin $origin, private TransferCompensationHistory $history) {}

    public function canConfirm(User $actor, TransferCompensation $case, string $endpoint): bool
    {
        $site = $endpoint === 'SOURCE' ? $case->source_site_id : $case->destination_site_id;
        $permissions = $endpoint === 'SOURCE' ? ['transfers.view', 'transfers.reconcile', 'transfers.create', 'stock.view'] : ['transfers.view', 'transfers.reconcile', 'transfers.receive'];
        if ($endpoint === 'SOURCE' && $case->mode === 'COUNT_CORRECTION') {
            $permissions[] = 'inventory.adjust';
        }
        foreach ($permissions as $permission) {
            if (! $this->access->allows($actor, $permission, $site)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Caller owns a report snapshot or both Site locks.
     *
     * @return array<string, mixed>
     */
    public function read(Transfer $transfer, TransferCompensation $case, bool $lock = false, string $connection = 'mysql'): array
    {
        $source = $transfer->sourceSite()->getRelated()->setConnection($connection)->findOrFail($case->source_site_id);
        $destination = $transfer->destinationSite()->getRelated()->setConnection($connection)->findOrFail($case->destination_site_id);
        $line = $transfer->lines()->whereKey($case->transfer_line_id)->firstOrFail();
        $excess = TransferDiscrepancy::on($connection)->whereKey($case->discrepancy_id)->when($lock, fn ($query) => $query->lockForUpdate())->firstOrFail();
        $receiptLine = $excess->receiptLine;
        $sourceBucket = $this->bucket($case->source_site_id, $case->lot_id, 'SELLABLE', null, $connection);
        $destinationBucket = $this->bucket($case->destination_site_id, $case->lot_id, $case->receipt_condition, null, $connection);
        $transitBucket = $this->bucket(null, $case->lot_id, 'SELLABLE', $transfer->id, $connection);
        $originFacts = $this->origin->read($transfer, $case, $lock, $connection);
        $dispatchFacts = $this->history->dispatch($transfer, $case, $connection);
        $receiptFacts = $this->history->receipt($case);
        $originValid = $case->mode === 'AVAILABLE_STOCK' || ($originFacts['valid'] ?? false);
        $remainingCorrection = $originFacts['remaining_qty'] ?? '0.000';
        $intent = ['id' => $case->id, 'plan_version' => $case->plan_version, 'mode' => $case->mode, 'qty' => $case->qty,
            'correction_of_line_id' => $case->correction_of_line_id, 'receipt_condition' => $case->receipt_condition,
            'transfer_id' => $case->transfer_id, 'transfer_line_id' => $case->transfer_line_id, 'discrepancy_id' => $case->discrepancy_id,
            'lot_id' => $case->lot_id, 'product_id' => $case->product_id, 'source_site_id' => $case->source_site_id, 'destination_site_id' => $case->destination_site_id];
        $sourceFacts = ['intent' => $intent, 'original_line' => $line->getAttributes(), 'original_dispatch' => $dispatchFacts, 'bucket' => $sourceBucket, 'origin' => $originFacts];
        $destinationFacts = ['intent' => $intent, 'excess' => $excess->getAttributes(), 'receipt_line' => $receiptLine?->getAttributes(),
            'original_receipt' => $receiptFacts, 'bucket' => $destinationBucket];
        $fingerprints = ['SOURCE' => $this->payloads->hash($sourceFacts), 'DESTINATION' => $this->payloads->hash($destinationFacts)];
        $confirmations = ['SOURCE' => null, 'DESTINATION' => null];
        $valid = ['SOURCE' => false, 'DESTINATION' => false];
        $shifts = [];
        $wait = [];
        foreach (['SOURCE' => $source, 'DESTINATION' => $destination] as $endpoint => $site) {
            $confirmation = TransferCompensationConfirmation::on($connection)->where('compensation_id', $case->id)->where('endpoint', $endpoint)
                ->orderByDesc('sequence')->when($lock, fn ($query) => $query->lockForUpdate())->first();
            $confirmer = $confirmation === null ? null : User::on($connection)->find($confirmation->confirmed_by);
            $confirmations[$endpoint] = $confirmation;
            $valid[$endpoint] = $confirmation !== null && $confirmer !== null && $confirmation->plan_version === $case->plan_version
                && hash_equals($confirmation->basis_fingerprint, $fingerprints[$endpoint]) && $this->canConfirm($confirmer, $case, $endpoint);
            if (! $valid[$endpoint]) {
                $wait[] = $this->reason($endpoint.'_CONFIRMATION_REQUIRED', $endpoint, $site->id, 'Cần điểm này xác nhận lại căn cứ hiện hành.');
            }
            $shift = Shift::on($connection)->where('site_id', $site->id)->whereIn('status', ['OPEN', 'COUNTING'])
                ->when($lock, fn ($query) => $query->lockForUpdate())->first();
            $shifts[$endpoint] = $shift;
            if (! $site->is_active || $site->opening_status !== 'READY_TO_OPERATE') {
                $wait[] = $this->reason($endpoint.'_SITE_NOT_READY', $endpoint, $site->id, 'Điểm chưa sẵn sàng vận hành.');
            } elseif ($shift === null || $shift->status !== 'OPEN') {
                $wait[] = $this->reason($endpoint.($shift?->status === 'COUNTING' ? '_SHIFT_COUNTING' : '_SHIFT_NOT_OPEN'), $endpoint, $site->id, 'Chờ điểm này có ca đang mở.');
            } elseif (! in_array($shift->operating_mode, ['STOCK_ONLY', 'STOCK_AND_CASH'], true)) {
                $wait[] = $this->reason($endpoint.'_MODE_UNSUPPORTED', $endpoint, $site->id, 'Ca chưa hỗ trợ nghiệp vụ bù sai số kho.');
            }
        }
        if ($excess->type !== 'EXCESS' || $excess->transfer_id !== $transfer->id || $excess->transfer_line_id !== $case->transfer_line_id
            || $excess->status !== 'OPEN' || Quantity::of($excess->unresolved_qty)->compareTo(Quantity::of($case->qty)) < 0) {
            $wait[] = $this->reason('EXCESS_QTY_EXCEEDED', 'DESTINATION', $case->destination_site_id, 'Lượng quan sát chưa xử lý không còn đủ.');
        }
        if (! $dispatchFacts['valid']) {
            $wait[] = $this->reason('ORIGINAL_DISPATCH_INVALID', 'SOURCE', $case->source_site_id, 'Chứng từ xuất gốc không khớp bút ghi đã lưu.');
        }
        if (! $receiptFacts['valid']) {
            $wait[] = $this->reason('ORIGINAL_RECEIPT_INVALID', 'DESTINATION', $case->destination_site_id, 'Chứng từ nhận gốc không còn hợp lệ.');
        }
        if (! $originValid || ($case->mode === 'COUNT_CORRECTION' && Quantity::of($remainingCorrection)->compareTo(Quantity::of($case->qty)) < 0)) {
            $wait[] = $this->reason('ORIGIN_QTY_EXCEEDED', 'SOURCE', $case->source_site_id, 'Dòng điều chỉnh gốc không hợp lệ hoặc không còn đủ lượng được bù.');
        }
        try {
            $available = Quantity::of($sourceBucket['qty']);
            if ($case->mode === 'COUNT_CORRECTION') {
                $available = $available->plus(Quantity::of($case->qty));
            }
            if ($available->compareTo(Quantity::of($case->qty)) < 0) {
                $wait[] = $this->reason('SOURCE_STOCK_INSUFFICIENT', 'SOURCE', $case->source_site_id, 'Nguồn không đủ lượng để xuất bổ sung.');
            }
        } catch (OverflowException) {
            $wait[] = $this->reason('SOURCE_QTY_LIMIT', 'SOURCE', $case->source_site_id, 'Lượng nguồn sau bù vượt giới hạn lưu.');
        }
        $chain = [];
        foreach ($this->ledger->stages($case) as $stage) {
            $endpoint = $stage === 'SUPPLEMENT_RECEIPT' ? 'DESTINATION' : 'SOURCE';
            $chain[] = ['stage' => $stage, 'site_id' => $endpoint === 'SOURCE' ? $case->source_site_id : $case->destination_site_id,
                'qty' => $case->qty, 'condition' => $stage === 'SUPPLEMENT_RECEIPT' ? $case->receipt_condition : 'SELLABLE', 'lot_id' => $case->lot_id];
        }

        return ['source_facts' => $sourceFacts, 'destination_facts' => $destinationFacts,
            'source_fingerprint' => $fingerprints['SOURCE'], 'destination_fingerprint' => $fingerprints['DESTINATION'],
            'confirmations' => $confirmations, 'confirmation_valid' => $valid, 'shifts' => $shifts,
            'wait_reasons' => in_array($case->status, ['POSTED', 'CANCELLED'], true) ? [] : $wait, 'chain' => $chain,
            'buckets' => ['SOURCE' => $sourceBucket, 'TRANSIT' => $transitBucket, 'DESTINATION' => $destinationBucket]];
    }

    /** @return array<string, mixed> */
    private function bucket(?string $siteId, string $lotId, string $condition, ?string $transferId, string $connection): array
    {
        $location = StockLocation::on($connection)->where('type', $transferId === null ? 'SITE' : 'TRANSIT')
            ->when($transferId === null, fn ($query) => $query->where('site_id', $siteId), fn ($query) => $query->where('transfer_id', $transferId))->firstOrFail();
        $balance = StockBalance::on($connection)->where('location_id', $location->id)->where('lot_id', $lotId)->where('condition', $condition)->first();

        return ['location_id' => $location->id, 'location_type' => $location->type, 'site_id' => $location->site_id,
            'lot_id' => $lotId, 'condition' => $condition, 'balance_id' => $balance->id ?? null, 'version' => $balance->version ?? 0, 'qty' => $balance->qty ?? '0.000'];
    }

    /** @return array<string, string> */
    private function reason(string $code, string $endpoint, string $site, string $message): array
    {
        return ['code' => $code, 'endpoint' => $endpoint, 'site_id' => $site, 'message' => $message];
    }
}
