<?php

declare(strict_types=1);

namespace App\Modules\Transfers\Resources;

use App\Models\Shift;
use App\Models\Site;
use App\Models\Transfer;
use App\Models\TransferCompensation;
use App\Models\TransferCompensationPosting;
use App\Models\TransferDiscrepancy;
use App\Models\TransferDiscrepancyLink;
use App\Models\TransferInspection;
use App\Models\TransferLine;
use App\Models\TransferResolution;
use App\Models\TransferReturnReceipt;
use App\Models\TransferTransitWaste;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Transfers\Services\TransferLineState;
use App\Modules\Transfers\TransfersAccess;

final class TransferResource
{
    public function __construct(private TransfersAccess $reads, private Access $access, private TransferLineState $state) {}

    /** @param array<string, mixed>|null $state
     * @return array<string, mixed>
     */
    public function summary(User $actor, Transfer $transfer, ?array $state = null): array
    {
        $this->reads->view($actor, $transfer);
        $state ??= $this->state->read($transfer);

        return ['id' => $transfer->id, 'code' => $transfer->code, 'status' => $state['derived_status'], 'version' => $transfer->version,
            'source_site_id' => $transfer->source_site_id, 'destination_site_id' => $transfer->destination_site_id,
            'source_site' => $transfer->sourceSite->only(['id', 'code', 'name']), 'destination_site' => $transfer->destinationSite->only(['id', 'code', 'name']),
            'creator' => $transfer->creator->only(['id', 'name']), 'created_at' => $transfer->created_at?->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'dispatched_at' => $transfer->dispatched_at?->utc()->format('Y-m-d\TH:i:s.u\Z'), 'dispatched_version' => $transfer->dispatched_version,
            'dispatcher' => $transfer->dispatcher?->only(['id', 'name']), 'dispatch_shift_id' => $transfer->dispatch_shift_id,
            'dispatch_period' => $transfer->dispatchPeriod?->only(['id', 'code', 'label']), 'inspection_completed' => $state['inspection_completed'],
            'totals' => $state['totals']];
    }

