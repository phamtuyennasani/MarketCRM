<?php

declare(strict_types=1);

namespace Tests\Unit\Payments\Corrections;

use App\Modules\Payments\Corrections\Data\CorrectionRequestData;
use App\Modules\Payments\Corrections\Data\ReceiptGraph;
use App\Modules\Payments\Corrections\Math\CalculateCorrection;
use App\Modules\Payments\Corrections\Services\PrepareCorrectionPlan;
use App\Modules\Payments\Corrections\Sources\CorrectionChainProof;
use App\Modules\Payments\Corrections\Sources\CorrectionSourceProof;
use App\Support\Commands\CanonicalPayload;
use Brick\Math\BigInteger;

/** Pure fixtures only: deliberately does not pretend to execute the real M09 database proof. */
final class GraphFixture
{
    public array $rows;

    public PrepareCorrectionPlan $plans;

    public CorrectionChainProof $proof;

    private int $next = 100;

    private array $cash;

    public static function id(int $number): string
    {
        return sprintf('00000000-0000-4000-8000-%012d', $number);
    }

    public function __construct(string $kind = 'DEBT_COLLECTION')
    {
        $this->plans = new PrepareCorrectionPlan(new CalculateCorrection);
        $this->proof = new CorrectionChainProof(new CorrectionSourceProof($this->plans));
        $checkout = $kind === 'CHECKOUT';
        $this->rows = ['original' => ['id' => self::id(1), 'site_id' => self::id(2), 'kind' => $kind, 'sale_id' => $checkout ? self::id(3) : null,
            'sale_kind' => $checkout ? 'WHOLESALE' : 'NONE', 'customer_id' => self::id(4), 'account_id' => self::id(5),
            'shift_id' => self::id(6), 'period_id' => self::id(7), 'cash_session_id' => self::id(8), 'request_result_id' => self::id(9),
            'actor_id' => self::id(10), 'plan' => ['operation' => $kind, 'sale_kind' => $checkout ? 'WHOLESALE' : null, 'total_sale' => $checkout ? '70' : null,
                'amount_tendered' => '100', 'paid_at_checkout' => $checkout ? '70' : '0', 'debt_added_at_checkout' => '0',
                'debt_collection_amount' => $checkout ? '30' : '100', 'change_amount' => '0', 'retained_amount' => '100',
                'debt_before' => $checkout ? '930' : '1000', 'debt_after' => '900', 'payment_status_at_checkout' => $checkout ? 'PAID' : null],
            'components' => $checkout ? [['id' => self::id(11), 'kind' => 'CURRENT_SALE', 'amount' => '70'], ['id' => self::id(12), 'kind' => 'DEBT_COLLECTION', 'amount' => '30']]
                : [['id' => self::id(12), 'kind' => 'DEBT_COLLECTION', 'amount' => '100']]],
            'root' => null, 'corrections' => [], 'postings' => [], 'segments' => [], 'effects' => [], 'refundSources' => [], 'obligations' => [], 'entries' => [], 'requests' => [],
            'accounts' => [['id' => self::id(5), 'site_id' => self::id(2), 'customer_id' => self::id(4), 'initialization_status' => 'READY', 'balance' => '900', 'version' => 2, 'last_sequence' => '1'],
                ['id' => self::id(15), 'site_id' => self::id(2), 'customer_id' => self::id(14), 'initialization_status' => 'READY', 'balance' => '200', 'version' => 1, 'last_sequence' => '0']]];
        $this->cash = ['id' => self::id(8), 'site_id' => self::id(2), 'shift_id' => self::id(6), 'period_id' => self::id(7), 'state' => 'OPEN', 'posted_balance' => '1000', 'version' => 2, 'sequence' => '1'];
    }

    public function graph(): ReceiptGraph
    {
        return new ReceiptGraph(...$this->rows);
    }

    public function materialize(): void
    {
        $state = $this->proof->read($this->graph());
        $this->rows['segments'] = $state->body['segments'];
        $this->rows['root'] = ['id' => self::id(1), 'receipt_id' => self::id(1), 'site_id' => self::id(2), 'source_version' => 1,
            'latest_correction_id' => null, 'manifest_fingerprint' => $state->fingerprint, 'tip_status' => 'POSTED'];
    }

