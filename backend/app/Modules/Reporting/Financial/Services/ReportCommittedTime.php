<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Financial\Services;

use Illuminate\Database\Connection;

/** Logical command completion, not a claim about real commit wall-clock time. Caller proves the typed source. */
final class ReportCommittedTime
{
    public static function of(Connection $db, string $claimId): string
    {
        FinancialReportWindow::check($db->getName() === 'mysql_report' && $db->transactionLevel() > 0);
        $claim = $db->table('request_results')->where('id', FinancialReportWindow::id($claimId))->first();
        FinancialReportWindow::check($claim !== null && $claim->posted_at !== null && $claim->result_reference !== null && $claim->result_payload !== null);
        if ($claim === null || ! is_string($claim->posted_at)) {
            throw new \LogicException('Command completion checked above.');
        }

        return FinancialReportWindow::instant($claim->posted_at);
    }

    public static function visible(Connection $db, string $claimId, string $asOf): bool
    {
        return self::of($db, $claimId) <= FinancialReportWindow::instant($asOf);
    }

    public static function reached(Connection $db, string $claimId, string $businessAt, string $asOf): bool
    {
        return FinancialReportWindow::instant($businessAt) <= FinancialReportWindow::instant($asOf) && self::visible($db, $claimId, $asOf);
    }
}
