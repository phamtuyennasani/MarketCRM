<?php

declare(strict_types=1);

namespace App\Modules\Payments\CashClose\Services;

use App\Models\CashCount;
use App\Modules\Payments\CashClose\Data\CashCloseInput;
use App\Modules\Payments\CashClose\Support\CashCloseGuard as Guard;
use App\Support\Commands\CanonicalPayload;
use App\Support\Commands\CommandContext;
use Brick\Math\BigInteger;

/** Origin/progression only. Target source uses are a separate reader, so cash funding has no proof cycle. */
final class CashHandoverOrigin
{
    public const LINE_FACTS = ['id', 'handover_id', 'site_id', 'source_cash_session_id', 'source_shift_id', 'source_period_id',
        'line_no', 'line_depth', 'parent_line_id', 'parent_line_depth', 'parent_destination_type', 'destination_type',
        'giver_id', 'recipient_id', 'custody_holder_id', 'amount_sent', 'created_by', 'create_request_result_id'];

    public function __construct(private CashCloseRows $rows, private CashCloseClaims $claims, private CashCountState $counts, private CanonicalPayload $canonical) {}

    /** @return array<string,mixed> */
    public function read(string $id, string $connection = 'mysql_report', bool $lock = false, ?CommandContext $context = null): array
    {
        $header = $this->rows->row('cash_handovers', $id, $connection, $lock);
        $countModel = CashCount::on($connection)->whereKey($header['source_cash_count_id'])->firstOrFail();
        $count = $this->counts->read($countModel, $connection, $lock);
        $source = $count['count'];
        Guard::check($source['status'] === 'POSTED' && $header['source_count_status'] === 'POSTED' && $header['site_id'] === $source['site_id']
            && $header['source_cash_session_id'] === $source['cash_session_id'] && $header['source_shift_id'] === $source['shift_id']
            && $header['source_period_id'] === $source['business_period_id'] && $header['counted_amount'] === $source['counted_amount'], 'CASH_HANDOVER_COUNT_ORIGIN');
        $lines = $this->rows->read('cash_handover_lines', $connection, ['handover_id' => $id], $lock);
        $receipts = $this->rows->read('cash_handover_receipts', $connection, ['handover_id' => $id], $lock);
        $resolutions = $this->rows->read('cash_handover_resolutions', $connection, ['handover_id' => $id], $lock);
        $draft = $this->header($header, $source, $connection, $lock, $context);
        if ($header['status'] === 'DRAFT') {
            Guard::check($lines === [] && $receipts === [] && $resolutions === [], 'CASH_HANDOVER_DRAFT_CHILDREN');

            return ['handover' => $header, 'count' => $count, 'lines' => [], 'receipts' => [], 'resolutions' => [], 'draft_lines' => $draft];
        }
        $indexed = [];
        $claimsById = [];
        foreach ($header['current_manifest']['history'] as $step) {
            $claimsById[$step['request_result_id']] = $step['claim'];
        }
        $transitions = [];
        $roots = [];
        foreach ($lines as $line) {
            Guard::check(! isset($indexed[$line['id']]) && $line['site_id'] === $header['site_id'] && $line['source_cash_session_id'] === $header['source_cash_session_id']
                && $line['source_shift_id'] === $header['source_shift_id'] && $line['source_period_id'] === $header['source_period_id']
                && $line['giver_id'] === $count['cash_session']['responsible_user_id'] && $line['custody_holder_id'] === $line['giver_id']
                && ($line['line_depth'] !== 0 || $line['created_by'] === $header['sent_by']), 'CASH_HANDOVER_LINE_SCOPE');
            $indexed[$line['id']] = $line;
            $transitions[$line['id']] = [];
            if ($line['line_depth'] === 0) {
                $roots[] = array_intersect_key($line, array_flip(self::LINE_FACTS));
                Guard::check($line['parent_line_id'] === null && $line['create_request_result_id'] === $header['send_request_result_id'], 'CASH_HANDOVER_ROOT');
                if ($line['destination_type'] === 'RETAINED') {
                    Guard::check($line['recipient_id'] === $line['giver_id'], 'CASH_HANDOVER_RETAINED_HOLDER');
                }
            }
        }
        usort($roots, fn (array $a, array $b): int => $a['line_no'] <=> $b['line_no']);
        Guard::check($this->same($roots, $header['sent_manifest']['lines']), 'CASH_HANDOVER_SENT_LINES_CHANGED');
        $total = BigInteger::zero();
        foreach ($roots as $index => $line) {
            Guard::check($line['line_no'] === $index + 1 && BigInteger::of($line['amount_sent'])->isPositive(), 'CASH_HANDOVER_ROOT_AMOUNT');
            $total = $total->plus($line['amount_sent']);
            Guard::check($draft[$index]['destination_type'] === $line['destination_type'] && $draft[$index]['recipient_id'] === $line['recipient_id']
                && $draft[$index]['amount'] === $line['amount_sent'], 'CASH_HANDOVER_ALLOCATION_INPUT');
        }
        Guard::check(count($draft) === count($roots) && (string) $total === $header['counted_amount'], 'CASH_HANDOVER_ALLOCATION_TOTAL');
        foreach ($lines as $line) {
            if ($line['line_depth'] === 0) {
                continue;
            }
            $parent = $indexed[$line['parent_line_id']] ?? null;
            Guard::check($line['line_depth'] === 1 && $parent !== null && $parent['line_depth'] === 0 && $parent['destination_type'] === 'RETAINED'
                && $line['parent_line_depth'] === 0 && $line['parent_destination_type'] === 'RETAINED' && $line['destination_type'] !== 'RETAINED', 'CASH_HANDOVER_CHILD_ORIGIN');
            $creation = $line['current_manifest']['creation'] ?? null;
            Guard::check(is_array($creation), 'CASH_HANDOVER_CHILD_CREATION');
            $claimsById[$line['create_request_result_id']] = $creation;
            $this->claims->verify($line['create_request_result_id'], $header['site_id'], $creation, $connection, $lock, $context);
            $data = CashCloseInput::line($creation['payload'], 'release');
            Guard::check($creation['operation'] === 'cash.handovers.release' && $data['handover_line_id'] === $line['parent_line_id']
                && $creation['actor_id'] === $line['giver_id'] && $data['amount'] === $line['amount_sent'] && $data['recipient_id'] === $line['recipient_id']
                && $data['destination_type'] === $line['destination_type'] && $creation['result']['document_id'] === $line['id']
                && $this->same($creation['result'], ['document_id' => $line['id'], 'site_id' => $header['site_id'], 'status' => 'SENT', 'version' => 1,
                    'handover_id' => $header['id'], 'handover_line_id' => $line['id'], 'source_fingerprint' => $this->canonical->hash(array_intersect_key($line, array_flip(self::LINE_FACTS)))]), 'CASH_HANDOVER_RELEASE_CLAIM');
            $transitions[$line['parent_line_id']][] = ['kind' => 'RELEASE', 'amount' => $line['amount_sent'], 'child_id' => $line['id'],
                'version_before' => $data['expected_version'], 'request_result_id' => $line['create_request_result_id']];
        }
        foreach ($receipts as $receipt) {
            $line = $indexed[$receipt['handover_line_id']] ?? null;
            Guard::check($line !== null && $line['destination_type'] !== 'RETAINED', 'CASH_HANDOVER_RECEIPT_LINE');
            $this->childScope($receipt, $line, $header);
            $manifest = $receipt['receipt_manifest'];
            $claim = $manifest['claim'];
            $claimsById[$receipt['request_result_id']] = $claim;
            $this->claims->verify($receipt['request_result_id'], $header['site_id'], $claim, $connection, $lock, $context);
            $data = CashCloseInput::line($claim['payload'], 'receive');
            Guard::check($claim['operation'] === 'cash.handovers.receive' && $claim['actor_id'] === $line['recipient_id']
                && $data['handover_line_id'] === $line['id'] && $data['actual_amount'] === $receipt['accepted_amount']
                && $data['evidence_note'] === $receipt['evidence_note'] && $data['same_keeper_recount'] === $receipt['same_keeper_recount']
                && $receipt['status'] === 'POSTED' && $receipt['version'] === 1 && $receipt['receiver_id'] === $line['recipient_id']
                && $receipt['confirmed_by'] === $receipt['receiver_id'] && $receipt['giver_id'] === $line['giver_id']
                && $receipt['destination_type'] === $line['destination_type'] && $claim['result']['document_id'] === $receipt['id']
                && $claim['result']['accepted_amount'] === $receipt['accepted_amount'] && $claim['result']['cash_source_id'] === $receipt['cash_source_id']
                && $this->same($claim['result'], ['document_id' => $receipt['id'], 'site_id' => $header['site_id'], 'status' => 'POSTED', 'version' => 1,
                    'handover_id' => $header['id'], 'handover_line_id' => $line['id'], 'accepted_amount' => $receipt['accepted_amount'],
                    'cash_source_id' => $receipt['cash_source_id'], 'source_fingerprint' => $this->canonical->hash($manifest['facts'])]), 'CASH_HANDOVER_RECEIPT_CLAIM');
            Guard::check($line['giver_id'] !== $line['recipient_id'] || ($line['destination_type'] === 'NEXT_SHIFT' && $receipt['same_keeper_recount']), 'CASH_HANDOVER_SELF_RECEIVE');
            if ($line['destination_type'] === 'NEXT_SHIFT') {
                $sourceRow = $this->rows->row('cash_sources', $receipt['cash_source_id'], $connection, $lock);
                Guard::check($sourceRow['source_kind'] === 'HANDOVER_RECEIPT' && $sourceRow['handover_receipt_id'] === $receipt['id']
                    && $sourceRow['handover_destination_type'] === 'NEXT_SHIFT' && $sourceRow['site_id'] === $header['site_id']
                    && $sourceRow['confirmed_amount'] === $receipt['accepted_amount'] && $sourceRow['receiver_id'] === $receipt['receiver_id']
                    && $sourceRow['giver_id'] === $receipt['giver_id'] && $sourceRow['confirmed_by'] === $receipt['confirmed_by']
                    && $sourceRow['confirmed_at'] === $receipt['confirmed_at'] && $sourceRow['request_result_id'] === $receipt['request_result_id']
                    && $sourceRow['status'] === 'CONFIRMED' && $sourceRow['version'] === 1
                    && $sourceRow['intended_shift_id'] === null && $sourceRow['intended_business_period_id'] === null, 'CASH_HANDOVER_SOURCE_BACKLINK');
            } else {
                Guard::check($receipt['cash_source_id'] === null, 'CASH_HANDOVER_MANAGER_NOT_SOURCE');
            }
            $transitions = $this->transition($transitions, $line, $data['expected_version'], 'RECEIVE', $receipt['accepted_amount'], $receipt['request_result_id'], $manifest['facts']);
        }
        foreach ($resolutions as $resolution) {
            $line = $indexed[$resolution['handover_line_id']] ?? null;
            Guard::check($line !== null, 'CASH_HANDOVER_RESOLUTION_LINE');
            $this->childScope($resolution, $line, $header);
            $manifest = $resolution['resolution_manifest'];
            $claim = $manifest['claim'];
            $claimsById[$resolution['request_result_id']] = $claim;
            $decision = $resolution['resolution_kind'] === 'RESPONSIBILITY_DECISION';
            Guard::check($decision || $resolution['resolution_kind'] === 'DISPUTE_ACK', 'CASH_HANDOVER_RESOLUTION_KIND');
            $verb = $decision ? 'resolve' : 'dispute';
            $this->claims->verify($resolution['request_result_id'], $header['site_id'], $claim, $connection, $lock, $context);
            $data = CashCloseInput::line($claim['payload'], $verb);
            Guard::check($claim['operation'] === 'cash.handovers.'.$verb && $data['handover_line_id'] === $line['id']
                && $data['amount'] === $resolution['amount'] && $data['reason'] === $resolution['reason'] && $data['evidence_note'] === $resolution['evidence_note']
                && $claim['actor_id'] === $resolution['actor_id'] && $resolution['version'] === 1
                && $resolution['responsible_user_id'] === ($decision ? $data['responsible_user_id'] : $line['giver_id'])
                && ($decision || ($claim['actor_id'] === $line['recipient_id'] && $line['destination_type'] !== 'RETAINED'))
                && $this->same($claim['result'], ['document_id' => $resolution['id'], 'site_id' => $header['site_id'],
                    'status' => $decision ? 'RESOLVED_WITH_DISCREPANCY' : 'DISPUTED', 'version' => 1, 'handover_id' => $header['id'],
                    'handover_line_id' => $line['id'], 'source_fingerprint' => $this->canonical->hash($manifest['facts'])]), 'CASH_HANDOVER_RESOLUTION_CLAIM');
            $transitions = $this->transition($transitions, $line, $data['expected_version'], $decision ? 'RESOLVE' : 'ACK', $resolution['amount'], $resolution['request_result_id'], $manifest['facts']);
        }
        foreach ($indexed as $line) {
            $this->progression($line, $transitions[$line['id']], $claimsById);
        }

        return ['handover' => $header, 'count' => $count, 'lines' => $lines, 'receipts' => $receipts, 'resolutions' => $resolutions, 'draft_lines' => $draft];
    }