    public function request(string $kind = 'AMOUNT', array $changes = []): CorrectionRequestData
    {
        $state = $this->proof->read($this->graph());
        $common = ['schema' => 1, 'kind' => $kind, 'receipt_id' => self::id(1), 'expected_source_version' => $state->body['source_version'],
            'expected_shift_id' => $this->cash['shift_id'], 'selected_segment_id' => $state->body['receipt_kind'] === 'CHECKOUT' ? null : ($state->body['segments'][0]['id'] ?? null),
            'reason' => 'Đối chiếu chứng cứ thực thu', 'evidence_refs' => []];
        $facts = $kind === 'AMOUNT' ? ['amount_tendered' => '80', 'actual_historical_change' => '0', 'recipient_reference' => null]
            : ['correction_amount' => '40', 'correct_customer_id' => self::id(14)];

        return CorrectionRequestData::from([...$common, ...$facts, ...$changes]);
    }

    public function posting(CorrectionRequestData $request): array
    {
        $state = $this->proof->read($this->graph());

        return ['schema' => 1, 'actor_id' => self::id(20), 'site_id' => self::id(2), 'activation_epoch_id' => self::id(21),
            'source_fingerprint' => $state->fingerprint, 'request_hash' => (new CanonicalPayload)->hash($request->payload()),
            'original_cash_state' => $this->cash['id'] === self::id(8) ? 'OPEN' : 'CLOSED',
            'shift' => ['id' => $this->cash['shift_id'], 'period_id' => $this->cash['period_id'], 'status' => 'OPEN', 'mode' => 'STOCK_AND_CASH', 'version' => 1],
            'cash' => $this->cash, 'accounts' => array_map(fn (array $a): array => ['id' => $a['id'], 'site_id' => $a['site_id'], 'customer_id' => $a['customer_id'],
                'status' => $a['initialization_status'], 'balance' => $a['balance'], 'version' => $a['version'], 'sequence' => $a['last_sequence']], $this->rows['accounts'])];
    }

    public function closeOriginalCash(): void
    {
        $this->cash = [...$this->cash, 'id' => self::id(80), 'shift_id' => self::id(60), 'period_id' => self::id(70), 'posted_balance' => '0', 'version' => 1, 'sequence' => '0'];
    }

