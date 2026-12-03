<?php

declare(strict_types=1);

namespace App\Modules\Transfers\Queries;

use App\Models\InventoryAdjustmentLine;
use App\Models\StockBalance;
use App\Models\StockEvent;
use App\Models\Transfer;
use App\Models\TransferCompensation;
use App\Models\TransferCompensationConfirmation;
use App\Models\TransferCompensationPosting;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Transfers\Resources\TransferResource;
use App\Modules\Transfers\Services\TransferCompensationFacts;
use App\Modules\Transfers\TransfersAccess;
use App\Support\Decimal\Quantity;
use App\Support\Errors\DomainError;

final class TransferCompensationQuery
{
    public function __construct(private ReadSnapshot $snapshot, private TransferResource $resource,
        private TransferCompensationFacts $facts, private TransfersAccess $reads, private Access $access) {}

    /** @return array<string, mixed> */
    public function options(User $actor, string $id, string $siteId): array
    {
        return $this->snapshot->run(function () use ($actor, $id, $siteId): array {
            $transfer = Transfer::on('mysql_report')->findOrFail($id);
            $this->reads->view($actor, $transfer);
            abort_unless($this->reads->allowsAt($actor, $transfer, 'transfers.reconcile', $siteId), 403);
            if ($transfer->dispatched_at === null) {
                throw new DomainError('TRANSFER_COMPENSATION_STATE_INVALID', 'Chỉ đối soát phiếu đã xuất.');
            }
            $entry = $this->resource->make($actor, $transfer);
            $lots = $transfer->lines()->pluck('lot_id');
            $corrections = InventoryAdjustmentLine::on('mysql_report')->with(['document.count', 'document.shift'])
                ->where('site_id', $transfer->source_site_id)->whereIn('lot_id', $lots)->where('condition', 'SELLABLE')->where('qty_delta', '<', '0')
                ->whereHas('document', fn ($query) => $query->where('status', 'POSTED')->where('posted_at', '>=', $transfer->dispatched_at)
                    ->whereHas('count', fn ($count) => $count->where('status', 'POSTED'))
                    ->whereHas('shift', fn ($shift) => $shift->where('status', 'CLOSED')))
                ->orderBy('id')->get()->map(fn (InventoryAdjustmentLine $line): array => $this->correction($actor, $line))
                ->filter(fn (array $line): bool => Quantity::of($line['remaining_qty'])->isPositive())->values()->all();

            return ['transfer' => $entry, 'site_id' => $siteId, 'corrections' => $corrections];
        });
    }

    /** @return array<string, mixed> */
    public function show(User $actor, string $transferId, string $compensationId): array
    {
        return $this->snapshot->run(function () use ($actor, $transferId, $compensationId): array {
            $transfer = Transfer::on('mysql_report')->findOrFail($transferId);
            $this->reads->view($actor, $transfer);
            $case = TransferCompensation::on('mysql_report')->where('transfer_id', $transferId)->whereKey($compensationId)->firstOrFail();
            $state = $this->facts->read($transfer, $case, false, 'mysql_report');
            $entry = $this->resource->make($actor, $transfer);
            $result = $case->only(['id', 'code', 'mode', 'transfer_id', 'transfer_line_id', 'discrepancy_id', 'lot_id', 'product_id',
                'source_site_id', 'destination_site_id', 'correction_of_line_id', 'qty', 'receipt_condition', 'plan_version', 'version',
                'status', 'site_id', 'created_by', 'reason', 'applied_by', 'cancelled_by', 'cancellation_reason']);
            foreach (['created_at', 'applied_at', 'cancelled_at'] as $field) {
                $result[$field] = $case->getAttribute($field)?->utc()->format('Y-m-d\TH:i:s.u\Z');
            }
            $result['last_wait_reasons'] = $case->wait_reasons;
            $result['wait_reasons'] = $state['wait_reasons'];
            $result['ready_to_apply'] = $case->status === 'WAITING' && $state['wait_reasons'] === [];
            $result['chain'] = $state['chain'];
            $result['basis_fingerprints'] = ['SOURCE' => $state['source_fingerprint'], 'DESTINATION' => $state['destination_fingerprint']];
            $result['source_available_qty'] = StockBalance::on('mysql_report')->where('lot_id', $case->lot_id)->where('condition', 'SELLABLE')
                ->whereHas('location', fn ($query) => $query->where('type', 'SITE')->where('site_id', $case->source_site_id))->value('qty') ?? '0.000';
            $result['correction'] = $case->correction_of_line_id === null ? null
                : $this->correction($actor, InventoryAdjustmentLine::on('mysql_report')->with(['document.count', 'document.shift'])->findOrFail($case->correction_of_line_id));
            $result['confirmations'] = TransferCompensationConfirmation::on('mysql_report')->where('compensation_id', $case->id)
                ->orderBy('endpoint')->orderBy('sequence')->get()->map(function (TransferCompensationConfirmation $confirmation) use ($state): array {
                    return [...$confirmation->only(['id', 'endpoint', 'site_id', 'plan_version', 'sequence', 'basis_fingerprint', 'confirmed_by', 'proof_note']),
                        'confirmed_at' => $confirmation->confirmed_at->utc()->format('Y-m-d\TH:i:s.u\Z'),
                        'actor' => User::on('mysql_report')->findOrFail($confirmation->confirmed_by)->only(['id', 'name']),
                        'used' => TransferCompensationPosting::on('mysql_report')->where('compensation_id', $confirmation->compensation_id)->where('status', 'POSTED')
                            ->where(fn ($query) => $query->where('source_confirmation_id', $confirmation->id)->orWhere('destination_confirmation_id', $confirmation->id))->exists(),
                        'current' => ($state['confirmations'][$confirmation->endpoint]->id ?? null) === $confirmation->id
                            && $state['confirmation_valid'][$confirmation->endpoint]];
                })->all();
            $result['postings'] = TransferCompensationPosting::on('mysql_report')->where('compensation_id', $case->id)->where('status', 'POSTED')
                ->orderBy('stage')->get()->map(fn (TransferCompensationPosting $posting): array => $this->postingSummary($posting))->all();
            $result['shifts'] = [];
            foreach (['SOURCE', 'DESTINATION'] as $endpoint) {
                $shift = $state['shifts'][$endpoint];
                $result['shifts'][$endpoint] = $shift === null ? null : [...$shift->only(['id', 'status', 'version', 'site_id', 'business_period_id', 'operating_mode']),
                    'period' => $shift->period->only(['id', 'code', 'label'])];
            }
            $open = ! in_array($case->status, ['POSTED', 'CANCELLED'], true);
            $sites = array_values(array_filter([$case->source_site_id, $case->destination_site_id],
                fn (string $site): bool => $this->reads->allowsAt($actor, $transfer, 'transfers.reconcile', $site)));
            $result['permissions'] = ['confirm_source' => $open && $this->facts->canConfirm($actor, $case, 'SOURCE'),
                'confirm_destination' => $open && $this->facts->canConfirm($actor, $case, 'DESTINATION'),
                'resolve_sites' => $open ? $sites : [], 'cancel_sites' => $open ? $sites : []];

            return ['transfer' => $entry, 'compensation' => $result];
        });
    }

