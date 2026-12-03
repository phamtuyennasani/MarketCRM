<?php

declare(strict_types=1);

namespace App\Modules\Transfers\Services;

use App\Models\Shift;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\StockEvent;
use App\Models\TransferCompensation;
use App\Models\TransferCompensationConfirmation;
use App\Models\TransferCompensationPosting;
use App\Models\TransferDiscrepancy;
use App\Models\TransferLine;
use App\Models\User;
use App\Support\Commands\CanonicalPayload;
use App\Support\Decimal\Quantity;
use App\Support\Errors\DomainError;

final class TransferCompensationProof
{
    public function __construct(private TransferCompensationLedger $ledger, private TransferCompensationFacts $facts,
        private TransferLineState $state, private CanonicalPayload $payloads, private TransferCompensationOrigin $origins, private TransferCompensationHistory $history) {}

    /** @param list<array<string, mixed>> $lines */
    public function authorize(User $actor, string $type, string $id, array $lines): void
    {
        $posting = TransferCompensationPosting::query()->whereKey($id)->lockForUpdate()->firstOrFail();
        $case = TransferCompensation::query()->whereKey($posting->compensation_id)->lockForUpdate()->firstOrFail();
        $snapshot = $case->posting_snapshot;
        if ($case->status !== 'POSTING' || $case->applied_by === null || $case->applied_at === null || ! is_array($snapshot)
            || ($snapshot['schema'] ?? null) !== 1 || ($snapshot['compensation_id'] ?? null) !== $case->id
            || ($snapshot['version'] ?? null) !== $case->version || ($snapshot['plan_version'] ?? null) !== $case->plan_version
            || $posting->status !== 'POSTING' || $posting->version !== 1 || $posting->posted_by !== $actor->id
            || $posting->created_by !== $case->applied_by || $posting->qty !== $case->qty
            || (TransferCompensationLedger::TYPES[$posting->stage] ?? null) !== $type) {
            throw $this->invalid();
        }
        $caseIntent = $case->only(['id', 'plan_version', 'mode', 'qty', 'correction_of_line_id', 'receipt_condition', 'transfer_id',
            'transfer_line_id', 'discrepancy_id', 'lot_id', 'product_id', 'source_site_id', 'destination_site_id']);
        $confirmations = [];
        $shifts = [];
        foreach (['SOURCE', 'DESTINATION'] as $endpoint) {
            $siteId = $endpoint === 'SOURCE' ? $case->source_site_id : $case->destination_site_id;
            $site = Site::query()->findOrFail($siteId);
            $reference = $snapshot['confirmations'][$endpoint] ?? null;
            $confirmation = is_array($reference) ? TransferCompensationConfirmation::query()->whereKey($reference['id'])->where('compensation_id', $case->id)
                ->where('endpoint', $endpoint)->lockForUpdate()->first() : null;
            $latest = TransferCompensationConfirmation::query()->where('compensation_id', $case->id)->where('endpoint', $endpoint)->orderByDesc('sequence')->first();
            $confirmer = $confirmation === null ? null : User::query()->find($confirmation->confirmed_by);
            $side = $endpoint === 'SOURCE' ? 'source' : 'destination';
            $sideFacts = $snapshot[$side.'_facts'] ?? null;
            $shiftInfo = $snapshot['shifts'][$endpoint] ?? null;
            $shift = is_array($shiftInfo) ? Shift::query()->whereKey($shiftInfo['id'])->lockForUpdate()->first() : null;
            if (! $site->is_active || $site->opening_status !== 'READY_TO_OPERATE' || ! $confirmation || ! $confirmer
                || $confirmation->plan_version !== $case->plan_version || ! $this->facts->canConfirm($confirmer, $case, $endpoint)
                || $latest?->id !== $confirmation->id
                || ! is_array($sideFacts) || ! $this->same($sideFacts['intent'] ?? [], $caseIntent)
                || ! hash_equals($confirmation->basis_fingerprint, $this->payloads->hash($sideFacts))
                || $confirmation->basis_fingerprint !== ($snapshot[$side.'_fingerprint'] ?? null)
                || ! $shift || $shift->site_id !== $siteId || $shift->status !== 'OPEN' || ! in_array($shift->operating_mode, ['STOCK_ONLY', 'STOCK_AND_CASH'], true)
                || ! $this->same($shift->only(['id', 'site_id', 'business_period_id', 'status', 'version', 'operating_mode']), $shiftInfo)) {
                throw $this->invalid();
            }
            $confirmations[$endpoint] = $confirmation;
            $shifts[$endpoint] = $shift;
        }
        if ($posting->source_confirmation_id !== $confirmations['SOURCE']->id || $posting->destination_confirmation_id !== $confirmations['DESTINATION']->id) {
            throw $this->invalid();
        }
        $line = TransferLine::query()->findOrFail($case->transfer_line_id);
        $excess = TransferDiscrepancy::query()->whereKey($case->discrepancy_id)->lockForUpdate()->firstOrFail();
        $dispatchFacts = $this->history->dispatch($case->transfer, $case);
        $receiptFacts = $this->history->receipt($case);
        if (! $this->same($line->getAttributes(), $snapshot['source_facts']['original_line'])
            || ! $dispatchFacts['valid'] || ! $this->same($dispatchFacts, $snapshot['source_facts']['original_dispatch'])
            || ! $receiptFacts['valid'] || ! $this->same($receiptFacts, $snapshot['destination_facts']['original_receipt'])
            || ! $this->same($excess->getAttributes(), $snapshot['destination_facts']['excess'])
            || ! $this->same($excess->receiptLine?->getAttributes() ?? [], $snapshot['destination_facts']['receipt_line'] ?? [])
            || $excess->type !== 'EXCESS' || $excess->status !== 'OPEN' || Quantity::of($excess->unresolved_qty)->compareTo(Quantity::of($case->qty)) < 0) {
            throw $this->invalid();
        }
        $this->origin($case, $snapshot);
        // The reader excludes this entire half-chain, so it still proves the
        // immutable transfer baseline while balances reflect our own prefix.
        $baseline = $this->state->read($case->transfer, lock: true);
        $baseLine = null;
        foreach ($baseline['lines'] as $candidate) {
            if ($candidate['transfer_line_id'] === $case->transfer_line_id) {
                $baseLine = $candidate;
                break;
            }
        }
        if ($baseLine === null || $baseLine['transit_qty'] !== $snapshot['buckets']['TRANSIT']['qty']) {
            throw $this->invalid();
        }
        $stages = $this->ledger->stages($case);
        $index = array_search($posting->stage, $stages, true);
        $children = TransferCompensationPosting::query()->where('compensation_id', $case->id)->lockForUpdate()->get();
        if ($index === false || $children->count() !== $index + 1) {
            throw $this->invalid();
        }
        $buckets = $snapshot['buckets'];
        foreach (array_slice($stages, 0, $index) as $stage) {
            $previous = $children->firstWhere('stage', $stage);
            $endpoint = $stage === 'SUPPLEMENT_RECEIPT' ? 'DESTINATION' : 'SOURCE';
            if (! $previous || $previous->status !== 'POSTED' || $previous->posted_by !== $confirmations[$endpoint]->confirmed_by
                || $previous->created_by !== $case->applied_by || $previous->qty !== $case->qty) {
                throw $this->invalid();
            }
            $event = StockEvent::query()->where('type', TransferCompensationLedger::TYPES[$stage])
                ->where('source_document_type', 'TRANSFER_COMPENSATION_POSTING')->where('source_document_id', $previous->id)->first();
            $expected = $this->ledger->lines($case, $stage, $shifts[$endpoint]);
            if (! $event || $event->actor_id !== $previous->posted_by || ! $this->same($expected, $this->movements($event))) {
                throw $this->invalid();
            }
            foreach ($expected as $movement) {
                foreach ($buckets as &$bucket) {
                    if ($bucket['location_id'] === $movement['location_id'] && $bucket['lot_id'] === $movement['lot_id'] && $bucket['condition'] === $movement['condition']) {
                        $bucket['qty'] = Quantity::of($bucket['qty'])->plus(Quantity::of($movement['qty_delta']))->toString();
                        $bucket['version']++;
                    }
                }
                unset($bucket);
            }
        }
        foreach ($buckets as $name => $bucket) {
            $actual = StockBalance::query()->where('location_id', $bucket['location_id'])->where('lot_id', $bucket['lot_id'])->where('condition', $bucket['condition'])->first();
            if (($actual->qty ?? '0.000') !== $bucket['qty'] || ($actual->version ?? 0) !== $bucket['version']
                || ($snapshot['buckets'][$name]['balance_id'] !== null && $actual?->id !== $snapshot['buckets'][$name]['balance_id'])) {
                throw $this->invalid();
            }
        }
        $endpoint = $posting->stage === 'SUPPLEMENT_RECEIPT' ? 'DESTINATION' : 'SOURCE';
        $shift = $shifts[$endpoint];
        if ($posting->posted_by !== $confirmations[$endpoint]->confirmed_by || $posting->site_id !== $shift->site_id
            || $posting->shift_id !== $shift->id || $posting->business_period_id !== $shift->business_period_id
            || ! $this->same($this->ledger->lines($case, $posting->stage, $shift), $lines)) {
            throw $this->invalid();
        }
    }

