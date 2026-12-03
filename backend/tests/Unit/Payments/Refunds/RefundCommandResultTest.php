<?php

declare(strict_types=1);

namespace Tests\Unit\Payments\Refunds;

use App\Modules\Payments\Refunds\Data\RefundCommandResult as Results;
use App\Support\Commands\CanonicalPayload;
use App\Support\Errors\DomainError;
use PHPUnit\Framework\TestCase;

final class RefundCommandResultTest extends TestCase
{
    public function test_registration_historical_result_stays_pending_one_after_approval(): void
    {
        $pending = ['id' => self::id(1), 'site_id' => self::id(9), 'code' => 'RF-001', 'source_kind' => 'RETURN', 'source_id' => self::id(2), 'status' => 'PENDING_REVIEW', 'version' => 1];
        $approved = [...$pending, 'status' => 'APPROVED_PENDING_PAYOUT', 'version' => 2, 'cash_balance' => '900000'];
        $expected = ['schema' => 1, 'operation' => Results::REGISTER, 'document_id' => self::id(1), 'document_type' => 'RETURN_FINANCIAL_RESOLUTION', 'site_id' => self::id(9), 'code' => 'RF-001',
            'source_kind' => 'RETURN', 'source_id' => self::id(2), 'status' => 'PENDING_REVIEW', 'version' => 1];
        $this->assertSame($expected, Results::fromSourceFacts($pending, Results::REGISTER));
        $this->assertSame($expected, Results::fromSourceFacts($approved, Results::REGISTER));
        $this->assertArrayNotHasKey('cash_balance', $expected);
    }

    public function test_approval_result_has_exact_immutable_split_and_backlinks(): void
    {
        $row = ['id' => self::id(1), 'site_id' => self::id(9), 'code' => 'RF-001', 'source_kind' => 'VOID', 'source_id' => self::id(2), 'status' => 'APPROVED_PENDING_PAYOUT', 'version' => 2,
            'return_value' => '100000', 'refund_amount' => '60000', 'debt_cancel_amount' => '40000', 'refund_obligation_id' => self::id(3), 'debt_entry_id' => self::id(4), 'account_balance' => '900000'];
        $result = Results::fromSourceFacts($row, Results::APPROVE);
        $this->assertSame(['schema', 'operation', 'document_id', 'document_type', 'site_id', 'code', 'source_kind', 'source_id', 'status', 'version', 'refund_amount', 'debt_cancel_amount', 'refund_obligation_id', 'debt_entry_id'], array_keys($result));
        $this->assertSame('60000', $result['refund_amount']);
        $this->assertSame('40000', $result['debt_cancel_amount']);
        $this->assertArrayNotHasKey('account_balance', $result);
        $cOnly = [...$row, 'status' => 'SETTLED', 'refund_amount' => '0', 'debt_cancel_amount' => '100000', 'refund_obligation_id' => null];
        $this->assertSame('SETTLED', Results::fromSourceFacts($cOnly, Results::APPROVE)['status']);
        $zero = [...$cOnly, 'return_value' => '0', 'debt_cancel_amount' => '0', 'debt_entry_id' => null];
        $this->assertNull(Results::fromSourceFacts($zero, Results::APPROVE)['debt_entry_id']);
    }

    public function test_intent_create_result_is_not_rewritten_by_post_or_cancel(): void
    {
        $row = ['id' => self::id(1), 'site_id' => self::id(9), 'code' => 'RI-001', 'obligation_id' => self::id(2), 'cash_session_id' => self::id(3), 'amount' => '100000', 'status' => 'PENDING_CONFIRMATION', 'version' => 1];
        $first = Results::fromSourceFacts($row, Results::CREATE_INTENT);
        foreach (['POSTED', 'CANCELLED'] as $status) {
            $this->assertSame($first, Results::fromSourceFacts([...$row, 'status' => $status, 'version' => 2], Results::CREATE_INTENT));
        }
        $this->assertSame('PENDING_CONFIRMATION', $first['status']);
        $this->assertSame(1, $first['version']);
        $cancel = Results::fromSourceFacts([...$row, 'status' => 'CANCELLED', 'version' => 2], Results::CANCEL);
        $this->assertSame('CANCELLED', $cancel['status']);
        $this->assertSame(2, $cancel['version']);
    }

    public function test_payout_result_is_minimal_actual_amount_and_exact_event(): void
    {
        $row = ['id' => self::id(1), 'site_id' => self::id(9), 'code' => 'RP-001', 'obligation_id' => self::id(2), 'payout_intent_id' => self::id(3), 'status' => 'POSTED', 'amount' => '60000',
            'intent_amount' => '100000', 'cash_event_id' => self::id(4), 'cash_balance_after' => '440000'];
        $result = Results::fromSourceFacts($row, Results::POST);
        $this->assertSame(['schema' => 1, 'operation' => Results::POST, 'document_id' => self::id(1), 'document_type' => 'REFUND_PAYOUT', 'site_id' => self::id(9), 'code' => 'RP-001',
            'obligation_id' => self::id(2), 'payout_intent_id' => self::id(3), 'status' => 'POSTED', 'amount' => '60000', 'cash_event_id' => self::id(4)], $result);
        $tampered = [...$result, 'cash_balance_after' => '440000'];
        $this->assertNotSame((new CanonicalPayload)->hash($result), (new CanonicalPayload)->hash($tampered));
    }

    public function test_pending_source_cannot_be_a_posted_payout_result(): void
    {
        $this->expectException(DomainError::class);
        Results::fromSourceFacts(['id' => self::id(1), 'site_id' => self::id(9), 'code' => 'RP-001', 'obligation_id' => self::id(2), 'amount' => '1', 'status' => 'POSTING',
            'payout_intent_id' => self::id(3), 'cash_event_id' => null], Results::POST);
    }

    private static function id(int $number): string
    {
        return sprintf('10000000-0000-4000-8000-%012d', $number);
    }
}
