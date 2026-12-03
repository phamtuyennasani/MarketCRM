<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Financial\Services;

use App\Modules\Payments\Refunds\Queries\RefundRows;
use Illuminate\Database\Connection;

final class HandoverReportData
{
    public function __construct(private RefundRows $rows, private ReportHandoverHistory $history) {}

    /** @param array<string,mixed> $filters
     * @param  list<string>|null  $periodIds
     * @return array{summary:array<string,mixed>,rows:list<array<string,mixed>>,manifest:array<string,mixed>}
     */
    public function capture(Connection $db, array $filters, ?array $periodIds): array
    {
        $window = new FinancialReportWindow($db, $filters, $periodIds);
        $headers = $this->rows->query($db->table('cash_handovers')->whereIn('site_id', $filters['site_ids'])->limit(20001));
        FinancialReportWindow::limit(count($headers));
        $summary = array_fill_keys(['sent_amount', 'accepted_amount', 'documented_amount', 'outstanding_amount', 'unassigned_retained_amount',
            'unused_next_shift_amount', 'used_next_shift_amount', 'activity_accepted_amount', 'activity_documented_amount'], '0');
        $summary['root_count'] = 0;
        $rows = $manifest = [];
        foreach ($headers as $header) {
            $facts = $this->history->read($db, $header['id'], $filters['as_of']);
            if (! $facts['available']) {
                continue;
            }
            $cohort = $window->contains($header['source_period_id'], $header['sent_at']);
            foreach ($facts['lines'] as $root) {
                if ($root['line_depth'] !== 0) {
                    continue;
                }
                $children = array_values(array_filter($facts['lines'], fn (array $l): bool => $l['parent_line_id'] === $root['id']));
                $ids = [$root['id'], ...array_column($children, 'id')];
                $receipts = array_values(array_filter($facts['receipts'], fn (array $r): bool => in_array($r['handover_line_id'], $ids, true)));
                $resolutions = array_values(array_filter($facts['resolutions'], fn (array $r): bool => in_array($r['handover_line_id'], $ids, true)));
                $sourceIds = array_values(array_filter(array_column($receipts, 'cash_source_id')));
                $uses = array_values(array_filter($facts['source_uses'], fn (array $u): bool => in_array($u['cash_source_id'], $sourceIds, true)));
                // Receive/resolve has an origin period only. Date/time activity must not invent a later shift.
                $activityReceipts = array_values(array_filter($receipts, fn (array $r): bool => ($periodIds === null || $cohort) && $window->contains($periodIds === null ? null : $header['source_period_id'], $r['confirmed_at'])));
                $activityResolutions = array_values(array_filter($resolutions, fn (array $r): bool => ($periodIds === null || $cohort) && $window->contains($periodIds === null ? null : $header['source_period_id'], $r['decided_at'])));
                if (! $cohort && $activityReceipts === [] && $activityResolutions === []) {
                    continue;
                }
                $pending = '0';
                foreach ($children as $child) {
                    $pending = FinancialReportWindow::add($pending, $child['outstanding_amount']);
                }
                $values = ['sent_amount' => $root['amount_sent'], 'accepted_amount' => $root['accepted_amount'], 'documented_amount' => $root['documented_amount'],
                    'outstanding_amount' => $root['outstanding_amount'], 'unassigned_retained_amount' => $root['destination_type'] === 'RETAINED'
                        ? FinancialReportWindow::add($root['outstanding_amount'], '-'.$pending) : '0', 'unused_next_shift_amount' => '0', 'used_next_shift_amount' => '0'];
                foreach ($receipts as $receipt) {
                    if ($receipt['destination_type'] !== 'NEXT_SHIFT') {
                        continue;
                    }
                    $key = in_array($receipt['cash_source_id'], array_column($uses, 'cash_source_id'), true) ? 'used_next_shift_amount' : 'unused_next_shift_amount';
                    $values[$key] = FinancialReportWindow::add($values[$key], $receipt['accepted_amount']);
                }
                if ($cohort) {
                    $summary['root_count']++;
                    foreach ($values as $key => $value) {
                        $summary[$key] = FinancialReportWindow::add($summary[$key], $value);
                    }
                }
                foreach ($activityReceipts as $receipt) {
                    $summary['activity_accepted_amount'] = FinancialReportWindow::add($summary['activity_accepted_amount'], $receipt['accepted_amount']);
                }
                foreach ($activityResolutions as $resolution) {
                    if ($resolution['resolution_kind'] === 'RESPONSIBILITY_DECISION') {
                        $summary['activity_documented_amount'] = FinancialReportWindow::add($summary['activity_documented_amount'], $resolution['amount']);
                    }
                }
                $rows[] = [...$values, 'row_type' => 'HANDOVER_ROOT', 'source_id' => $root['id'], 'site_id' => $header['site_id'],
                    'business_period_id' => $header['source_period_id'], 'shift_id' => $header['source_shift_id'], 'occurred_at' => $header['sent_at'],
                    'activity_period_id' => null, 'row_scope' => $cohort ? 'ORIGIN_COHORT' : 'ACTIVITY_ONLY', 'handover_id' => $header['id'],
                    'source_version' => $root['version'], 'status' => $root['status'], 'destination_type' => $root['destination_type'],
                    'giver_id' => $root['giver_id'], 'recipient_id' => $root['recipient_id'], 'children' => $children, 'receipts' => $receipts,
                    'resolutions' => $resolutions, 'source_uses' => $uses, 'activity_receipts' => $activityReceipts, 'activity_resolutions' => $activityResolutions];
            }
            $manifest[$header['id']] = $facts;
        }
        FinancialReportWindow::limit(count($rows));

        FinancialReportWindow::limitSources($manifest);

        return ['summary' => $summary, 'rows' => $rows, 'manifest' => $manifest];
    }
}
