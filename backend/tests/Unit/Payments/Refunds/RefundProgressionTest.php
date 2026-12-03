<?php

declare(strict_types=1);

namespace Tests\Unit\Payments\Refunds;

use App\Modules\Payments\Refunds\Data\CurrentRefundClaim;
use App\Modules\Payments\Refunds\Data\PayoutIntentData;
use App\Modules\Payments\Refunds\Data\RefundCommandResult as Results;
use App\Modules\Payments\Refunds\Data\RefundProgressionGraph;
use App\Modules\Payments\Refunds\Data\RefundTerminalPayload;
use App\Modules\Payments\Refunds\Sources\ObligationCreationFacts;
use App\Modules\Payments\Refunds\Sources\RefundClaimProof;
use App\Modules\Payments\Refunds\Sources\RefundProgressionProof;
use App\Support\Commands\CanonicalPayload;
use App\Support\Commands\CommandContext;
use App\Support\Errors\DomainError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RefundProgressionTest extends TestCase
{
    #[DataProvider('validStates')]
    public function test_literal_progression_preserves_creation_and_proves_current_totals(string $state, array $expected): void
    {
        $graph = $this->graph($state);
        $creation = (new ObligationCreationFacts)->project($graph->obligation);
        $snapshot = $this->proof()->read($graph, $creation);
        foreach ($expected as $field => $value) {
            $this->assertSame($value, $snapshot->current[$field]);
        }
        $this->assertSame('0', $snapshot->creation['paid_amount']);
        $this->assertSame('250000', $snapshot->creation['remaining_amount']);
        $this->assertSame(1, $snapshot->creation['version']);
    }

    public static function validStates(): iterable
    {
        yield 'creation' => ['EMPTY', ['paid_amount' => '0', 'remaining_amount' => '250000', 'reserved_amount' => '0', 'available_amount' => '250000', 'version' => 1, 'pending_count' => 0]];
        yield 'pending holds full intent' => ['PENDING', ['paid_amount' => '0', 'remaining_amount' => '250000', 'reserved_amount' => '200000', 'available_amount' => '50000', 'version' => 2, 'pending_count' => 1]];
        yield 'partial handover releases undelivered remainder' => ['PARTIAL', ['paid_amount' => '120000', 'remaining_amount' => '130000', 'reserved_amount' => '0', 'available_amount' => '130000', 'version' => 3, 'pending_count' => 0]];
        yield 'cancel restores available without payment' => ['CANCELLED', ['paid_amount' => '0', 'remaining_amount' => '250000', 'reserved_amount' => '0', 'available_amount' => '250000', 'version' => 3, 'pending_count' => 0]];
    }

    public function test_pending_claim_is_allowed_only_for_the_actual_new_source_and_ordinary_read_rejects_it(): void
    {
        $graph = $this->graph('PENDING');
        $pending = [...$graph->requests[0], 'posted_at' => null, 'result_reference' => null, 'result_payload' => null];
        $graph = new RefundProgressionGraph($graph->obligation, $graph->intents, [], [], [$pending], $graph->lockIds);
        $claim = CurrentRefundClaim::fromRow($pending, new CommandContext(self::id(7), Results::CREATE_INTENT, $pending['request_key'], self::id(3)));
        $creation = (new ObligationCreationFacts)->project($graph->obligation);
        $this->assertSame(2, $this->proof()->assertPosting($graph, $creation, $claim)->current['version']);
        $this->expectException(DomainError::class);
        $this->proof()->read($graph, $creation);
    }

    public function test_same_terminal_new_key_alias_does_not_advance_financial_fingerprint(): void
    {
        $graph = $this->graph('PARTIAL');
        $creation = (new ObligationCreationFacts)->project($graph->obligation);
        $before = $this->proof()->read($graph, $creation);
        $alias = [...$graph->requests[1], 'id' => self::id(50), 'request_key' => self::id(51)];
        $withAlias = new RefundProgressionGraph($graph->obligation, $graph->intents, $graph->payouts, $graph->cashEvents, [...$graph->requests, $alias], $graph->lockIds);
        $this->assertSame($before->fingerprint, $this->proof()->read($withAlias, $creation)->fingerprint);
        $alias['actor_user_id'] = self::id(55);
        $this->expectException(DomainError::class);
        $this->proof()->read(new RefundProgressionGraph($graph->obligation, $graph->intents, $graph->payouts, $graph->cashEvents, [...$graph->requests, $alias], $graph->lockIds), $creation);
    }

    #[DataProvider('tampering')]
    public function test_corrupt_transition_or_cash_leg_fails_closed(string $bucket, string $field, mixed $value): void
    {
        $graph = $this->graph('PARTIAL');
        $creation = (new ObligationCreationFacts)->project($graph->obligation);
        $parts = ['obligation' => $graph->obligation, 'intents' => $graph->intents, 'payouts' => $graph->payouts,
            'events' => $graph->cashEvents, 'requests' => $graph->requests];
        if ($bucket === 'obligation') {
            $parts[$bucket][$field] = $value;
        } else {
            $parts[$bucket][0][$field] = $value;
        }
        $this->expectException(DomainError::class);
        $this->proof()->read(new RefundProgressionGraph($parts['obligation'], $parts['intents'], $parts['payouts'], $parts['events'], $parts['requests'], $graph->lockIds), $creation);
    }

    public static function tampering(): iterable
    {
        yield 'paid projection' => ['obligation', 'paid_amount', '120001'];
        yield 'reservation projection' => ['obligation', 'reserved_amount', '1'];
        yield 'version gap' => ['obligation', 'version', 4];
        yield 'intent wrong beneficiary' => ['intents', 'beneficiary_key', self::id(99)];
        yield 'created reserve mismatch' => ['intents', 'created_reserved_after', '200001'];
        yield 'created version gap' => ['intents', 'created_obligation_version_after', 3];
        yield 'terminal reserve mismatch' => ['intents', 'finalized_reserved_after', '1'];
        yield 'terminal actor impersonation' => ['intents', 'finalized_by', self::id(99)];
        yield 'payout belongs other intent' => ['payouts', 'payout_intent_id', self::id(99)];
        yield 'partial remainder missing' => ['payouts', 'remainder_not_delivered', false];
        yield 'partial reason missing' => ['payouts', 'remainder_reason', null];
        yield 'actual amount excess' => ['payouts', 'amount', '200001'];
        yield 'cash sign wrong' => ['payouts', 'cash_signed_amount', '120000'];
        yield 'cash balance wrong' => ['payouts', 'cash_balance_after', '380001'];
        yield 'cash version missing increment' => ['payouts', 'cash_version_after', 2];
        yield 'cash sequence gap' => ['payouts', 'cash_sequence_after', '4'];
        yield 'paid before forged' => ['payouts', 'paid_before', '1'];
        yield 'paid after forged' => ['payouts', 'paid_after', '120001'];
        yield 'cash event wrong source' => ['events', 'source_id', self::id(99)];
        yield 'cash event wrong typed reference' => ['events', 'refund_payout_id', self::id(99)];
        yield 'cash event another actor' => ['events', 'actor_id', self::id(99)];
        yield 'cash event extra payment source' => ['events', 'payment_receipt_id', self::id(99)];
        yield 'create command hash wrong' => ['requests', 'payload_hash', str_repeat('a', 64)];
        yield 'create command result wrong historical status' => ['requests', 'result_payload', ['document_id' => self::id(20)]];
    }

    private function proof(): RefundProgressionProof
    {
        return new RefundProgressionProof(new RefundClaimProof, new ObligationCreationFacts);
    }

    private function graph(string $state): RefundProgressionGraph
    {
        $obligation = ['id' => self::id(1), 'source_type' => 'CORRECTION', 'source_id' => self::id(2), 'settlement_correction_id' => self::id(2),
            'return_financial_resolution_id' => null, 'correction_refund_source_id' => self::id(4), 'site_id' => self::id(3), 'sale_id' => self::id(5),
            'receipt_kind' => 'CHECKOUT', 'customer_id' => self::id(6), 'recipient_reference' => null, 'beneficiary_kind' => 'CUSTOMER', 'beneficiary_key' => self::id(6),
            'approved_amount' => '250000', 'paid_amount' => '0', 'remaining_amount' => '250000', 'reserved_amount' => '0', 'version' => 1,
            'status' => 'APPROVED_PENDING_PAYOUT', 'approved_by' => self::id(7), 'approved_at' => '2026-12-03 00:00:00.123456', 'request_result_id' => self::id(9)];
        $ids = ['site_id' => self::id(3), 'obligation_ids' => [self::id(1)]];
        if ($state === 'EMPTY') {
            return new RefundProgressionGraph($obligation, [], [], [], [], $ids);
        }
        $intent = ['id' => self::id(20), 'code' => 'RPI-20', 'obligation_id' => self::id(1), 'site_id' => self::id(3), 'cash_session_id' => self::id(21),
            'shift_id' => self::id(22), 'business_period_id' => self::id(23), 'cashier_id' => self::id(7), 'created_by' => self::id(7), 'create_request_result_id' => self::id(24),
            'beneficiary_kind' => 'CUSTOMER', 'beneficiary_key' => self::id(6), 'recipient_reference' => null, 'delivery_reference' => 'Handover 20',
            'amount' => '200000', 'created_reserved_before' => '0', 'created_reserved_after' => '200000', 'created_obligation_version_before' => 1,
            'created_obligation_version_after' => 2, 'status' => 'PENDING_CONFIRMATION', 'version' => 1, 'created_at' => '2026-12-03 01:00:00.123456',
            ...array_fill_keys(['payout_id', 'cancelled_by', 'finalized_by', 'finalize_request_result_id', 'finalized_at', 'finalized_obligation_version_before',
                'finalized_obligation_version_after', 'finalized_reserved_before', 'finalized_reserved_after', 'confirmed_not_delivered', 'finalization_reason'], null)];
        $payload = PayoutIntentData::from(['schema' => 1, 'obligation_id' => self::id(1), 'expected_version' => 1, 'expected_shift_id' => self::id(22),
            'amount' => '200000', 'method' => 'CASH', 'delivery_reference' => 'Handover 20'])->payload();
        $requests = [$this->claim(self::id(24), Results::CREATE_INTENT, $intent, $payload)];
        if ($state === 'PENDING') {
            return new RefundProgressionGraph([...$obligation, 'reserved_amount' => '200000', 'version' => 2], [$intent], [], [], $requests, $ids);
        }
        $intent = [...$intent, 'status' => $state === 'CANCELLED' ? 'CANCELLED' : 'POSTED', 'version' => 2, 'finalized_by' => self::id(7),
            'finalize_request_result_id' => self::id(25), 'finalized_at' => '2026-12-03 02:00:00.123456', 'finalized_obligation_version_before' => 2,
            'finalized_obligation_version_after' => 3, 'finalized_reserved_before' => '200000', 'finalized_reserved_after' => '0'];
        if ($state === 'CANCELLED') {
            $intent = [...$intent, 'cancelled_by' => self::id(7), 'confirmed_not_delivered' => true, 'finalization_reason' => 'Chưa giao tiền'];
            $requests[] = $this->claim(self::id(25), Results::CANCEL, $intent, RefundTerminalPayload::fromSourceFacts($intent, Results::CANCEL));

            return new RefundProgressionGraph([...$obligation, 'version' => 3], [$intent], [], [], $requests, $ids);
        }
        $intent['payout_id'] = self::id(30);
        $payout = ['id' => self::id(30), 'code' => 'RP-30', 'payout_intent_id' => self::id(20), 'obligation_id' => self::id(1), 'site_id' => self::id(3),
            'cash_session_id' => self::id(21), 'shift_id' => self::id(22), 'business_period_id' => self::id(23), 'cashier_id' => self::id(7), 'request_result_id' => self::id(25),
            'status' => 'POSTED', 'method' => 'CASH', 'cash_event_type' => 'REFUND_PAYOUT', 'cash_event_id' => self::id(31),
            'beneficiary_kind' => 'CUSTOMER', 'beneficiary_key' => self::id(6), 'recipient_reference' => null, 'delivery_reference' => 'Handover 20',
            'intent_amount' => '200000', 'amount' => '120000', 'cash_signed_amount' => '-120000', 'paid_before' => '0', 'paid_after' => '120000',
            'remaining_before' => '250000', 'remaining_after' => '130000', 'reserved_before' => '200000', 'reserved_after' => '0',
            'obligation_version_before' => 2, 'obligation_version_after' => 3, 'cash_balance_before' => '500000', 'cash_balance_after' => '380000',
            'cash_version_before' => 2, 'cash_version_after' => 3, 'cash_sequence_before' => '2', 'cash_sequence_after' => '3',
            'remainder_not_delivered' => true, 'remainder_reason' => 'Đã xác nhận 80000 chưa giao', 'paid_at' => '2026-12-03 02:00:00.123456', 'posted_at' => '2026-12-03 02:00:00.123456'];
        $event = ['id' => self::id(31), 'refund_payout_id' => self::id(30), 'source_type' => 'REFUND_PAYOUT', 'source_id' => self::id(30), 'event_type' => 'REFUND_PAYOUT',
            'signed_amount' => '-120000', 'sequence' => '3', 'actor_id' => self::id(7), 'cash_source_use_id' => null, 'payment_receipt_id' => null,
            'cash_session_id' => self::id(21), 'site_id' => self::id(3), 'shift_id' => self::id(22), 'business_period_id' => self::id(23), 'posted_at' => '2026-12-03 02:00:00.654321'];
        $requests[] = $this->claim(self::id(25), Results::POST, $payout, RefundTerminalPayload::fromSourceFacts($payout, Results::POST));

        return new RefundProgressionGraph([...$obligation, 'paid_amount' => '120000', 'remaining_amount' => '130000', 'version' => 3, 'status' => 'PARTIALLY_PAID'],
            [$intent], [$payout], [$event], $requests, $ids);
    }

    private function claim(string $id, string $operation, array $source, array $payload): array
    {
        return ['id' => $id, 'operation' => $operation, 'actor_user_id' => self::id(7), 'site_id' => self::id(3), 'request_key' => $id,
            'payload_hash' => (new CanonicalPayload)->hash(['site_id' => self::id(3), 'payload' => $payload]), 'posted_at' => '2026-12-03 02:00:00.999999', 'result_reference' => $source['id'],
            'result_payload' => Results::fromSourceFacts($source, $operation)];
    }

    private static function id(int $number): string
    {
        return sprintf('10000000-0000-4000-8000-%012d', $number);
    }
}
