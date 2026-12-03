<?php

declare(strict_types=1);

namespace App\Modules\Payments\Corrections\Sources;

use App\Modules\Payments\Corrections\Data\CorrectionRequestData;
use App\Modules\Payments\Corrections\Data\CurrentCorrectionClaim;
use App\Modules\Payments\Corrections\Data\EffectiveReceiptSnapshot;
use App\Modules\Payments\Corrections\Data\ReceiptGraph;
use App\Modules\Payments\Corrections\Support\CorrectionGuard as Guard;
use App\Support\Commands\CanonicalPayload;
use Brick\Math\BigInteger;

/** Verifies a complete historical graph. No persistence or client-supplied proof flag. */
final class CorrectionChainProof
{
    private const array SEGMENT_FIELDS = ['id', 'root_id', 'correction_id', 'receipt_id', 'site_id', 'revision', 'line_no',
        'parent_segment_id', 'parent_revision', 'origin_segment_id', 'origin_revision', 'receipt_component_id', 'kind', 'amount',
        'customer_id', 'account_id', 'beneficiary_kind', 'beneficiary_key', 'recipient_reference', 'correction_refund_source_id', 'status'];

    private const array REFUND_FIELDS = ['id', 'correction_id', 'root_id', 'receipt_id', 'site_id', 'segment_id', 'segment_kind',
        'customer_id', 'recipient_reference', 'beneficiary_kind', 'beneficiary_key', 'amount'];

    private const array OBLIGATION_FIELDS = ['id', 'source_type', 'source_id', 'correction_refund_source_id', 'site_id', 'sale_id',
        'receipt_kind', 'customer_id', 'recipient_reference', 'beneficiary_kind', 'beneficiary_key', 'approved_amount', 'paid_amount',
        'remaining_amount', 'reserved_amount', 'version', 'status', 'approved_by', 'approved_at', 'request_result_id'];

    public function __construct(private CorrectionSourceProof $sources) {}

    public function read(ReceiptGraph $graph): EffectiveReceiptSnapshot
    {
        return $this->verify($graph);
    }

    /** Select history only after proving the complete current committed chain. */
    public function readAtVersion(ReceiptGraph $graph, int $sourceVersion): EffectiveReceiptSnapshot
    {
        Guard::version($sourceVersion);

        return $this->verify($graph, sourceVersion: $sourceVersion);
    }

    public function assertPosting(ReceiptGraph $graph, CurrentCorrectionClaim $current): EffectiveReceiptSnapshot
    {
        $field = match ($current->row['operation']) {
            CorrectionSourceProof::CREATE => 'create_request_result_id',
            CorrectionSourceProof::APPROVE => 'approve_request_result_id',
            CorrectionSourceProof::REJECT => 'reject_request_result_id',
            default => throw new \LogicException('Unexpected internal correction operation.'),
        };
        $statuses = [CorrectionSourceProof::CREATE => 'PENDING_APPROVAL', CorrectionSourceProof::APPROVE => 'POSTED', CorrectionSourceProof::REJECT => 'REJECTED'];
        $sources = array_values(array_filter($graph->corrections, fn (array $s): bool => ($s[$field] ?? null) === $current->row['id']));
        Guard::check(count($sources) === 1 && $sources[0]['site_id'] === $current->row['site_id']
            && $sources[0]['status'] === $statuses[$current->row['operation']], 'CORRECTION_CURRENT_SOURCE');

        return $this->verify($graph, $current);
    }