    public function post(CorrectionRequestData $request): string
    {
        if ($this->rows['root'] === null) {
            $this->materialize();
        }
        $before = $this->proof->read($this->graph());
        $posting = $this->posting($request);
        $plan = $this->plans->prepare($before, $request, $posting);
        $id = $this->fresh();
        $createId = $this->fresh();
        $approveId = $this->fresh();
        $source = ['id' => $id, 'root_id' => self::id(1), 'receipt_id' => self::id(1), 'site_id' => self::id(2), 'kind' => $request->values['kind'],
            'receipt_kind' => $before->body['receipt_kind'], 'sale_id' => $before->body['sale_id'], 'source_version' => $before->body['source_version'],
            'result_source_version' => $before->body['source_version'] + 1, 'previous_correction_id' => $before->body['latest_correction_id'], 'previous_status' => 'POSTED',
            'version' => 2, 'status' => 'POSTED', 'original_shift_id' => self::id(6), 'origin_period_id' => self::id(7), 'original_cash_session_id' => self::id(8),
            'expected_shift_id' => $request->values['expected_shift_id'], 'posting_shift_id' => $posting['shift']['id'], 'posting_period_id' => $posting['shift']['period_id'],
            'posting_cash_session_id' => $posting['cash']['id'], 'normalized_requested_changes' => $request->payload(), 'before_manifest' => $before->manifest(),
            'before_fingerprint' => $before->fingerprint, 'posting_manifest' => $posting, 'requested_by' => self::id(10), 'requested_at' => '2026-12-03 00:00:00.000000',
            'request_reason' => $request->values['reason'], 'evidence_refs' => $request->values['evidence_refs'], 'create_request_result_id' => $createId,
            'approved_by' => self::id(20), 'approved_at' => '2026-12-03 00:01:00.000000', 'approve_request_result_id' => $approveId,
            'rejected_by' => null, 'reject_request_result_id' => null, 'posted_at' => '2026-12-03 00:01:00.000000', 'preview_fingerprint' => str_repeat('a', 64),
            'sale_total' => $before->body['money']['sale_total'], 'cash_delta' => $plan['retained_delta'], 'cash_projection_applied' => false,
            'cash_effect_session_id' => null, 'cash_version_before' => null, 'cash_version_after' => null, 'projection_before' => null, 'projection_after' => null];
        foreach (['amount_tendered', 'change', 'retained', 'current_sale', 'debt_collection', 'refund', 'paid', 'credit'] as $key) {
            $source[$key.'_before'] = $before->body['money'][$key];
            $source[$key.'_after'] = $plan['money'][$key];
        }
        foreach (['retained', 'current_sale', 'debt_collection', 'refund'] as $key) {
            $source[$key.'_delta'] = (string) BigInteger::of($plan['money'][$key])->minus($before->body['money'][$key]);
        }
        if ($posting['cash']['id'] === self::id(8) && $plan['retained_delta'] !== '0') {
            $source = [...$source, 'cash_projection_applied' => true, 'cash_effect_session_id' => self::id(8), 'cash_version_before' => $this->cash['version'],
                'cash_version_after' => $this->cash['version'] + 1, 'projection_before' => $this->cash['posted_balance'],
                'projection_after' => (string) BigInteger::of($this->cash['posted_balance'])->plus($plan['retained_delta'])];
            $this->cash['posted_balance'] = $source['projection_after'];
            $this->cash['version']++;
        }
        $refundId = $plan['new_refund'] === null ? null : $this->fresh();
        $segments = [];
        foreach ($plan['groups'] as $index => $group) {
            $segment = [...$group, 'id' => $this->fresh(), 'root_id' => self::id(1), 'correction_id' => $id, 'receipt_id' => self::id(1), 'site_id' => self::id(2),
                'revision' => $source['result_source_version'], 'line_no' => $index + 1, 'origin_revision' => 1, 'receipt_component_id' => null, 'status' => 'POSTED'];
            if ($segment['kind'] === 'REFUND_PAYABLE' && $segment['correction_refund_source_id'] === null) {
                $segment['correction_refund_source_id'] = $refundId;
            }
            $segments[] = $segment;
        }
        foreach ($plan['effects'] as $index => $effect) {
            $effectId = $this->fresh();
            $entryId = $this->fresh();
            $scope = ['site_id' => self::id(2), 'posting_shift_id' => $source['posting_shift_id'], 'posting_period_id' => $source['posting_period_id']];
            $this->rows['effects'][] = [...$effect, ...$scope, 'id' => $effectId, 'root_id' => self::id(1), 'receipt_id' => self::id(1),
                'correction_id' => $id, 'line_no' => $index + 1, 'entry_id' => $entryId];
            $this->rows['entries'][] = [...$effect, 'id' => $entryId, 'site_id' => self::id(2), 'settlement_correction_id' => $id, 'settlement_correction_effect_id' => $effectId,
                'correction_effect_no' => $index + 1, 'source_type' => 'SETTLEMENT_CORRECTION', 'source_id' => $id, 'source_leg' => 'ACCOUNT_EFFECT:'.($index + 1),
                'entry_type' => 'CORRECTION', 'sequence' => $effect['sequence_after'], 'actor_id' => self::id(20), 'shift_id' => $source['posting_shift_id'],
                'business_period_id' => $source['posting_period_id'], 'opening_receivable_id' => null, 'receivable_adjustment_id' => null,
                'payment_receipt_id' => null, 'sale_settlement_snapshot_id' => null, 'reversal_of_id' => null];
            foreach ($this->rows['accounts'] as &$account) {
                if ($account['id'] === $effect['account_id']) {
                    $account = [...$account, 'balance' => $effect['balance_after'], 'version' => $effect['version_after'], 'last_sequence' => $effect['sequence_after']];
                }
            }
            unset($account);
        }
        if ($refundId !== null) {
            $refundSegment = array_values(array_filter($segments, fn (array $s): bool => $s['correction_refund_source_id'] === $refundId))[0];
            $beneficiary = array_intersect_key($plan['new_refund'], array_flip(['customer_id', 'recipient_reference', 'beneficiary_kind', 'beneficiary_key', 'amount']));
            $this->rows['refundSources'][] = [...$beneficiary, 'id' => $refundId, 'correction_id' => $id, 'root_id' => self::id(1), 'receipt_id' => self::id(1),
                'site_id' => self::id(2), 'segment_id' => $refundSegment['id'], 'segment_kind' => 'REFUND_PAYABLE'];
            $this->rows['obligations'][] = [...$beneficiary, 'id' => $this->fresh(), 'source_type' => 'CORRECTION', 'source_id' => $id,
                'correction_refund_source_id' => $refundId, 'site_id' => self::id(2), 'sale_id' => $source['sale_id'], 'receipt_kind' => $source['receipt_kind'],
                'approved_amount' => $beneficiary['amount'], 'paid_amount' => '0', 'remaining_amount' => $beneficiary['amount'], 'reserved_amount' => '0',
                'version' => 1, 'status' => 'APPROVED_PENDING_PAYOUT', 'approved_by' => self::id(20), 'approved_at' => $source['approved_at'], 'request_result_id' => $approveId];
        }
        $after = $this->proof->resultSnapshot($before, $source, $segments, $this->rows['refundSources'], $this->rows['obligations'], $plan);
        $source['after_manifest'] = $after->manifest();
        $this->rows['corrections'][] = $source;
        $this->rows['postings'][] = ['id' => $this->fresh(), 'correction_id' => $id, 'root_id' => self::id(1), 'receipt_id' => self::id(1), 'site_id' => self::id(2),
            'source_version' => $source['source_version'], 'result_source_version' => $source['result_source_version'], 'posted_at' => $source['posted_at'], 'correction_status' => 'POSTED'];
        $this->rows['segments'] = [...$this->rows['segments'], ...$segments];
        $this->rows['requests'][] = $this->claim($createId, $id, self::id(10), CorrectionSourceProof::CREATE);
        $this->rows['requests'][] = $this->claim($approveId, $id, self::id(20), CorrectionSourceProof::APPROVE);
        $this->rows['root'] = [...$this->rows['root'], 'source_version' => $source['result_source_version'], 'latest_correction_id' => $id, 'manifest_fingerprint' => $after->fingerprint];

        return $id;
    }

