<?php

declare(strict_types=1);

namespace App\Modules\Transfers\Services;

use App\Models\StockEvent;
use App\Models\Transfer;
use App\Models\TransferCompensation;
use App\Models\TransferCompensationPosting;
use App\Support\Commands\CanonicalPayload;
use App\Support\Decimal\Quantity;
use App\Support\Errors\DomainError;

/** Half of a compensation chain is never visible as effective transfer history. */
final class TransferCompensationState
{
    public function __construct(private TransferCompensationLedger $ledger, private CanonicalPayload $payloads) {}

    /** @return array<string, mixed> */
    public function read(Transfer $transfer, bool $lock = false): array
    {
        $connection = $transfer->getConnectionName() ?? 'mysql';
        $cases = TransferCompensation::on($connection)->where('transfer_id', $transfer->id)->where('status', 'POSTED')->orderBy('id')
            ->when($lock, fn ($query) => $query->lockForUpdate())->get();
        $postings = TransferCompensationPosting::on($connection)->whereIn('compensation_id', $cases->modelKeys())->orderBy('id')
            ->when($lock, fn ($query) => $query->lockForUpdate())->get();
        $rows = [];
        foreach ($cases as $case) {
            $children = $postings->where('compensation_id', $case->id);
            $expectedStages = $this->ledger->stages($case);
            if ($children->count() !== count($expectedStages)) {
                throw $this->invalid();
            }
            foreach ($expectedStages as $stage) {
                $matches = $children->where('stage', $stage);
                if ($matches->count() !== 1) {
                    throw $this->invalid();
                }
                $posting = $matches->first();
                if ($posting->status !== 'POSTED' || $posting->qty !== $case->qty || $posting->transfer_id !== $transfer->id) {
                    throw $this->invalid();
                }
                $event = StockEvent::on($connection)->where('type', TransferCompensationLedger::TYPES[$stage])
                    ->where('source_document_type', 'TRANSFER_COMPENSATION_POSTING')->where('source_document_id', $posting->id)->first();
                $expectedSite = $stage === 'SUPPLEMENT_RECEIPT' ? $case->destination_site_id : $case->source_site_id;
                if (! $event || $event->actor_id !== $posting->posted_by || $posting->site_id !== $expectedSite
                    || $posting->shift->site_id !== $expectedSite || $posting->business_period_id !== $posting->shift->business_period_id
                    || $posting->created_by !== $case->applied_by || $posting->version !== 1
                    || $posting->condition !== ($stage === 'SUPPLEMENT_RECEIPT' ? $case->receipt_condition : 'SELLABLE')) {
                    throw $this->invalid();
                }
                $actual = $event->movements()->orderBy('line_no')->get()->map(fn ($movement): array => $movement->only([
                    'site_id', 'location_id', 'lot_id', 'condition', 'qty_delta', 'shift_id', 'business_period_id']))->all();
                $expected = $this->ledger->lines($case, $stage, $posting->shift, $connection);
                if (! hash_equals($this->payloads->hash($expected), $this->payloads->hash($actual))) {
                    throw $this->invalid();
                }
            }
            $current = $rows[$case->transfer_line_id] ?? ['additional_dispatched_qty' => '0.000', 'additional_received_qty' => '0.000'];
            foreach (array_keys($current) as $key) {
                $current[$key] = Quantity::of($current[$key])->plus(Quantity::of($case->qty))->toString();
            }
            $rows[$case->transfer_line_id] = $current;
        }

        return ['lines' => $rows, 'receipts' => $postings->where('stage', 'SUPPLEMENT_RECEIPT')->values(),
            'manifest' => ['compensations' => $cases->map->getAttributes()->all(), 'compensation_postings' => $postings->map->getAttributes()->all()]];
    }

    private function invalid(): DomainError
    {
        return new DomainError('TRANSFER_COMPENSATION_HISTORY_INVALID', 'Chuỗi bù sai số đã ghi không khớp chứng từ và sổ kho.');
    }
}
