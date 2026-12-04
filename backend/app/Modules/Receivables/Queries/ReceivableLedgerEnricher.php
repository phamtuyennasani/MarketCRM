<?php

declare(strict_types=1);

namespace App\Modules\Receivables\Queries;

use App\Models\OpeningReceivable;
use App\Models\PaymentReceipt;
use App\Models\ReceivableAdjustment;
use App\Models\ReceivableEntry;
use App\Models\ReturnFinancialResolution;
use App\Models\Sale;
use App\Models\SaleSettlementSnapshot;
use App\Models\SettlementCorrection;
use App\Models\Site;
use App\Models\User;
use Illuminate\Support\Collection;

final class ReceivableLedgerEnricher
{
    /** @param Collection<int, ReceivableEntry> $entries
     * @return list<array<string, mixed>>
     */
    public function format(Collection $entries, bool $includeSite = false): array
    {
        if ($entries->isEmpty()) {
            return [];
        }

        $actorIds = $entries->pluck('actor_id')->filter()->unique()->values()->all();
        $actors = $actorIds === []
            ? collect()
            : User::on('mysql_report')->whereIn('id', $actorIds)->get(['id', 'name', 'username'])->keyBy('id');

        $sites = collect();
        if ($includeSite) {
            $siteIds = $entries->pluck('site_id')->unique()->values()->all();
            $sites = Site::on('mysql_report')->whereIn('id', $siteIds)->get(['id', 'code', 'name'])->keyBy('id');
        }

        $byType = $entries->groupBy('source_type');

        $openings = $byType->has('OPENING_RECEIVABLE')
            ? OpeningReceivable::on('mysql_report')->whereIn('id', $byType->get('OPENING_RECEIVABLE')->pluck('source_id')->unique()->all())->get(['id', 'code', 'source_note'])->keyBy('id')
            : collect();

        $adjustments = $byType->has('RECEIVABLE_ADJUSTMENT')
            ? ReceivableAdjustment::on('mysql_report')->whereIn('id', $byType->get('RECEIVABLE_ADJUSTMENT')->pluck('source_id')->unique()->all())->get(['id', 'code', 'reason', 'source_reference'])->keyBy('id')
            : collect();

        $receipts = $byType->has('PAYMENT_RECEIPT')
            ? PaymentReceipt::on('mysql_report')->whereIn('id', $byType->get('PAYMENT_RECEIPT')->pluck('source_id')->unique()->all())->get(['id', 'code', 'notes', 'sale_id'])->keyBy('id')
            : collect();

        $snapshots = $byType->has('SALE_SETTLEMENT_SNAPSHOT')
            ? SaleSettlementSnapshot::on('mysql_report')->whereIn('id', $byType->get('SALE_SETTLEMENT_SNAPSHOT')->pluck('source_id')->unique()->all())->get(['id', 'sale_id'])->keyBy('id')
            : collect();

        $snapshotSaleIds = $snapshots->pluck('sale_id')->filter()->unique()->values()->all();
        $sales = $snapshotSaleIds === []
            ? collect()
            : Sale::on('mysql_report')->whereIn('id', $snapshotSaleIds)->get(['id', 'code', 'notes'])->keyBy('id');

        $corrections = $byType->has('SETTLEMENT_CORRECTION')
            ? SettlementCorrection::on('mysql_report')->whereIn('id', $byType->get('SETTLEMENT_CORRECTION')->pluck('source_id')->unique()->all())->get(['id', 'code', 'request_reason', 'sale_id'])->keyBy('id')
            : collect();

        $resolutions = $byType->has('RETURN_FINANCIAL_RESOLUTION')
            ? ReturnFinancialResolution::on('mysql_report')->whereIn('id', $byType->get('RETURN_FINANCIAL_RESOLUTION')->pluck('source_id')->unique()->all())->get(['id', 'code', 'reason', 'sale_id', 'sale_return_id', 'settlement_policy'])->keyBy('id')
            : collect();

        $result = [];
        foreach ($entries as $entry) {
            $sourceCode = null;
            $note = null;
            $saleId = null;

            switch ($entry->source_type) {
                case 'OPENING_RECEIVABLE':
                    $doc = $openings->get($entry->source_id);
                    $sourceCode = $doc?->code;
                    $note = $doc?->source_note;
                    break;
                case 'RECEIVABLE_ADJUSTMENT':
                    $doc = $adjustments->get($entry->source_id);
                    $sourceCode = $doc?->code;
                    $note = $doc !== null ? trim($doc->reason.($doc->source_reference !== '' ? ' ('.$doc->source_reference.')' : '')) : null;
                    break;
                case 'PAYMENT_RECEIPT':
                    $doc = $receipts->get($entry->source_id);
                    $sourceCode = $doc?->code;
                    $note = $doc?->notes;
                    $saleId = $doc?->sale_id;
                    break;
                case 'SALE_SETTLEMENT_SNAPSHOT':
                    $snap = $snapshots->get($entry->source_id);
                    $saleId = $snap?->sale_id;
                    $sale = $saleId !== null ? $sales->get($saleId) : null;
                    $sourceCode = $sale?->code;
                    $note = $sale?->notes;
                    break;
                case 'SETTLEMENT_CORRECTION':
                    $doc = $corrections->get($entry->source_id);
                    $sourceCode = $doc?->code;
                    $note = $doc?->request_reason;
                    $saleId = $doc?->sale_id;
                    break;
                case 'RETURN_FINANCIAL_RESOLUTION':
                    $doc = $resolutions->get($entry->source_id);
                    $sourceCode = $doc?->code;
                    $note = $doc?->reason;
                    $saleId = $doc?->sale_id;
                    break;
            }

            $actor = $actors->get($entry->actor_id);
            $row = [
                'id' => $entry->id,
                'sequence' => (string) $entry->sequence,
                'entry_type' => $entry->entry_type,
                'entry_label' => $this->label($entry->entry_type),
                'source_type' => $entry->source_type,
                'source_id' => $entry->source_id,
                'source_code' => $sourceCode,
                'source_leg' => $entry->source_leg,
                'sale_id' => $saleId,
                'signed_amount' => $entry->signed_amount,
                'balance_before' => $entry->balance_before,
                'balance_after' => $entry->balance_after,
                'actor_id' => $entry->actor_id,
                'actor' => $actor !== null ? $actor->only(['id', 'name', 'username']) : null,
                'note' => $note,
                'posted_at' => $entry->posted_at->utc()->format('Y-m-d\TH:i:s.u\Z'),
            ];

            if ($includeSite) {
                $site = $sites->get($entry->site_id);
                $row['site_id'] = $entry->site_id;
                $row['site'] = $site !== null ? $site->only(['id', 'code', 'name']) : null;
            }

            $result[] = $row;
        }

        return $result;
    }

    private function label(string $entryType): string
    {
        return match ($entryType) {
            'OPENING' => 'Nợ đầu kỳ',
            'SALE_CREDIT' => 'Ghi nợ đơn bán',
            'DEBT_COLLECTION' => 'Thu nợ bằng tiền',
            'RETURN_DEBT_CANCEL' => 'Cấn nợ do trả hàng',
            'ADJUSTMENT' => 'Điều chỉnh công nợ',
            'CORRECTION' => 'Sửa phiếu thu',
            default => $entryType,
        };
    }
}
