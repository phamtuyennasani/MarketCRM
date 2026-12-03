<?php

declare(strict_types=1);

namespace App\Modules\Payments\Corrections\Services;

use App\Modules\Payments\Corrections\Contracts\ReceiptGraphReader;
use App\Modules\Payments\Corrections\Data\EffectiveReceiptSnapshot;
use App\Modules\Payments\Corrections\Sources\CorrectionChainProof;
use App\Modules\Payments\Refunds\Data\RefundLockIds;
use App\Support\Commands\CommandContext;

/** Internal history-only origin dependency. Never a replacement for ordinary current-state readers. */
final class ReceiptCreationState
{
    public function __construct(private ReceiptGraphReader $graphs, private CorrectionChainProof $proof) {}

    public function read(string $receiptId, string $connection = 'mysql_report', bool $lock = false, ?int $sourceVersion = null): EffectiveReceiptSnapshot
    {
        $graph = $this->graphs->read($receiptId, $connection, $lock);

        return $sourceVersion === null ? $this->proof->read($graph) : $this->proof->readAtVersion($graph, $sourceVersion);
    }

    public function assertPosting(string $receiptId, CommandContext $context, string $connection = 'mysql'): EffectiveReceiptSnapshot
    {
        $claim = $this->graphs->currentClaim($context, $connection);

        return $this->proof->assertPosting($this->graphs->read($receiptId, $connection, true), $claim);
    }

    /** @return array<string,mixed> */
    public function lockIds(string $receiptId, string $connection = 'mysql_report', bool $lock = false, ?CommandContext $context = null): array
    {
        $graph = $this->graphs->read($receiptId, $connection, $lock);
        if ($context === null) {
            $this->proof->read($graph);
        } else {
            $this->proof->assertPosting($graph, $this->graphs->currentClaim($context, $connection));
        }
        $original = $graph->original;
        $accounts = array_values(array_filter([$original['account_id'], ...array_column($graph->accounts, 'id'),
            ...array_column($graph->effects, 'account_id'), ...array_column($graph->segments, 'account_id')]));
        $customers = array_values(array_filter([$original['customer_id'], ...array_column($graph->accounts, 'customer_id'),
            ...array_column($graph->effects, 'customer_id'), ...array_column($graph->segments, 'customer_id')]));

        return RefundLockIds::normalize(['site_id' => $original['site_id'], 'receipt_ids' => [$receiptId],
            'sale_ids' => $original['sale_id'] === null ? [] : [$original['sale_id']], 'account_ids' => $accounts, 'customer_ids' => $customers,
            'obligation_ids' => array_column($graph->obligations, 'id'),
            'cash_session_ids' => array_values(array_filter([$original['cash_session_id'], ...array_column($graph->corrections, 'posting_cash_session_id')]))]);
    }
}