    /** Recover only the verified prior graph of this transaction's one current staged approval. */
    public function beforePosting(ReceiptGraph $graph, CurrentCorrectionClaim $current, string $correctionId): EffectiveReceiptSnapshot
    {
        $sources = Guard::indexed($graph->corrections);
        $source = $sources[$correctionId] ?? null;
        Guard::check($source !== null && $source['status'] === 'POSTING' && ($source['posted_at'] ?? null) === null
            && $current->row['operation'] === CorrectionSourceProof::APPROVE && $current->row['id'] === ($source['approve_request_result_id'] ?? null)
            && $current->row['actor_user_id'] === ($source['approved_by'] ?? null) && $current->row['site_id'] === $source['site_id'], 'CORRECTION_STAGED_SOURCE');
        $this->identity($source, $graph->original);
        Guard::check(array_filter($graph->postings, fn (array $p): bool => $p['correction_id'] === $correctionId) === [], 'CORRECTION_STAGED_MARKER');
        $refundIds = array_column(array_filter($graph->refundSources, fn (array $r): bool => $r['correction_id'] === $correctionId), 'id');
        $prior = new ReceiptGraph($graph->original, $graph->root,
            array_values(array_filter($graph->corrections, fn (array $r): bool => $r['id'] !== $correctionId)), $graph->postings,
            array_values(array_filter($graph->segments, fn (array $r): bool => $r['correction_id'] !== $correctionId)),
            array_values(array_filter($graph->effects, fn (array $r): bool => $r['correction_id'] !== $correctionId)),
            array_values(array_filter($graph->refundSources, fn (array $r): bool => $r['correction_id'] !== $correctionId)),
            array_values(array_filter($graph->obligations, fn (array $r): bool => $r['source_id'] !== $correctionId && ! in_array($r['correction_refund_source_id'], $refundIds, true))),
            array_values(array_filter($graph->entries, fn (array $r): bool => ($r['settlement_correction_id'] ?? null) !== $correctionId && ($r['source_id'] ?? null) !== $correctionId)),
            $graph->requests, $graph->accounts);
        $state = $this->read($prior);
        Guard::check($source['source_version'] === $state->body['source_version'] && $source['result_source_version'] === $source['source_version'] + 1,
            'CORRECTION_CHAIN_CONTINUITY');
        $this->before($source, $state);

        return $state;
    }