    public function pending(bool $rejected = false): string
    {
        $this->materialize();
        $state = $this->proof->read($this->graph());
        $request = $this->request();
        $id = $this->fresh();
        $createId = $this->fresh();
        $rejectId = $rejected ? $this->fresh() : null;
        $this->rows['corrections'][] = ['id' => $id, 'root_id' => self::id(1), 'receipt_id' => self::id(1), 'site_id' => self::id(2), 'kind' => 'AMOUNT',
            'receipt_kind' => 'DEBT_COLLECTION', 'sale_id' => null, 'source_version' => 1, 'previous_correction_id' => null, 'previous_status' => 'POSTED',
            'version' => $rejected ? 2 : 1, 'status' => $rejected ? 'REJECTED' : 'PENDING_APPROVAL', 'original_shift_id' => self::id(6), 'origin_period_id' => self::id(7),
            'original_cash_session_id' => self::id(8), 'expected_shift_id' => self::id(6), 'normalized_requested_changes' => $request->payload(),
            'before_manifest' => $state->manifest(), 'before_fingerprint' => $state->fingerprint, 'requested_by' => self::id(10), 'requested_at' => '2026-12-03 00:00:00.000000',
            'request_reason' => $request->values['reason'], 'evidence_refs' => [], 'create_request_result_id' => $createId, 'cash_projection_applied' => false,
            'rejected_by' => $rejected ? self::id(20) : null, 'rejected_at' => $rejected ? '2026-12-03 00:01:00.000000' : null,
            'rejection_reason' => $rejected ? 'Chứng cứ chưa phù hợp' : null, 'reject_request_result_id' => $rejectId];
        $this->rows['requests'][] = $this->claim($createId, $id, self::id(10), CorrectionSourceProof::CREATE);
        if ($rejectId !== null) {
            $this->rows['requests'][] = $this->claim($rejectId, $id, self::id(20), CorrectionSourceProof::REJECT);
        }

        return $id;
    }

    private function fresh(): string
    {
        return self::id($this->next++);
    }

    private function claim(string $id, string $sourceId, string $actorId, string $operation): array
    {
        $source = array_values(array_filter($this->rows['corrections'], fn (array $row): bool => $row['id'] === $sourceId))[0];
        [$status, $version, $decision] = match ($operation) {
            CorrectionSourceProof::CREATE => ['PENDING_APPROVAL', 1, null],
            CorrectionSourceProof::APPROVE => ['POSTED', 2, $source['approved_at']],
            CorrectionSourceProof::REJECT => ['REJECTED', 2, $source['rejected_at']],
        };
        $payload = ['document_id' => $sourceId, 'type' => 'SETTLEMENT_CORRECTION', 'correction_id' => $sourceId,
            'receipt_id' => $source['receipt_id'], 'site_id' => $source['site_id'], 'kind' => $source['kind'],
            'status' => $status, 'version' => $version, 'source_version' => $source['source_version'],
            'result_source_version' => $operation === CorrectionSourceProof::APPROVE ? $source['result_source_version'] : null,
            'requested_at' => str_replace(' ', 'T', $source['requested_at']).'Z',
            'decision_at' => $decision === null ? null : str_replace(' ', 'T', $decision).'Z'];

        return ['id' => $id, 'site_id' => self::id(2), 'actor_user_id' => $actorId, 'operation' => $operation,
            'posted_at' => '2026-12-03 00:01:00.000000', 'result_reference' => $sourceId, 'result_payload' => $payload, 'payload_hash' => str_repeat('a', 64)];
    }
}