    /** @param array<string,mixed> $header
     * @param  array<string,mixed>  $count
     * @return list<array<string,mixed>>
     */
    private function header(array $header, array $count, string $connection, bool $lock, ?CommandContext $context): array
    {
        $history = $header['current_manifest']['history'] ?? null;
        Guard::check(is_array($history) && array_is_list($history) && count($history) === $header['version'], 'CASH_HANDOVER_HEADER_HISTORY');
        $draft = [];
        $status = 'DRAFT';
        foreach ($history as $index => $step) {
            $claim = $step['claim'];
            $verb = substr($claim['operation'], strlen('cash.handovers.'));
            $data = CashCloseInput::handover($claim['payload'], $verb);
            $this->claims->verify($step['request_result_id'], $header['site_id'], $claim, $connection, $lock, $context);
            Guard::check($claim['operation'] === 'cash.handovers.'.$verb && $status === 'DRAFT', 'CASH_HANDOVER_HEADER_STATE');
            if ($index === 0) {
                Guard::check($verb === 'create' && $data['cash_count_id'] === $count['id'] && $data['expected_version'] === $count['version']
                    && $claim['actor_id'] === $header['created_by'] && $step['request_result_id'] === $header['create_request_result_id'], 'CASH_HANDOVER_CREATE');
            } else {
                Guard::check(in_array($verb, ['save', 'send'], true) && $data['handover_id'] === $header['id'] && $data['expected_version'] === $index, 'CASH_HANDOVER_HEADER_VERSION');
                $draft = $data['lines'];
                if ($verb === 'send') {
                    $status = 'SENT';
                    Guard::check($step['request_result_id'] === $header['send_request_result_id'] && $claim['actor_id'] === $header['sent_by']
                        && $header['sent_manifest']['sent_version'] === $index + 1 && $header['sent_manifest']['count_fingerprint'] === $count['cutoff_fingerprint']
                        && $header['sent_fingerprint'] === $this->canonical->hash($header['sent_manifest']), 'CASH_HANDOVER_SEND');
                }
            }
            Guard::check($this->same($claim['result'], CashCloseClaims::result(['id' => $header['id'], 'status' => $status, 'version' => $index + 1, 'site_id' => $header['site_id']])), 'CASH_HANDOVER_HEADER_RESULT');
        }
        Guard::check($header['status'] === $status && $header['current_request_result_id'] === $history[count($history) - 1]['request_result_id']
            && $this->same($draft, $header['current_manifest']['draft_lines']), 'CASH_HANDOVER_HEADER_CURRENT');

        return $draft;
    }