    private function verify(ReceiptGraph $graph, ?CurrentCorrectionClaim $current = null, ?int $sourceVersion = null): EffectiveReceiptSnapshot
    {
        foreach ([$graph->corrections, $graph->postings, $graph->segments, $graph->effects, $graph->refundSources,
            $graph->obligations, $graph->entries, $graph->requests, $graph->accounts] as $rows) {
            Guard::indexed($rows);
        }
        $state = $this->original($graph->original);
        if ($graph->root === null) {
            Guard::check($graph->corrections === [] && $graph->postings === [] && $graph->segments === [] && $graph->effects === []
                && $graph->refundSources === [] && $graph->obligations === [] && $graph->entries === [], 'CORRECTION_ROOT_MISSING');
            Guard::check($sourceVersion === null || $sourceVersion === 1, 'CORRECTION_HISTORY_VERSION');

            return $state;
        }
        $root = $graph->root;
        Guard::check($root['id'] === $state->body['root_id'] && $root['receipt_id'] === $state->body['receipt_id']
            && $root['site_id'] === $state->body['site_id'] && ($root['tip_status'] ?? null) === 'POSTED', 'CORRECTION_ROOT_SCOPE');
        Guard::version($root['source_version'] ?? null);
        $anchors = $this->revision($graph->segments, 1);
        Guard::check(Guard::same($anchors, $state->body['segments']), 'CORRECTION_ANCHOR_PROOF');
        $sources = Guard::indexed($graph->corrections);
        foreach ([$graph->postings, $graph->effects, $graph->refundSources] as $rows) {
            foreach ($rows as $row) {
                Guard::check(isset($sources[$row['correction_id'] ?? '']), 'CORRECTION_ORPHAN_SOURCE');
            }
        }
        foreach ($graph->segments as $row) {
            Guard::check($row['root_id'] === $root['id'] && $row['receipt_id'] === $root['receipt_id'] && $row['site_id'] === $root['site_id']
                && ($row['status'] ?? null) === 'POSTED' && ($row['origin_revision'] ?? null) === 1, 'CORRECTION_SEGMENT_SCOPE');
            if ($row['revision'] !== 1) {
                Guard::check(isset($sources[$row['correction_id'] ?? '']) && $sources[$row['correction_id']]['status'] === 'POSTED'
                    && $sources[$row['correction_id']]['result_source_version'] === $row['revision'], 'CORRECTION_ORPHAN_SEGMENT');
            }
        }
        $posted = array_values(array_filter($graph->corrections, fn (array $s): bool => $s['status'] === 'POSTED'));
        usort($posted, fn (array $a, array $b): int => $a['source_version'] <=> $b['source_version']);
        $history = [1 => $state];
        $allSegments = Guard::indexed($graph->segments);
        foreach ($posted as $source) {
            $this->identity($source, $graph->original);
            Guard::check($source['source_version'] === $state->body['source_version'] && $source['result_source_version'] === $source['source_version'] + 1
                && $source['previous_correction_id'] === $state->body['latest_correction_id'], 'CORRECTION_CHAIN_CONTINUITY');
            $this->before($source, $state);
            $markers = array_values(array_filter($graph->postings, fn (array $p): bool => $p['correction_id'] === $source['id']));
            Guard::check(count($markers) === 1, 'CORRECTION_POSTING_MARKER');
            $marker = $markers[0];
            foreach (['root_id', 'receipt_id', 'site_id', 'source_version', 'result_source_version', 'posted_at'] as $field) {
                Guard::check(($marker[$field] ?? null) === $source[$field], 'CORRECTION_POSTING_SCOPE');
            }
            Guard::check(($marker['correction_status'] ?? null) === 'POSTED' && $source['posted_at'] !== null
                && $source['approved_at'] !== null && Guard::uuid($source['approved_by'] ?? null)
                && ($source['rejected_by'] ?? null) === null && ($source['reject_request_result_id'] ?? null) === null, 'CORRECTION_POSTED_STATE');
            $plan = $this->sources->posted($source, $state, $graph, $current);
            $segments = $this->revision($graph->segments, $source['result_source_version']);
            Guard::check(count($segments) === count($plan['groups']), 'CORRECTION_SEGMENT_COMPLETENESS');
            $activeParents = Guard::indexed($state->body['segments']);
            foreach ($segments as $index => $segment) {
                $expected = $plan['groups'][$index];
                foreach ($expected as $field => $value) {
                    if ($field === 'correction_refund_source_id' && $value === null && $segment['kind'] === 'REFUND_PAYABLE') {
                        continue; // New refund ID is generated by the writer; exact typed backlink is proved below.
                    }
                    Guard::check(($segment[$field] ?? null) === $value, 'CORRECTION_SEGMENT_PLAN');
                }
                Guard::check($segment['line_no'] === $index + 1 && $segment['correction_id'] === $source['id']
                    && $segment['receipt_component_id'] === null, 'CORRECTION_SEGMENT_IDENTITY');
                $parent = $allSegments[$segment['parent_segment_id'] ?? ''] ?? null;
                Guard::check($parent !== null && $parent['revision'] === $segment['parent_revision'] && $parent['revision'] < $segment['revision']
                    && $parent['origin_segment_id'] === $segment['origin_segment_id'], 'CORRECTION_PARENT_PROOF');
                if (! isset($activeParents[$parent['id']])) {
                    $zero = $state->body['zero_context'];
                    Guard::check($plan['wake'] && $source['kind'] === 'AMOUNT' && $state->body['money']['retained'] === '0'
                        && BigInteger::of($plan['money']['retained'])->isPositive() && is_array($zero)
                        && $parent['id'] === $zero['ancestor_segment_id'] && $parent['revision'] === $zero['ancestor_revision']
                        && $parent['origin_segment_id'] === $zero['origin_segment_id'] && $parent['beneficiary_kind'] === $zero['beneficiary_kind']
                        && $parent['beneficiary_key'] === $zero['beneficiary_key'], 'CORRECTION_HISTORICAL_PARENT_FORBIDDEN');
                }
                $this->beneficiary($segment, $state->body);
            }
            $refunds = array_values(array_filter($graph->refundSources, fn (array $r): bool => $sources[$r['correction_id']]['result_source_version'] <= $source['result_source_version']));
            $refundIds = array_column($refunds, 'id');
            $obligations = array_values(array_filter($graph->obligations, fn (array $o): bool => in_array($o['correction_refund_source_id'] ?? '', $refundIds, true)));
            $this->refundLinks($segments, $refunds, $obligations, $allSegments);
            $state = $this->resultSnapshot($state, $source, $segments, $refunds, $obligations, $plan);
            Guard::check(Guard::same($source['after_manifest'] ?? [], $state->manifest()), 'CORRECTION_AFTER_MANIFEST');
            $history[$state->body['source_version']] = $state;
        }
        foreach ($graph->corrections as $source) {
            $this->identity($source, $graph->original);
            Guard::check(in_array($source['status'], ['PENDING_APPROVAL', 'POSTED', 'REJECTED'], true), 'CORRECTION_UNCOMMITTED_SOURCE');
            $before = $history[$source['source_version']] ?? null;
            Guard::check($before !== null, 'CORRECTION_REQUEST_SOURCE_VERSION');
            $this->before($source, $before);
            if ($source['status'] !== 'POSTED') {
                $this->unposted($source, $graph, $current);
            }
        }
        $postedIds = array_column($posted, 'id');
        foreach ($graph->postings as $row) {
            Guard::check(in_array($row['correction_id'], $postedIds, true), 'CORRECTION_UNPOSTED_MARKER');
        }
        foreach ($graph->obligations as $obligation) {
            Guard::check(in_array($obligation['source_id'] ?? '', $postedIds, true), 'CORRECTION_ORPHAN_OBLIGATION');
        }
        foreach ($graph->entries as $entry) {
            Guard::check(in_array($entry['settlement_correction_id'] ?? '', $postedIds, true), 'CORRECTION_ORPHAN_ENTRY');
        }
        Guard::check($root['source_version'] === $state->body['source_version'] && $root['latest_correction_id'] === $state->body['latest_correction_id']
            && $root['manifest_fingerprint'] === $state->fingerprint, 'CORRECTION_ROOT_TIP');

        $selected = $sourceVersion === null ? $state : ($history[$sourceVersion] ?? null);
        Guard::check($selected !== null, 'CORRECTION_HISTORY_VERSION');

        return new EffectiveReceiptSnapshot($selected->body, true);
    }

