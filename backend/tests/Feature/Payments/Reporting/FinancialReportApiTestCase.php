<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Reporting;

use App\Support\Clock\Clock;
use Tests\Feature\Payments\CashClose\CashCloseApiTestCase;

abstract class FinancialReportApiTestCase extends CashCloseApiTestCase
{
    /** @return array<string,mixed> */
    protected function financialInput(): array
    {
        return ['site_ids' => [$this->site->id], 'as_of' => app(Clock::class)->now()->format('Y-m-d\TH:i:s.u\Z'), 'mode' => 'EFFECTIVE'];
    }

    /** @param array<string,mixed> $report
     * @return array<string,mixed>
     */
    protected function exportInput(array $report): array
    {
        $filters = $report['filters'];
        unset($filters['period_mode']);

        return [...$filters, 'expected_source_fingerprint' => $report['source_fingerprint']];
    }

    /** @param array<array-key,mixed> $value */
    protected function assertNoPrivateReportFacts(array $value): void
    {
        foreach ($value as $key => $child) {
            $this->assertNotContains($key, ['_source_manifest', 'source_manifest', 'payload_hash', 'before_manifest', 'after_manifest', 'posting_manifest',
                'approval_manifest', 'current_manifest', 'cash_before', 'cash_after', 'balance_before', 'balance_after']);
            if (is_array($child)) {
                $this->assertNoPrivateReportFacts($child);
            }
        }
    }

    /** @param array<array-key,mixed> $value */
    protected function assertNoReportCustomerIdentity(array $value): void
    {
        foreach ($value as $key => $child) {
            $this->assertNotContains($key, ['customer_id', 'customer_name', 'customer_code', 'account_id', 'beneficiary_key', 'recipient_reference', 'delivery_reference']);
            if (is_array($child)) {
                $this->assertNoReportCustomerIdentity($child);
            }
        }
    }
}