    /** @param array<string,list<array<string,mixed>>> $transitions
     * @param  array<string,mixed>  $line
     * @param  array<string,mixed>  $facts
     * @return array<string,list<array<string,mixed>>>
     */
    private function transition(array $transitions, array $line, int $version, string $kind, string $amount, string $requestId, array $facts): array
    {
        Guard::check(($facts['line_version_before'] ?? null) === $version, 'CASH_HANDOVER_PROGRESS_FACTS');
        $transitions[$line['id']][] = ['kind' => $kind, 'amount' => $amount, 'version_before' => $version, 'request_result_id' => $requestId];
        if ($line['parent_line_id'] !== null) {
            Guard::check(is_int($facts['parent_version_before'] ?? null), 'CASH_HANDOVER_PARENT_VERSION');
            $transitions[$line['parent_line_id']][] = ['kind' => $kind, 'amount' => $amount, 'child_id' => $line['id'],
                'version_before' => $facts['parent_version_before'], 'request_result_id' => $requestId];
        } else {
            Guard::check(($facts['parent_version_before'] ?? null) === null, 'CASH_HANDOVER_PARENT_VERSION');
        }

        return $transitions;
    }

    /** @param array<string,mixed> $line
     * @param  list<array<string,mixed>>  $steps
     * @param  array<string,array<string,mixed>>  $claimsById
     */
    private function progression(array $line, array $steps, array $claimsById): void
    {
        usort($steps, fn (array $a, array $b): int => $a['version_before'] <=> $b['version_before']);
        $accepted = BigInteger::zero();
        $documented = BigInteger::zero();
        $outstanding = BigInteger::of($line['amount_sent']);
        $reserved = [];
        $disputed = false;
        $lastClaim = $line['create_request_result_id'];
        foreach ($steps as $index => $step) {
            Guard::check($step['version_before'] === $index + 1, 'CASH_HANDOVER_PROGRESS_VERSION');
            $amount = BigInteger::of($step['amount']);
            $pending = BigInteger::sum('0', ...array_values($reserved));
            if ($step['kind'] === 'RELEASE') {
                Guard::check($line['destination_type'] === 'RETAINED' && $amount->isPositive() && ! isset($reserved[$step['child_id']])
                    && $amount->isLessThanOrEqualTo($outstanding->minus($pending)), 'CASH_HANDOVER_RETAINED_CAP');
                $reserved[$step['child_id']] = (string) $amount;
            } else {
                Guard::check($amount->isLessThanOrEqualTo($outstanding) && ($step['kind'] === 'ACK' || $amount->isPositive()), 'CASH_HANDOVER_RECEIPT_CAP');
                if (isset($step['child_id'])) {
                    Guard::check(isset($reserved[$step['child_id']]) && $amount->isLessThanOrEqualTo($reserved[$step['child_id']]), 'CASH_HANDOVER_CHILD_CAP');
                } elseif ($line['destination_type'] === 'RETAINED') {
                    Guard::check($amount->isLessThanOrEqualTo($outstanding->minus($pending)), 'CASH_HANDOVER_RETAINED_CAP');
                }
                if ($step['kind'] === 'ACK') {
                    $disputed = true;
                } else {
                    if ($step['kind'] === 'RECEIVE') {
                        $accepted = $accepted->plus($amount);
                    } else {
                        $documented = $documented->plus($amount);
                    }
                    $outstanding = $outstanding->minus($amount);
                    if (isset($step['child_id'])) {
                        $reserved[$step['child_id']] = (string) BigInteger::of($reserved[$step['child_id']])->minus($amount);
                    }
                }
            }
            $lastClaim = $step['request_result_id'];
        }
        $status = self::status((string) $accepted, (string) $documented, (string) $outstanding, $line['destination_type'], $disputed);
        Guard::check($line['version'] === count($steps) + 1 && $line['accepted_amount'] === (string) $accepted && $line['documented_amount'] === (string) $documented
            && $line['outstanding_amount'] === (string) $outstanding && $line['status'] === $status && $line['current_request_result_id'] === $lastClaim
            && $this->same($line['current_manifest'], ['creation' => $claimsById[$line['create_request_result_id']], 'claim' => $claimsById[$lastClaim]]), 'CASH_HANDOVER_PROJECTION');
    }