    /** Writer helper before finalization. Final graph proof must still be run after marker/tip writes. */
    /**
     * @param  array<string,mixed>  $source
     * @param  array<array-key,array<string,mixed>>  $segments
     * @param  array<array-key,array<string,mixed>>  $refunds
     * @param  array<array-key,array<string,mixed>>  $obligations
     * @param  array<string,mixed>  $plan
     */
    public function resultSnapshot(EffectiveReceiptSnapshot $before, array $source, array $segments, array $refunds, array $obligations, array $plan): EffectiveReceiptSnapshot
    {
        usort($segments, fn (array $a, array $b): int => $a['line_no'] <=> $b['line_no']);
        usort($refunds, fn (array $a, array $b): int => strcmp($a['id'], $b['id']));
        usort($obligations, fn (array $a, array $b): int => strcmp($a['id'], $b['id']));
        $body = [...$before->body, 'source_version' => $source['result_source_version'], 'latest_correction_id' => $source['id'],
            'money' => $plan['money'], 'segments' => array_map(fn (array $s): array => $this->project($s, self::SEGMENT_FIELDS), $segments),
            'refunds' => array_map(fn (array $r): array => $this->project($r, self::REFUND_FIELDS), $refunds),
            'obligations' => array_map(fn (array $r): array => $this->project($r, self::OBLIGATION_FIELDS), $obligations), 'zero_context' => $plan['zero_context']];
        $this->totals($body);

        return new EffectiveReceiptSnapshot($body, true);
    }