    /** @return array<string, mixed> */
    public function make(User $actor, Transfer $transfer): array
    {
        $this->reads->view($actor, $transfer);
        $state = $this->state->read($transfer);
        $result = $this->summary($actor, $transfer, $state);
        $originals = $transfer->lines()->with(['product', 'lot'])->orderBy('line_no')->get()->keyBy('id');
        $result += ['notes' => $transfer->notes, 'cancelled_at' => $transfer->cancelled_at?->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'cancellation_reason' => $transfer->cancellation_reason, 'source_fingerprint' => $state['source_fingerprint']];
        $result['lines'] = array_map(function (array $row) use ($actor, $transfer, $originals): array {
            $line = $originals->get($row['transfer_line_id']);
            abort_unless($line instanceof TransferLine, 409, 'Dòng điều chuyển không còn khớp nguồn.');

            return [...$row, 'product' => $line->product->only(['id', 'code', 'name']),
                'lot' => ['id' => $line->lot->id, 'lot_code' => $line->lot->lot_code,
                    'fifo_at' => $line->lot->fifo_at->utc()->format('Y-m-d\TH:i:s.u\Z'), 'fifo_date_estimated' => $line->lot->fifo_date_estimated],
                'permissions' => ['source_lot' => $this->access->allows($actor, 'stock.view', $transfer->source_site_id),
                    'destination_lot' => $this->access->allows($actor, 'stock.view', $transfer->destination_site_id)]];
        }, $state['lines']);
        $result['receipts'] = [];
        foreach ($transfer->receipts()->where('status', 'POSTED')->with(['poster', 'period', 'lines.allocations'])->orderBy('posted_at')->orderBy('id')->get() as $receipt) {
            $receiptLines = [];
            foreach ($receipt->lines->sortBy('line_no') as $line) {
                $allocations = [];
                foreach ($line->allocations->sortBy('line_no') as $allocation) {
                    $allocations[] = $allocation->only(['id', 'condition', 'qty']);
                }
                $receiptLines[] = [...$line->only(['id', 'line_no', 'transfer_line_id', 'lot_id', 'product_id', 'declared_qty', 'accepted_qty', 'excess_qty', 'observed_location', 'reason']),
                    'allocations' => $allocations];
            }
            $result['receipts'][] = ['id' => $receipt->id, 'code' => $receipt->code, 'receipt_ref' => $receipt->receipt_ref,
                'status' => $receipt->status, 'version' => $receipt->version, 'site_id' => $receipt->site_id, 'shift_id' => $receipt->shift_id,
                'period' => $receipt->period->only(['id', 'code', 'label']), 'poster' => $receipt->poster->only(['id', 'name']),
                'posted_at' => $receipt->posted_at->utc()->format('Y-m-d\TH:i:s.u\Z'), 'inspection_completed' => $receipt->inspection_completed,
                ...$receipt->only(['notes', 'total_declared_qty', 'total_accepted_qty', 'total_excess_qty']), 'lines' => $receiptLines];
        }
        $result['inspections'] = $transfer->inspections()->where('status', 'POSTED')->with(['poster', 'period', 'lines'])->orderBy('posted_at')->orderBy('id')->get()
            ->map(fn (TransferInspection $inspection): array => ['id' => $inspection->id, 'code' => $inspection->code, 'status' => $inspection->status,
                'version' => $inspection->version, 'site_id' => $inspection->site_id, 'shift_id' => $inspection->shift_id,
                'period' => $inspection->period->only(['id', 'code', 'label']), 'poster' => $inspection->poster->only(['id', 'name']),
                'posted_at' => $inspection->posted_at->utc()->format('Y-m-d\TH:i:s.u\Z'), 'notes' => $inspection->notes,
                'lines' => $inspection->lines->sortBy('line_no')->values()->map(fn ($line): array => $line->only([
                    'id', 'line_no', 'transfer_line_id', 'lot_id', 'product_id', 'transit_qty', 'free_qty', 'accepted_qty', 'represented_short_qty', 'short_qty']))->all(),
            ])->all();
        $result['discrepancies'] = $transfer->discrepancies()->orderBy('created_at')->orderBy('id')->get()->map(fn (TransferDiscrepancy $discrepancy): array => $this->discrepancy($actor, $discrepancy))->all();
        $result['transit_wastes'] = $transfer->transitWastes()->where('status', 'POSTED')->with(['poster', 'period', 'responsibilitySite', 'reason'])->orderBy('posted_at')->orderBy('id')->get()
            ->map(fn (TransferTransitWaste $waste): array => ['id' => $waste->id, 'code' => $waste->code, 'status' => $waste->status, 'version' => $waste->version,
                ...$waste->only(['transfer_line_id', 'discrepancy_id', 'qty', 'shift_id', 'notes']),
                'responsibility_site' => $waste->responsibilitySite->only(['id', 'code', 'name']), 'period' => $waste->period->only(['id', 'code', 'label']),
                'poster' => $waste->poster->only(['id', 'name']), 'posted_at' => $waste->posted_at->utc()->format('Y-m-d\TH:i:s.u\Z'),
                'reason' => $waste->reason->only(['id', 'code', 'name']),
            ])->all();
        $result['source_context'] = $this->context($actor, $transfer->sourceSite, $transfer->getConnectionName());
        $result['destination_context'] = $this->context($actor, $transfer->destinationSite, $transfer->getConnectionName());
        $sourceOpen = ($result['source_context']['shift']['status'] ?? null) === 'OPEN' && in_array($result['source_context']['shift']['operating_mode'] ?? null, ['STOCK_ONLY', 'STOCK_AND_CASH'], true) && ($result['source_context']['ready'] ?? false);
        $destinationOpen = ($result['destination_context']['shift']['status'] ?? null) === 'OPEN' && in_array($result['destination_context']['shift']['operating_mode'] ?? null, ['STOCK_ONLY', 'STOCK_AND_CASH'], true) && ($result['destination_context']['ready'] ?? false);
        $draft = $result['status'] === 'DRAFT';
        $posted = ! in_array($result['status'], ['DRAFT', 'CANCELLED', 'COMPLETED'], true);
        $result['permissions'] = [
            'edit' => $draft && $this->reads->allowsAt($actor, $transfer, 'transfers.create', $transfer->source_site_id)
                && $this->access->allows($actor, 'stock.view', $transfer->source_site_id),
            'dispatch' => $draft && $sourceOpen && $this->reads->allowsAt($actor, $transfer, 'transfers.create', $transfer->source_site_id)
                && $this->access->allows($actor, 'stock.view', $transfer->source_site_id),
            'receive' => $posted && $destinationOpen && $this->reads->allowsAt($actor, $transfer, 'transfers.receive', $transfer->destination_site_id),
            'inspection' => $posted && $destinationOpen && $this->reads->allowsAt($actor, $transfer, 'transfers.receive', $transfer->destination_site_id),
            'waste_sites' => [],
        ];
        $wasteSites = [];
        foreach ([$transfer->source_site_id => $sourceOpen, $transfer->destination_site_id => $destinationOpen] as $site => $open) {
            if ($posted && $open && $this->reads->allowsAt($actor, $transfer, 'transfers.reconcile', $site) && $this->access->allows($actor, 'wastage.create', $site)) {
                $wasteSites[] = $site;
            }
        }
        $result['permissions']['waste_sites'] = $wasteSites;
        $result['permissions']['return'] = $posted && $destinationOpen
            && $this->reads->allowsAt($actor, $transfer, 'transfers.reconcile', $transfer->destination_site_id)
            && $state['totals']['free_qty'] !== '0.000' && $state['totals']['short_qty'] !== '0.000';
        $result['returns'] = TransferResolution::on($transfer->getConnectionName())->where('transfer_id', $transfer->id)
            ->orderBy('created_at')->orderBy('id')->get()->map(fn (TransferResolution $resolution): array => $resolution->only([
                'id', 'code', 'type', 'transfer_line_id', 'discrepancy_id', 'qty', 'received_qty', 'reserved_qty', 'released_qty', 'status', 'version',
            ]))->all();
        $result['permissions']['compensation_sites'] = [];
        if ($state['totals']['excess_qty'] !== '0.000') {
            foreach ([$transfer->source_site_id, $transfer->destination_site_id] as $site) {
                if ($this->reads->allowsAt($actor, $transfer, 'transfers.reconcile', $site)) {
                    $result['permissions']['compensation_sites'][] = $site;
                }
            }
        }
        $result['compensations'] = TransferCompensation::on($transfer->getConnectionName())->where('transfer_id', $transfer->id)
            ->orderBy('created_at')->orderBy('id')->get()->map(fn (TransferCompensation $case): array => $case->only([
                'id', 'code', 'mode', 'transfer_line_id', 'discrepancy_id', 'qty', 'receipt_condition', 'status', 'version',
            ]))->all();

        return $result;
    }