    public static function status(string $accepted, string $documented, string $outstanding, string $destination, bool $disputed): string
    {
        if ($outstanding === '0') {
            return $documented === '0' ? 'ACCEPTED' : 'RESOLVED_WITH_DISCREPANCY';
        }
        if ($disputed) {
            return 'DISPUTED';
        }
        if ($accepted !== '0' || $documented !== '0') {
            return 'PARTIALLY_ACCEPTED';
        }

        return $destination === 'RETAINED' ? 'RETAINED' : 'SENT';
    }

    /** @param array<string,mixed> $child
     * @param  array<string,mixed>  $line
     * @param  array<string,mixed>  $header
     */
    private function childScope(array $child, array $line, array $header): void
    {
        Guard::check($child['site_id'] === $header['site_id'] && $child['handover_id'] === $header['id'] && $child['handover_line_id'] === $line['id']
            && $child['source_cash_session_id'] === $header['source_cash_session_id'] && $child['source_shift_id'] === $header['source_shift_id']
            && $child['source_period_id'] === $header['source_period_id'], 'CASH_HANDOVER_CHILD_SCOPE');
    }

    private function same(mixed $left, mixed $right): bool
    {
        return is_array($left) && is_array($right) && $this->canonical->hash($left) === $this->canonical->hash($right);
    }
}
