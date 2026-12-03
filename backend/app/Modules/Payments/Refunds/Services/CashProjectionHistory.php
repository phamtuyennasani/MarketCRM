<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Services;

use App\Modules\Payments\Corrections\Services\ReceiptCreationState;
use App\Modules\Payments\Corrections\Sources\CorrectionSourceProof;
use App\Modules\Payments\Refunds\Queries\RefundRows;
use App\Modules\Payments\Refunds\Support\RefundGuard as Guard;
use App\Support\Commands\CommandContext;
use Brick\Math\BigInteger;

/** Ledger prefix arithmetic has no dependency on live obligations, avoiding a cash/refund proof cycle. */
final class CashProjectionHistory
{
    public function __construct(private RefundRows $rows, private ReceiptCreationState $receipts) {}

    /** @return array{balance:string,version:int,sequence:string} */
    public function prefix(string $cashId, int $version, string $sequence, string $connection, bool $lock = false,
        ?CommandContext $context = null): array
    {
        Guard::version($version);
        $limit = Guard::sequence($sequence);
        $cash = $this->rows->row('cash_sessions', $cashId, $connection, $lock);
        $events = $this->rows->read('cash_events', $connection, ['cash_session_id' => $cashId], lock: $lock);
        usort($events, fn (array $a, array $b): int => BigInteger::of($a['sequence'])->compareTo($b['sequence']));
        $prefix = [];
        $total = BigInteger::zero();
        foreach ($events as $event) {
            if (Guard::sequence($event['sequence'])->isGreaterThan($limit)) {
                continue;
            }
            Guard::check($event['sequence'] === (string) (count($prefix) + 1) && $event['site_id'] === $cash['site_id']
                && $event['shift_id'] === $cash['shift_id'] && $event['business_period_id'] === $cash['business_period_id'], 'REFUND_CASH_PREFIX');
            Guard::check(is_string($event['signed_amount']) && preg_match('/\A(?:0|[1-9][0-9]{0,19}|-[1-9][0-9]{0,19})\z/D', $event['signed_amount']) === 1, 'REFUND_CASH_PREFIX');
            $prefix[] = $event;
            $total = $total->plus($event['signed_amount']);
        }
        Guard::check($prefix !== [] && $prefix[0]['event_type'] === 'OPENING' && $prefix[0]['id'] === $cash['opening_event_id']
            && $limit->isEqualTo(count($prefix)), 'REFUND_CASH_PREFIX');
        $corrections = $this->rows->query($this->rows->connection($connection)->table('settlement_corrections')
            ->where('cash_effect_session_id', $cashId)->where('cash_projection_applied', true)->where('cash_version_after', '<=', $version), $lock);
        $versions = [];
        foreach ($corrections as $correction) {
            Guard::check($correction['status'] === 'POSTED' && $correction['site_id'] === $cash['site_id']
                && $correction['cash_version_after'] === $correction['cash_version_before'] + 1
                && ! isset($versions[$correction['cash_version_after']]), 'REFUND_CASH_CORRECTION_PREFIX');
            $versions[$correction['cash_version_after']] = true;
            $this->receipt($correction['receipt_id'], $connection, $lock, $context);
            $captured = $correction['posting_manifest']['cash']['sequence'] ?? null;
            Guard::check(is_string($captured) && Guard::sequence($captured)->isLessThanOrEqualTo($limit), 'REFUND_CASH_CORRECTION_PREFIX');
            $balanceBefore = BigInteger::zero();
            $eventCount = 0;
            foreach ($prefix as $event) {
                if (BigInteger::of($event['sequence'])->isLessThanOrEqualTo($captured)) {
                    $balanceBefore = $balanceBefore->plus($event['signed_amount']);
                    $eventCount++;
                }
            }
            $priorCount = 0;
            foreach ($corrections as $prior) {
                if ($prior['cash_version_after'] <= $correction['cash_version_before']) {
                    $balanceBefore = $balanceBefore->plus($prior['cash_delta']);
                    $priorCount++;
                }
            }
            Guard::check(BigInteger::of($captured)->isEqualTo($eventCount) && $correction['cash_version_before'] === $eventCount + $priorCount
                && $balanceBefore->isEqualTo($correction['projection_before'])
                && $balanceBefore->plus($correction['cash_delta'])->isEqualTo($correction['projection_after']), 'REFUND_CASH_CORRECTION_PREFIX');
            $total = $total->plus($correction['cash_delta']);
        }
        Guard::check($version === count($prefix) + count($corrections) && ! $total->isNegative(), 'REFUND_CASH_PREFIX');

        return ['balance' => (string) $total, 'version' => $version, 'sequence' => $sequence];
    }

    private function receipt(string $receiptId, string $connection, bool $lock, ?CommandContext $context): void
    {
        $field = match ($context?->operation) {
            CorrectionSourceProof::CREATE => 'create_request_result_id',
            CorrectionSourceProof::APPROVE => 'approve_request_result_id',
            CorrectionSourceProof::REJECT => 'reject_request_result_id',
            default => null,
        };
        $pending = $field !== null
            ? $this->rows->read('request_results', $connection, ['operation' => $context->operation, 'request_key' => $context->requestKey], lock: $lock) : [];
        $sources = $pending === [] ? [] : $this->rows->read('settlement_corrections', $connection,
            [$field => $pending[0]['id'], 'receipt_id' => $receiptId], lock: $lock);
        if ($context !== null && $sources !== []) {
            $this->receipts->assertPosting($receiptId, $context, $connection);
        } else {
            $this->receipts->read($receiptId, $connection, $lock);
        }
    }
}