    /** @return array<string, mixed> */
    public function discrepancy(User $actor, TransferDiscrepancy $discrepancy): array
    {
        $transfer = $discrepancy->transfer;
        $this->reads->view($actor, $transfer);

        return [...$discrepancy->only(['id', 'type', 'status', 'version', 'transfer_id', 'transfer_line_id', 'lot_id', 'product_id',
            'destination_site_id', 'declared_qty', 'unresolved_qty', 'observed_location', 'reason', 'created_by', 'shift_id', 'business_period_id']),
            'transfer' => ['id' => $transfer->id, 'code' => $transfer->code,
                'source_site' => $transfer->sourceSite->only(['id', 'code', 'name']), 'destination_site' => $transfer->destinationSite->only(['id', 'code', 'name'])],
            'created_at' => $discrepancy->created_at?->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'links' => $discrepancy->links()->orderBy('id')->get()->map(fn (TransferDiscrepancyLink $link): array => $this->discrepancyLink($link, $discrepancy))->all()];
    }

    /** @return array<string, mixed> */
    private function discrepancyLink(TransferDiscrepancyLink $link, TransferDiscrepancy $discrepancy): array
    {
        $compensationId = null;
        $resolutionId = null;
        if ($link->type === 'COMPENSATION_RECEIPT') {
            $posting = TransferCompensationPosting::on($link->getConnectionName())->whereKey($link->source_document_id)->where('status', 'POSTED')
                ->where('stage', 'SUPPLEMENT_RECEIPT')->where('transfer_id', $discrepancy->transfer_id)
                ->whereHas('compensation', fn ($query) => $query->where('discrepancy_id', $discrepancy->id)->where('status', 'POSTED'))->first();
            $compensationId = $posting?->compensation_id;
        } elseif ($link->type === 'RETURN_TO_SOURCE') {
            $receipt = TransferReturnReceipt::on($link->getConnectionName())->whereKey($link->source_document_id)->where('status', 'POSTED')
                ->where('transfer_id', $discrepancy->transfer_id)->whereHas('resolution', fn ($query) => $query->where('discrepancy_id', $discrepancy->id))->first();
            $resolutionId = $receipt?->resolution_id;
        }

        return [...$link->only(['id', 'type', 'source_document_id', 'source_line_id', 'qty']),
            'compensation_id' => $compensationId, 'resolution_id' => $resolutionId];
    }

    /** @return array<string, mixed>|null */
    private function context(User $actor, Site $site, ?string $connection): ?array
    {
        if (! $this->access->allows($actor, 'transfers.view', $site->id)) {
            return null;
        }
        $shift = Shift::on($connection)->with('period')->where('site_id', $site->id)->whereIn('status', ['OPEN', 'COUNTING'])->first();

        return ['ready' => $site->is_active && $site->opening_status === 'READY_TO_OPERATE',
            'shift' => $shift ? [...$shift->only(['id', 'status', 'version', 'operating_mode', 'business_period_id']), 'period' => $shift->period->only(['id', 'code', 'label'])] : null];
    }
}
