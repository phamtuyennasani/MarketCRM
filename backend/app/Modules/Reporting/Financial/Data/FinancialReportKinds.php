<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Financial\Data;

final class FinancialReportKinds
{
    public const array SLUGS = [
        'revenue' => 'pay_revenue', 'collections' => 'pay_collections', 'receivables' => 'pay_receivables',
        'refunds' => 'pay_refunds', 'cash' => 'pay_cash', 'handovers' => 'pay_handovers',
    ];

    public const array LABELS = [
        'pay_revenue' => 'Doanh thu', 'pay_collections' => 'Tiền đã thu', 'pay_receivables' => 'Công nợ khách hàng',
        'pay_refunds' => 'Nghĩa vụ và chi hoàn', 'pay_cash' => 'Quỹ và biên bản chốt', 'pay_handovers' => 'Bàn giao và người giữ tiền',
    ];

    /** @return list<string> */
    public static function requirements(string $kind): array
    {
        return match ($kind) {
            'pay_revenue' => ['reports.view', 'sales.view'],
            'pay_collections', 'pay_refunds' => ['reports.view', 'payments.view'],
            'pay_receivables' => ['reports.view', 'payments.view', 'customers.view'],
            'pay_cash', 'pay_handovers' => ['reports.view', 'cash.view'],
            default => throw new \InvalidArgumentException('Unsupported financial report kind.'),
        };
    }
}