    /**
     * @param  array<string,mixed>  $original
     */
    private function original(array $original): EffectiveReceiptSnapshot
    {
        foreach (['id', 'site_id', 'shift_id', 'period_id', 'cash_session_id', 'request_result_id', 'actor_id'] as $field) {
            Guard::check(Guard::uuid($original[$field] ?? null), 'CORRECTION_ORIGINAL_SCOPE');
        }
        Guard::check(in_array($original['kind'] ?? null, ['CHECKOUT', 'DEBT_COLLECTION'], true), 'CORRECTION_ORIGINAL_KIND');
        $plan = $original['plan'];
        Guard::check(($plan['operation'] ?? null) === $original['kind'], 'CORRECTION_ORIGINAL_PLAN');
        $segments = [];
        $parts = $original['components'];
        usort($parts, fn (array $a, array $b): int => strcmp($a['kind'], $b['kind']));
        Guard::indexed($parts);
        $kinds = [];
        foreach ($parts as $index => $part) {
            Guard::check(in_array($part['kind'], ['CURRENT_SALE', 'DEBT_COLLECTION'], true) && ! in_array($part['kind'], $kinds, true)
                && Guard::money($part['amount'])->isPositive(), 'CORRECTION_ORIGINAL_COMPONENT');
            $kinds[] = $part['kind'];
            $segments[] = ['id' => $part['id'], 'root_id' => $original['id'], 'correction_id' => null, 'receipt_id' => $original['id'],
                'site_id' => $original['site_id'], 'revision' => 1, 'line_no' => $index + 1, 'parent_segment_id' => null, 'parent_revision' => null,
                'origin_segment_id' => $part['id'], 'origin_revision' => 1, 'receipt_component_id' => $part['id'], 'kind' => $part['kind'], 'amount' => $part['amount'],
                'customer_id' => $original['customer_id'], 'account_id' => $part['kind'] === 'DEBT_COLLECTION' ? $original['account_id'] : null,
                'beneficiary_kind' => $original['customer_id'] === null ? 'ANONYMOUS' : 'CUSTOMER',
                'beneficiary_key' => $original['customer_id'] ?? 'ANONYMOUS', 'recipient_reference' => null, 'correction_refund_source_id' => null, 'status' => 'POSTED'];
        }
        $body = ['schema' => 1, 'root_id' => $original['id'], 'receipt_id' => $original['id'], 'site_id' => $original['site_id'],
            'receipt_kind' => $original['kind'], 'sale_id' => $original['sale_id'], 'sale_kind' => $original['sale_kind'],
            'original_customer_id' => $original['customer_id'], 'original_account_id' => $original['account_id'],
            'original_shift_id' => $original['shift_id'], 'origin_period_id' => $original['period_id'], 'original_cash_session_id' => $original['cash_session_id'],
            'original_fingerprint' => (new CanonicalPayload)->hash($original), 'source_version' => 1, 'latest_correction_id' => null,
            'money' => ['amount_tendered' => $plan['amount_tendered'], 'change' => $plan['change_amount'], 'retained' => $plan['retained_amount'],
                'current_sale' => $plan['paid_at_checkout'], 'debt_collection' => $plan['debt_collection_amount'], 'refund' => '0',
                'paid' => $plan['paid_at_checkout'], 'credit' => $plan['debt_added_at_checkout'], 'sale_total' => $plan['total_sale']],
            'segments' => $segments, 'refunds' => [], 'obligations' => [], 'zero_context' => null];
        foreach ($segments as $segment) {
            $this->beneficiary($segment, $body);
        }
        $this->totals($body);
        Guard::check(Guard::money($body['money']['retained'])->isPositive(), 'CORRECTION_ORIGINAL_ZERO');

        return new EffectiveReceiptSnapshot($body);
    }