    /** @return array<string, mixed> */
    public function posting(User $actor, string $transferId, string $compensationId, string $postingId): array
    {
        return $this->snapshot->run(function () use ($actor, $transferId, $compensationId, $postingId): array {
            $transfer = Transfer::on('mysql_report')->findOrFail($transferId);
            $this->reads->view($actor, $transfer);
            $case = TransferCompensation::on('mysql_report')->where('transfer_id', $transferId)->whereKey($compensationId)->firstOrFail();
            $posting = TransferCompensationPosting::on('mysql_report')->where('compensation_id', $case->id)->where('status', 'POSTED')->whereKey($postingId)->firstOrFail();
            $event = StockEvent::on('mysql_report')->where('source_document_type', 'TRANSFER_COMPENSATION_POSTING')->where('source_document_id', $posting->id)->firstOrFail();
            $movements = $event->movements()->with(['location', 'lot.product'])->orderBy('line_no')->get()->map(fn ($row): array => [
                ...$row->only(['id', 'line_no', 'site_id', 'shift_id', 'business_period_id', 'location_type', 'lot_id', 'condition', 'qty_delta']),
                'lot_code' => $row->lot->lot_code, 'product' => $row->lot->product->only(['id', 'code', 'name']),
            ])->all();

            return ['transfer' => $transfer->only(['id', 'code']), 'compensation' => $case->only(['id', 'code', 'mode', 'correction_of_line_id', 'discrepancy_id']),
                'posting' => [...$this->postingSummary($posting), 'event_type' => $event->type, 'movements' => $movements]];
        });
    }

    /** @return array<string, mixed> */
    private function correction(User $actor, InventoryAdjustmentLine $line): array
    {
        $used = TransferCompensation::on('mysql_report')->where('correction_of_line_id', $line->id)->where('status', 'POSTED')->sum('qty');
        $capacity = Quantity::of($line->qty_delta)->negated();
        $remaining = $capacity->minus(Quantity::of((string) $used));

        return ['id' => $line->id, 'lot_id' => $line->lot_id, 'product_id' => $line->product_id,
            'qty_delta' => $line->qty_delta, 'remaining_qty' => $remaining->toString(), 'code' => $line->document->code,
            'count_id' => $line->document->stock_count_id, 'count_code' => $line->document->count->code, 'shift_id' => $line->document->shift_id,
            'posted_at' => $line->document->posted_at->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'can_view_count' => $this->access->allows($actor, 'stock.view', $line->site_id) && $this->access->allows($actor, 'shifts.view', $line->site_id)];
    }

    /** @return array<string, mixed> */
    private function postingSummary(TransferCompensationPosting $posting): array
    {
        return [...$posting->only(['id', 'code', 'stage', 'status', 'version', 'site_id', 'shift_id', 'business_period_id', 'qty', 'condition', 'created_by', 'posted_by', 'source_confirmation_id', 'destination_confirmation_id']),
            'posted_at' => $posting->posted_at->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'actor' => User::on('mysql_report')->findOrFail($posting->posted_by)->only(['id', 'name']),
            'stock_event_id' => StockEvent::on('mysql_report')->where('source_document_type', 'TRANSFER_COMPENSATION_POSTING')->where('source_document_id', $posting->id)->value('id')];
    }
}