    /** @param array<string, mixed> $snapshot */
    private function origin(TransferCompensation $case, array $snapshot): void
    {
        if ($case->mode === 'AVAILABLE_STOCK') {
            if ($case->correction_of_line_id !== null || $snapshot['source_facts']['origin'] !== null) {
                throw $this->invalid();
            }

            return;
        }
        $basis = $snapshot['source_facts']['origin'];
        $current = $this->origins->read($case->transfer, $case, lock: true);
        if (! is_array($basis) || $current === null || ! $current['valid'] || ! $this->same($current, $basis)
            || Quantity::of($current['remaining_qty'])->compareTo(Quantity::of($case->qty)) < 0) {
            throw $this->invalid();
        }
    }

    /** @return list<array<string, mixed>> */
    private function movements(StockEvent $event): array
    {
        return array_values($event->movements()->orderBy('line_no')->get()->map(fn ($movement): array => $movement->only([
            'site_id', 'location_id', 'lot_id', 'condition', 'qty_delta', 'shift_id', 'business_period_id']))->all());
    }

    /**
     * @param  array<mixed>  $first
     * @param  array<mixed>  $second
     */
    private function same(array $first, array $second): bool
    {
        return hash_equals($this->payloads->hash($first), $this->payloads->hash($second));
    }

    private function invalid(): DomainError
    {
        return new DomainError('STOCK_SOURCE_LINES_MISMATCH', 'Chuỗi bù sai số không khớp căn cứ, xác nhận, ca hoặc phần bút ghi đã thực hiện.');
    }
}