    /**
     * @param  array<string,mixed>  $source
     * @param  array<string,mixed>  $original
     */
    private function identity(array $source, array $original): void
    {
        Guard::check(Guard::uuid($source['id'] ?? null) && $source['root_id'] === $original['id'] && $source['receipt_id'] === $original['id']
            && $source['site_id'] === $original['site_id'] && $source['receipt_kind'] === $original['kind'] && $source['sale_id'] === $original['sale_id']
            && $source['original_shift_id'] === $original['shift_id'] && $source['origin_period_id'] === $original['period_id']
            && $source['original_cash_session_id'] === $original['cash_session_id'] && ($source['previous_status'] ?? null) === 'POSTED'
            && Guard::uuid($source['requested_by'] ?? null) && $source['requested_at'] !== null, 'CORRECTION_SOURCE_SCOPE');
        Guard::version($source['version'] ?? null);
        Guard::check($source['version'] === (in_array($source['status'] ?? null, ['POSTED', 'REJECTED'], true) ? 2 : 1), 'CORRECTION_WORKFLOW_VERSION');
        Guard::version($source['source_version'] ?? null);
        Guard::check($source['source_version'] < 4294967295, 'CORRECTION_SOURCE_VERSION_EXHAUSTED');
    }

    /**
     * @param  array<string,mixed>  $source
     */
    private function before(array $source, EffectiveReceiptSnapshot $state): void
    {
        Guard::check($source['before_fingerprint'] === $state->fingerprint && Guard::same($source['before_manifest'] ?? [], $state->manifest())
            && $source['previous_correction_id'] === $state->body['latest_correction_id'], 'CORRECTION_BEFORE_MANIFEST');
        $request = CorrectionRequestData::from($source['normalized_requested_changes']);
        Guard::check($request->values['receipt_id'] === $source['receipt_id'] && $request->values['kind'] === $source['kind']
            && $request->values['expected_source_version'] === $source['source_version'] && $request->values['expected_shift_id'] === $source['expected_shift_id']
            && $request->values['reason'] === $source['request_reason'] && Guard::same($request->values['evidence_refs'], $source['evidence_refs']), 'CORRECTION_REQUEST_IDENTITY');
    }

    /**
     * @param  array<string,mixed>  $source
     */
    private function unposted(array $source, ReceiptGraph $graph, ?CurrentCorrectionClaim $current): void
    {
        $requests = Guard::indexed($graph->requests);
        $this->sources->claim($source, $requests, 'create_request_result_id', CorrectionSourceProof::CREATE, $source['requested_by'], $current);
        foreach (['result_source_version', 'posting_shift_id', 'posting_period_id', 'posting_cash_session_id', 'posting_manifest', 'after_manifest',
            'approved_by', 'approved_at', 'approve_request_result_id', 'preview_fingerprint', 'posted_at', 'cash_effect_session_id', 'cash_delta',
            'cash_version_before', 'cash_version_after', 'projection_before', 'projection_after', 'sale_total',
            'retained_delta', 'current_sale_delta', 'debt_collection_delta', 'refund_delta'] as $field) {
            Guard::check(($source[$field] ?? null) === null, 'CORRECTION_UNPOSTED_FINANCIAL_FIELDS');
        }
        foreach (['amount_tendered', 'change', 'retained', 'current_sale', 'debt_collection', 'refund', 'paid', 'credit'] as $field) {
            Guard::check(($source[$field.'_before'] ?? null) === null && ($source[$field.'_after'] ?? null) === null, 'CORRECTION_UNPOSTED_MONEY');
        }
        Guard::check(($source['cash_projection_applied'] ?? false) === false, 'CORRECTION_UNPOSTED_CASH');
        foreach ([$graph->effects, $graph->postings, $graph->refundSources] as $rows) {
            Guard::check(array_filter($rows, fn (array $r): bool => $r['correction_id'] === $source['id']) === [], 'CORRECTION_UNPOSTED_CHILDREN');
        }
        if ($source['status'] === 'REJECTED') {
            Guard::check(Guard::uuid($source['rejected_by'] ?? null) && ($source['rejected_at'] ?? null) !== null
                && is_string($source['rejection_reason'] ?? null) && trim($source['rejection_reason']) !== '', 'CORRECTION_REJECTED_STATE');
            $this->sources->claim($source, $requests, 'reject_request_result_id', CorrectionSourceProof::REJECT, $source['rejected_by'], $current);
        } else {
            Guard::check(($source['rejected_by'] ?? null) === null && ($source['rejected_at'] ?? null) === null
                && ($source['rejection_reason'] ?? null) === null && ($source['reject_request_result_id'] ?? null) === null, 'CORRECTION_PENDING_STATE');
        }
    }

