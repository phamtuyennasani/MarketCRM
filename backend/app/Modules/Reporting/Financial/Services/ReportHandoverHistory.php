<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Financial\Services;

use App\Models\CashHandover;
use App\Modules\Payments\CashClose\Services\CashHandoverOrigin;
use App\Modules\Payments\CashClose\Services\CashHandoverState;
use App\Modules\Payments\Refunds\Queries\RefundRows;
use Illuminate\Database\Connection;

final class ReportHandoverHistory
{
    public function __construct(private CashHandoverState $state, private RefundRows $rows) {}

    /** @return array<string,mixed> */
    public function read(Connection $db, string $id, string $asOf): array
    {
        $model = CashHandover::on($db->getName())->whereKey($id)->firstOrFail();
        $graph = $this->state->read($model, $db->getName());
        $header = $graph['handover'];
        $selectedHeader = null;
        $future = false;
        foreach ($header['current_manifest']['history'] as $step) {
            $businessAt = $step['claim']['result']['status'] === 'SENT' ? $header['sent_at'] : ReportCommittedTime::of($db, $step['request_result_id']);
            $include = ReportCommittedTime::reached($db, $step['request_result_id'], $businessAt, $asOf);
            FinancialReportWindow::check(! ($include && $future));
            if ($include) {
                $selectedHeader = $step['claim']['result'];
            } else {
                $future = true;
            }
        }
        if ($selectedHeader === null || $selectedHeader['status'] !== 'SENT') {
            return ['available' => false];
        }
        $indexed = [];
        $steps = array_fill_keys(array_map(fn (array $line): string => FinancialReportWindow::id($line['id']), $graph['lines']), []);
        foreach ($graph['lines'] as $line) {
            $createdAt = $line['parent_line_id'] === null ? $header['sent_at'] : ReportCommittedTime::of($db, $line['create_request_result_id']);
            $line['visible'] = ReportCommittedTime::reached($db, $line['create_request_result_id'], $createdAt, $asOf);
            $line['created_at'] = $createdAt;
            $line['accepted_amount'] = $line['documented_amount'] = '0';
            $line['outstanding_amount'] = $line['amount_sent'];
            $line['version'] = 1;
            $line['disputed'] = false;
            $lineId = FinancialReportWindow::id($line['id']);
            $indexed[$lineId] = $line;
            if ($line['parent_line_id'] !== null) {
                $steps[FinancialReportWindow::id($line['parent_line_id'])][] = ['kind' => 'RELEASE', 'amount' => $line['amount_sent'], 'at' => $createdAt, 'completed_at' => ReportCommittedTime::of($db, $line['create_request_result_id']),
                    'before' => $line['current_manifest']['creation']['payload']['expected_version']];
            }
        }
        foreach ($graph['receipts'] as $receipt) {
            $this->append($steps, $indexed[$receipt['handover_line_id']], 'RECEIVE', $receipt['accepted_amount'], $receipt['confirmed_at'], ReportCommittedTime::of($db, $receipt['request_result_id']), $receipt['receipt_manifest']['facts']);
        }
        foreach ($graph['resolutions'] as $resolution) {
            $this->append($steps, $indexed[$resolution['handover_line_id']], $resolution['resolution_kind'] === 'RESPONSIBILITY_DECISION' ? 'RESOLVE' : 'ACK',
                $resolution['amount'], $resolution['decided_at'], ReportCommittedTime::of($db, $resolution['request_result_id']), $resolution['resolution_manifest']['facts']);
        }
        foreach ($indexed as &$line) {
            $future = false;
            usort($steps[$line['id']], fn (array $a, array $b): int => $a['before'] <=> $b['before']);
            foreach ($steps[$line['id']] as $step) {
                $include = self::visible($step['at'], $asOf) && self::visible($step['completed_at'], $asOf);
                FinancialReportWindow::check(! ($include && $future));
                if (! $include) {
                    $future = true;

                    continue;
                }
                FinancialReportWindow::check($line['visible'] && $step['before'] === $line['version']);
                if ($step['kind'] === 'RECEIVE') {
                    $line['accepted_amount'] = FinancialReportWindow::add($line['accepted_amount'], $step['amount']);
                } elseif ($step['kind'] === 'RESOLVE') {
                    $line['documented_amount'] = FinancialReportWindow::add($line['documented_amount'], $step['amount']);
                } elseif ($step['kind'] === 'ACK') {
                    $line['disputed'] = true;
                }
                if (in_array($step['kind'], ['RECEIVE', 'RESOLVE'], true)) {
                    $line['outstanding_amount'] = FinancialReportWindow::add($line['outstanding_amount'], '-'.$step['amount']);
                }
                $line['version']++;
            }
            $line['status'] = CashHandoverOrigin::status($line['accepted_amount'], $line['documented_amount'], $line['outstanding_amount'], $line['destination_type'], $line['disputed']);
            unset($line['current_manifest'], $line['current_request_result_id'], $line['updated_at']);
        }
        unset($line);
        $lines = array_values(array_filter($indexed, fn (array $l): bool => $l['visible']));
        $receipts = array_values(array_filter($graph['receipts'], fn (array $r): bool => ReportCommittedTime::reached($db, $r['request_result_id'], $r['confirmed_at'], $asOf)));
        $resolutions = array_values(array_filter($graph['resolutions'], fn (array $r): bool => ReportCommittedTime::reached($db, $r['request_result_id'], $r['decided_at'], $asOf)));
        $uses = array_values(array_filter($graph['source_uses'], fn (array $u): bool => self::visible($u['posted_at'], $asOf) && ReportCashEventTime::visible($db, $this->rows->row('cash_events', $u['cash_event_id'], $db->getName()), $asOf)));
        foreach ($uses as $use) {
            FinancialReportWindow::check(in_array($use['cash_source_id'], array_column($receipts, 'cash_source_id'), true));
        }

        return ['available' => true, 'header' => [...$header, 'version' => $selectedHeader['version']], 'count_id' => $graph['count']['count']['id'],
            'lines' => $lines, 'receipts' => $receipts, 'resolutions' => $resolutions, 'source_uses' => $uses];
    }

    /** @param array<string,list<array<string,mixed>>> $steps
     * @param  array<string,mixed>  $line
     * @param  array<string,mixed>  $facts
     */
    private function append(array &$steps, array $line, string $kind, string $amount, string $at, string $completedAt, array $facts): void
    {
        $steps[FinancialReportWindow::id($line['id'])][] = ['kind' => $kind, 'amount' => $amount, 'at' => $at, 'completed_at' => $completedAt, 'before' => $facts['line_version_before']];
        if ($line['parent_line_id'] !== null) {
            $steps[FinancialReportWindow::id($line['parent_line_id'])][] = ['kind' => $kind, 'amount' => $amount, 'at' => $at, 'completed_at' => $completedAt, 'before' => $facts['parent_version_before']];
        }
    }

    private static function visible(string $at, string $asOf): bool
    {
        return FinancialReportWindow::instant($at) <= FinancialReportWindow::instant($asOf);
    }
}
