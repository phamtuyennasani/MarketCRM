<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Financial\Services;

use App\Models\CashCount;
use App\Modules\Payments\CashClose\Services\CashCountState;
use App\Modules\Payments\Corrections\Contracts\ReceiptGraphReader;
use App\Modules\Payments\Corrections\Sources\CorrectionChainProof;
use Illuminate\Database\Connection;

/** Prove the complete committed chain before choosing any historical version. */
final class ReportReceiptHistory
{
    public function __construct(private ReceiptGraphReader $graphs, private CorrectionChainProof $proof, private CashCountState $counts) {}

    /** @return array<string,mixed> */
    public function read(Connection $db, string $id, string $asOf, string $mode): array
    {
        $graph = $this->graphs->read($id, $db->getName());
        $tip = $this->proof->read($graph);
        $posted = array_values(array_filter($graph->corrections, fn (array $s): bool => $s['status'] === 'POSTED'));
        usort($posted, fn (array $a, array $b): int => $a['source_version'] <=> $b['source_version']);
        $version = 1;
        $future = false;
        $count = null;
        if ($mode === 'ORIGINAL') {
            $model = CashCount::on($db->getName())->where('cash_session_id', $graph->original['cash_session_id'])->where('status', 'POSTED')->first();
            if ($model === null || ! ReportCommittedTime::reached($db, $model->close_request_result_id, $model->posted_at->toDateTimeString('microsecond'), $asOf)) {
                return ['available' => false, 'reason' => 'ORIGINAL_COUNT_UNAVAILABLE', 'tip' => $tip, 'original' => $graph->original, 'corrections' => $posted];
            }
            $count = $this->counts->read($model, $db->getName());
            FinancialReportWindow::check(in_array($id, array_column($count['cutoff']['events'], 'payment_receipt_id'), true));
        }
        foreach ($posted as $source) {
            $include = $mode === 'ORIGINAL' ? $source['posting_cash_session_id'] === $graph->original['cash_session_id']
                : ReportCommittedTime::reached($db, $source['approve_request_result_id'], $source['posted_at'], $asOf);
            FinancialReportWindow::check(! ($include && $future));
            if (! $include) {
                $future = true;

                continue;
            }
            $version = $source['result_source_version'];
            if ($count !== null) {
                $recorded = array_column($count['cutoff']['corrections'], 'id');
                FinancialReportWindow::check($source['cash_projection_applied'] === in_array($source['id'], $recorded, true));
                foreach ($graph->effects as $effect) {
                    if ($effect['correction_id'] !== $source['id']) {
                        continue;
                    }
                    $accounts = array_values(array_filter($count['count']['receivable_manifest'], fn (array $a): bool => $a['id'] === $effect['account_id']));
                    FinancialReportWindow::check(count($accounts) === 1 && in_array($effect['entry_id'], array_column($accounts[0]['entries'], 'id'), true));
                }
            }
        }
        $state = $this->proof->readAtVersion($graph, $version);

        return ['available' => true, 'state' => $state, 'tip' => $tip, 'original' => $graph->original, 'corrections' => $posted,
            'count_id' => $count['count']['id'] ?? null, 'cutoff_fingerprint' => $count['count']['cutoff_fingerprint'] ?? null];
    }
}