    /**
     * @param  array<string,mixed>  $segment
     * @param  array<string,mixed>  $body
     */
    private function beneficiary(array $segment, array $body): void
    {
        Guard::check(Guard::money($segment['amount'])->isPositive(), 'CORRECTION_ZERO_SEGMENT');
        $kind = $segment['beneficiary_kind'];
        if ($kind === 'CUSTOMER') {
            Guard::check(Guard::uuid($segment['customer_id']) && $segment['beneficiary_key'] === $segment['customer_id']
                && $segment['recipient_reference'] === null, 'CORRECTION_BENEFICIARY_CUSTOMER');
        } elseif ($kind === 'REFERENCE') {
            Guard::check($segment['customer_id'] === null && is_string($segment['recipient_reference']) && trim($segment['recipient_reference']) !== ''
                && mb_strlen($segment['recipient_reference']) <= 191 && $segment['beneficiary_key'] === $segment['recipient_reference'], 'CORRECTION_BENEFICIARY_REFERENCE');
        } else {
            Guard::check($kind === 'ANONYMOUS' && $segment['kind'] === 'CURRENT_SALE' && $segment['customer_id'] === null
                && $segment['recipient_reference'] === null && $segment['beneficiary_key'] === 'ANONYMOUS', 'CORRECTION_BENEFICIARY_ANONYMOUS');
        }
        if ($segment['kind'] === 'DEBT_COLLECTION') {
            Guard::check($kind === 'CUSTOMER' && Guard::uuid($segment['account_id']), 'CORRECTION_DEBT_BENEFICIARY');
        } else {
            Guard::check($segment['account_id'] === null, 'CORRECTION_NONDEBT_ACCOUNT');
        }
        if ($segment['kind'] === 'CURRENT_SALE') {
            Guard::check($body['receipt_kind'] === 'CHECKOUT' && $segment['customer_id'] === $body['original_customer_id']
                && $segment['correction_refund_source_id'] === null, 'CORRECTION_CURRENT_SALE_IDENTITY');
        } else {
            Guard::check(in_array($segment['kind'], ['DEBT_COLLECTION', 'REFUND_PAYABLE'], true), 'CORRECTION_COMPONENT_KIND');
        }
    }

    /**
     * @param  array<string,mixed>  $body
     */
    private function totals(array $body): void
    {
        $money = $body['money'];
        foreach ($money as $field => $amount) {
            if ($field !== 'sale_total' || $amount !== null) {
                Guard::money($amount);
            }
        }
        Guard::check(BigInteger::of($money['change'])->plus($money['retained'])->isEqualTo($money['amount_tendered'])
            && BigInteger::of($money['current_sale'])->plus($money['debt_collection'])->plus($money['refund'])->isEqualTo($money['retained'])
            && $money['paid'] === $money['current_sale'], 'CORRECTION_TOTAL_EQUATION');
        $totals = ['CURRENT_SALE' => BigInteger::zero(), 'DEBT_COLLECTION' => BigInteger::zero(), 'REFUND_PAYABLE' => BigInteger::zero()];
        foreach ($body['segments'] as $segment) {
            Guard::check(isset($totals[$segment['kind']]), 'CORRECTION_COMPONENT_KIND');
            $totals[$segment['kind']] = $totals[$segment['kind']]->plus(Guard::money($segment['amount']));
        }
        Guard::check((string) $totals['CURRENT_SALE'] === $money['current_sale'] && (string) $totals['DEBT_COLLECTION'] === $money['debt_collection']
            && (string) $totals['REFUND_PAYABLE'] === $money['refund'], 'CORRECTION_SEGMENT_TOTAL');
        if ($body['receipt_kind'] === 'CHECKOUT') {
            Guard::check($money['sale_total'] !== null && BigInteger::of($money['paid'])->plus($money['credit'])->isEqualTo($money['sale_total']), 'CORRECTION_SALE_EQUATION');
        } else {
            Guard::check($money['sale_total'] === null && $money['paid'] === '0' && $money['credit'] === '0', 'CORRECTION_STANDALONE_EQUATION');
        }
        Guard::check(($money['retained'] === '0') === ($body['segments'] === [])
            && ($money['retained'] !== '0' || is_array($body['zero_context'])), 'CORRECTION_ZERO_STATE');
    }

