<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Services;

use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\Corrections\Services\ReceiptCreationState;
use App\Modules\Payments\Corrections\Sources\CorrectionSourceProof;
use App\Modules\Payments\Refunds\Data\CurrentRefundClaim;
use App\Modules\Payments\Refunds\Data\RefundCommandResult as Results;
use App\Modules\Payments\Refunds\Data\RefundLockIds;
use App\Modules\Payments\Refunds\Data\RefundObligationSnapshot;
use App\Modules\Payments\Refunds\Data\RefundProgressionGraph;
use App\Modules\Payments\Refunds\Data\RefundTerminalPayload;
use App\Modules\Payments\Refunds\Queries\RefundRows;
use App\Modules\Payments\Refunds\Sources\ObligationCreationFacts;
use App\Modules\Payments\Refunds\Sources\RefundClaimProof;
use App\Modules\Payments\Refunds\Sources\RefundProgressionProof;
use App\Modules\Payments\Refunds\Sources\ReturnFinancialSourceProof;
use App\Modules\Payments\Refunds\Support\RefundGuard as Guard;
use App\Support\Commands\CommandContext;

/** Immutable origin and current transitions are verified independently, without a reader cycle. */
final class RefundObligationState
{
    public function __construct(private RefundRows $rows, private ReceiptCreationState $receipts,
        private ReturnFinancialSourceProof $returns, private ObligationCreationFacts $creations, private RefundProgressionProof $proof,
        private CashProjectionHistory $cashHistory, private ReadSnapshot $snapshots) {}

    public function read(string $id, string $connection = 'mysql_report', bool $lock = false): RefundObligationSnapshot
    {
        return $this->verify($id, $connection, $lock);
    }

    public function assertPosting(string $id, CommandContext $context, string $connection = 'mysql'): RefundObligationSnapshot
    {
        return $this->verify($id, $connection, true, $this->rows->currentClaim($context, $connection), $context);
    }

    public function readWhilePostingCorrection(string $id, CommandContext $context, string $connection = 'mysql'): RefundObligationSnapshot
    {
        Guard::check(in_array($context->operation,
            [CorrectionSourceProof::CREATE, CorrectionSourceProof::APPROVE, CorrectionSourceProof::REJECT], true), 'REFUND_CURRENT_SOURCE');

        return $this->verify($id, $connection, true, context: $context);
    }

    /** Prove the committed prefix of the one actual staged payout; no generic phase/filter bypass. */
    public function beforePostingPayout(string $payoutId, CommandContext $context, string $connection = 'mysql'): RefundObligationSnapshot
    {
        $claim = $this->rows->currentClaim($context, $connection);
        $payout = $this->rows->row('refund_payouts', $payoutId, $connection, true);
        Guard::check($context->operation === Results::POST && $claim->permits($claim->row, $payout, 'request_result_id', Results::POST, $payout['cashier_id'])
            && $payout['status'] === 'POSTING' && $payout['cash_event_id'] === null && $payout['posted_at'] === null
            && $claim->row['payload_hash'] === RefundClaimProof::payloadHash($payout['site_id'], RefundTerminalPayload::fromSourceFacts($payout, Results::POST)), 'REFUND_STAGED_PAYOUT');

        return $this->verify($payout['obligation_id'], $connection, true, stagedPayout: $payout);
    }

    /** @param array<string,mixed>|null $stagedPayout */
    private function verify(string $id, string $connection, bool $lock, ?CurrentRefundClaim $current = null,
        ?CommandContext $context = null, ?array $stagedPayout = null): RefundObligationSnapshot
    {
        $obligation = $this->rows->row('refund_obligations', $id, $connection, $lock);
        $creation = $this->creations->project($obligation);
        $ids = RefundLockIds::normalize(['site_id' => $creation['site_id'], 'obligation_ids' => [$id],
            'customer_ids' => $creation['customer_id'] === null ? [] : [$creation['customer_id']],
            'sale_ids' => $creation['sale_id'] === null ? [] : [$creation['sale_id']]]);
        if ($creation['source_type'] === 'CORRECTION') {
            $source = $this->rows->row('settlement_corrections', $creation['source_id'], $connection, $lock);
            $posting = $context !== null && in_array($context->operation,
                [CorrectionSourceProof::CREATE, CorrectionSourceProof::APPROVE, CorrectionSourceProof::REJECT], true);
            Guard::check($current === null || $current->row['id'] !== $creation['request_result_id'] || $posting, 'REFUND_CREATION_CLAIM');
            $state = $posting ? $this->receipts->assertPosting($source['receipt_id'], $context, $connection)
                : $this->receipts->read($source['receipt_id'], $connection, $lock);
            $matches = array_values(array_filter($state->body['obligations'], fn (array $row): bool => $row['id'] === $id));
            Guard::check(count($matches) === 1 && Guard::same($matches[0], $creation), 'REFUND_CREATION_ORIGIN');
            $ids = RefundLockIds::merge($ids, $this->receipts->lockIds($source['receipt_id'], $connection, $lock, $posting ? $context : null));
        } else {
            $state = $this->returns->read($creation['source_id'], $connection, $lock,
                $current !== null && $current->row['id'] === $creation['request_result_id'] ? $current : null);
            $header = $state->body['resolution'];
            Guard::check($header['refund_obligation_id'] === $id && $header['refund_amount'] === $creation['approved_amount']
                && $header['approve_request_result_id'] === $creation['request_result_id'] && $header['approved_by'] === $creation['approved_by']
                && $header['approved_at'] === $creation['approved_at'] && $header['beneficiary_kind'] === $creation['beneficiary_kind']
                && $header['beneficiary_key'] === $creation['beneficiary_key'] && $header['recipient_reference'] === $creation['recipient_reference'], 'REFUND_CREATION_ORIGIN');
            $ids = RefundLockIds::merge($ids, $state->lockIds);
        }
        $graph = $this->graph($obligation, $ids, $connection, $lock);
        foreach ($graph->payouts as $payout) {
            if ($payout['status'] !== 'POSTED') {
                continue;
            }
            $prefix = $this->cashHistory->prefix($payout['cash_session_id'], $payout['cash_version_before'], $payout['cash_sequence_before'], $connection, $lock, $context);
            Guard::check($payout['cash_balance_before'] === $prefix['balance'], 'REFUND_PAYOUT_CASH_PREFIX');
        }
        if ($stagedPayout !== null) {
            $matches = array_values(array_filter($graph->payouts, fn (array $row): bool => $row['id'] === $stagedPayout['id']));
            Guard::check(count($matches) === 1 && Guard::same($matches[0], $stagedPayout), 'REFUND_STAGED_PAYOUT');
            $graph = new RefundProgressionGraph($graph->obligation, $graph->intents,
                array_values(array_filter($graph->payouts, fn (array $row): bool => $row['id'] !== $stagedPayout['id'])),
                $graph->cashEvents, array_values(array_filter($graph->requests, fn (array $row): bool => $row['id'] !== $stagedPayout['request_result_id'])), $graph->lockIds);
        }

        return $current === null ? $this->proof->read($graph, $creation) : $this->proof->assertPosting($graph, $creation, $current);
    }

    /** @param array<string,mixed> $obligation
     * @param  array<string,mixed>  $ids
     */
    private function graph(array $obligation, array $ids, string $connection, bool $lock): RefundProgressionGraph
    {
        $db = $this->rows->connection($connection);
        $intents = $this->rows->read('refund_payout_intents', $connection, ['obligation_id' => $obligation['id']], lock: $lock);
        $intentIds = array_column($intents, 'id');
        $payouts = $this->rows->query($db->table('refund_payouts')->where(fn ($q) => $q->where('obligation_id', $obligation['id'])
            ->orWhereIn('payout_intent_id', $intentIds)), $lock);
        $payoutIds = array_column($payouts, 'id');
        $events = $this->rows->query($db->table('cash_events')->where(fn ($q) => $q->whereIn('refund_payout_id', $payoutIds)
            ->orWhere(fn ($q) => $q->where('source_type', 'REFUND_PAYOUT')->whereIn('source_id', $payoutIds))), $lock);
        $claimIds = array_values(array_unique(array_filter([$obligation['request_result_id'], ...array_column($intents, 'create_request_result_id'),
            ...array_column($intents, 'finalize_request_result_id'), ...array_column($payouts, 'request_result_id')])));
        // A locking operation/reference range scan can encounter another pending
        // claim whose Site FK is waiting on this transaction. Discover committed
        // aliases on the independent report snapshot, then lock exact IDs only.
        $discoverAliases = fn (): array => $this->rows->query($this->rows->connection('mysql_report')->table('request_results')
            ->whereNotNull('posted_at')->where(fn ($q) => $q->where(fn ($q) => $q->where('operation', Results::POST)->whereIn('result_reference', $payoutIds))
            ->orWhere(fn ($q) => $q->where('operation', Results::CANCEL)->whereIn('result_reference', $intentIds))));
        $aliases = $connection === 'mysql_report' ? $discoverAliases() : $this->snapshots->run($discoverAliases);
        $requestIds = array_values(array_unique([...$claimIds, ...array_column($aliases, 'id')]));
        $requests = $this->rows->read('request_results', $connection, in: ['id' => $requestIds], lock: $lock);
        $ids = RefundLockIds::merge($ids, ['site_id' => $obligation['site_id'], 'intent_ids' => $intentIds,
            'cash_session_ids' => array_values(array_unique(array_column($intents, 'cash_session_id')))]);

        return new RefundProgressionGraph($obligation, $intents, $payouts, $events, $requests, $ids);
    }
}