    /**
     * @param  array<array-key,array<string,mixed>>  $segments
     * @param  array<array-key,array<string,mixed>>  $refunds
     * @param  array<array-key,array<string,mixed>>  $obligations
     * @param  array<string,mixed>  $allSegments
     */
    private function refundLinks(array $segments, array $refunds, array $obligations, array $allSegments): void
    {
        $sources = Guard::indexed($refunds);
        Guard::check(count($refunds) === count($obligations), 'CORRECTION_OBLIGATION_COMPLETENESS');
        foreach ($refunds as $refund) {
            $original = $allSegments[$refund['segment_id']] ?? [];
            Guard::check(($refund['segment_kind'] ?? null) === 'REFUND_PAYABLE' && ($original['kind'] ?? null) === 'REFUND_PAYABLE'
                && ($original['correction_id'] ?? null) === $refund['correction_id'] && ($original['correction_refund_source_id'] ?? null) === $refund['id'], 'CORRECTION_REFUND_ORIGIN');
            $linked = array_values(array_filter($obligations, fn (array $o): bool => $o['correction_refund_source_id'] === $refund['id']));
            Guard::check(count($linked) === 1, 'CORRECTION_REFUND_OBLIGATION');
        }
        $activeIds = [];
        foreach ($segments as $segment) {
            if ($segment['kind'] !== 'REFUND_PAYABLE') {
                Guard::check($segment['correction_refund_source_id'] === null, 'CORRECTION_NONREFUND_LINK');

                continue;
            }
            $refund = $sources[$segment['correction_refund_source_id'] ?? ''] ?? null;
            Guard::check($refund !== null && ! in_array($refund['id'], $activeIds, true), 'CORRECTION_REFUND_SEGMENT_DUPLICATE');
            $activeIds[] = $refund['id'];
            foreach (['root_id', 'receipt_id', 'site_id', 'amount', 'customer_id', 'recipient_reference', 'beneficiary_kind', 'beneficiary_key'] as $field) {
                Guard::check($segment[$field] === $refund[$field], 'CORRECTION_REFUND_SEGMENT_FACTS');
            }
        }
        Guard::check(count($activeIds) === count($refunds), 'CORRECTION_REFUND_LOST');
    }

    /**
     * @param  array<array-key,array<string,mixed>>  $segments
     * @return list<array<string,mixed>>
     */
    private function revision(array $segments, int $revision): array
    {
        $rows = array_values(array_filter($segments, fn (array $s): bool => ($s['revision'] ?? null) === $revision));
        usort($rows, fn (array $a, array $b): int => $a['line_no'] <=> $b['line_no']);

        return array_map(fn (array $s): array => $this->project($s, self::SEGMENT_FIELDS), $rows);
    }

    /**
     * @param  array<string,mixed>  $row
     * @param  list<string>  $keys
     * @return array<string,mixed>
     */
    private function project(array $row, array $keys): array
    {
        $projected = [];
        foreach ($keys as $key) {
            Guard::check(array_key_exists($key, $row), 'CORRECTION_SOURCE_FIELD_MISSING');
            $projected[$key] = $row[$key];
        }

        return $projected;
    }
}
