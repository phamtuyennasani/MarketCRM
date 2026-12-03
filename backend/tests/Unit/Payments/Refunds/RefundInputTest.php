<?php

declare(strict_types=1);

namespace Tests\Unit\Payments\Refunds;

use App\Modules\Payments\Refunds\Data\PayoutCancellationData;
use App\Modules\Payments\Refunds\Data\PayoutConfirmationData;
use App\Modules\Payments\Refunds\Data\PayoutIntentData;
use App\Modules\Payments\Refunds\Data\RefundInput;
use App\Modules\Payments\Refunds\Data\ReturnApprovalData;
use App\Modules\Payments\Refunds\Data\ReturnRegistrationData;
use App\Support\Errors\DomainError;
use Illuminate\Container\Container;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

final class RefundInputTest extends TestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_normalizes_only_narratives_and_evidence_order_without_coercing_factual_money_or_version(): void
    {
        $input = self::approval();
        $input['reason'] = '  Đối chiếu phiếu gốc  ';
        $input['evidence_receipt_ids'] = [self::id(4), self::id(3)];
        $data = ReturnApprovalData::from($input)->payload();
        self::assertSame('Đối chiếu phiếu gốc', $data['reason']);
        self::assertSame([self::id(3), self::id(4)], $data['evidence_receipt_ids']);
        self::assertSame('60000', $data['refund_amount']);
        self::assertSame(1, $data['expected_version']);
        self::assertNull($data['opening_receivable_id']);
        self::assertNull($data['legacy_sale_unpaid_cap']);
        self::assertFalse(Container::getInstance()->bound('db'));
    }

    #[DataProvider('invalidApproval')]
    public function test_approval_rejects_noncanonical_or_unsupported_transport(string $field, mixed $value): void
    {
        $input = self::approval();
        $input[$field] = $value;
        $this->expectException(DomainError::class);
        $this->expectExceptionMessage('Dữ liệu xử lý');
        ReturnApprovalData::from($input);
    }

    public static function invalidApproval(): iterable
    {
        foreach ([null, false, true, 60000, 60000.0, '060000', '-1', '-0', '+1', '1e3', '1.0', '1 ', '', str_repeat('9', 21)] as $value) {
            yield ['refund_amount', $value];
        }
        foreach ([null, true, '1', 0, 4294967296] as $value) {
            yield ['expected_version', $value];
        }
        yield ['schema', '1'];
        yield ['resolution_id', '00000000-0000-0000-0000-00000000000Z'];
        yield ['reason', '  '];
        yield ['evidence_note', ''];
        yield ['reason', str_repeat('ế', 1334)];
        yield ['evidence_note', "Nội dung\0ẩn"];
        yield ['reason', "\xFF"];
        yield ['evidence_receipt_ids', [self::id(3), self::id(3)]];
        yield ['evidence_receipt_ids', [3]];
        yield ['evidence_receipt_ids', ['file' => self::id(3)]];
        yield ['account_balance', '40000'];
        yield ['effects', []];
        yield ['evidence_refs', [self::id(3)]];
    }

    public function test_utf8_narratives_respect_both_character_and_byte_limits_before_entering_the_calculator(): void
    {
        self::assertSame(str_repeat('đ', 2000), RefundInput::text(str_repeat('đ', 2000)));
        self::assertSame(str_repeat('🙂', 1000), RefundInput::text(str_repeat('🙂', 1000)));
        self::assertSame(str_repeat('ế', 1333), RefundInput::text(str_repeat('ế', 1333)));
        $input = self::approval();
        $input['reason'] = str_repeat('🙂', 1000);
        self::assertSame($input['reason'], ReturnApprovalData::from($input)->payload()['reason']);
    }

    public function test_zero_resolution_and_nullable_account_are_representable_without_fabricated_account_or_opening(): void
    {
        $input = self::approval();
        foreach (['confirmed_remaining_paid_amount', 'confirmed_remaining_unpaid_amount', 'confirmed_paid_amount',
            'confirmed_unpaid_amount', 'refund_amount', 'debt_cancel_amount'] as $field) {
            $input[$field] = '0';
        }
        $input['expected_account_version'] = null;
        $input['expected_effective_source_version'] = null;
        self::assertSame('0', ReturnApprovalData::from($input)->payload()['refund_amount']);
    }

    public function test_legacy_registration_requires_exact_source_review_without_approval_money(): void
    {
        $input = ['schema' => 1, 'source_kind' => 'RETURN', 'source_id' => self::id(1), 'expected_source_version' => 1,
            'expected_source_fingerprint' => str_repeat('a', 64), 'expected_shift_id' => self::id(2), 'reason' => 'Mở hồ sơ đối chiếu nguồn có sẵn.'];
        self::assertSame($input, ReturnRegistrationData::from($input)->payload());
        $this->expectException(DomainError::class);
        ReturnRegistrationData::from([...$input, 'refund_amount' => '60000']);
    }

    public function test_intent_confirm_and_cancel_require_factual_confirmation_and_leave_identity_server_owned(): void
    {
        $intent = ['schema' => 1, 'obligation_id' => self::id(1), 'expected_version' => 1, 'expected_shift_id' => self::id(2),
            'amount' => '100000', 'method' => 'CASH', 'delivery_reference' => ' Người nhận theo hồ sơ '];
        self::assertSame('Người nhận theo hồ sơ', PayoutIntentData::from($intent)->payload()['delivery_reference']);
        $confirm = ['schema' => 1, 'obligation_id' => self::id(1), 'payout_intent_id' => self::id(3), 'expected_version' => 1,
            'amount' => '60000', 'method' => 'CASH', 'delivery_reference' => 'Người nhận theo hồ sơ', 'confirmed_delivered' => true,
            'remainder_not_delivered' => true, 'remainder_reason' => ' Đã xác minh phần còn lại chưa giao. '];
        self::assertSame('Đã xác minh phần còn lại chưa giao.', PayoutConfirmationData::from($confirm)->payload()['remainder_reason']);
        self::assertSame(true, PayoutCancellationData::from(['schema' => 1, 'payout_intent_id' => self::id(3),
            'expected_version' => 1, 'confirmed_not_delivered' => true, 'reason' => 'Tiền chưa giao.'])->payload()['confirmed_not_delivered']);
    }

    #[DataProvider('invalidPayout')]
    public function test_payout_does_not_coerce_boolean_confirmation_or_accept_fake_cash_source(string $type, string $field, mixed $value): void
    {
        $input = match ($type) {
            'intent' => ['schema' => 1, 'obligation_id' => self::id(1), 'expected_version' => 1, 'expected_shift_id' => self::id(2),
                'amount' => '100000', 'method' => 'CASH', 'delivery_reference' => 'Người nhận'],
            'confirm' => ['schema' => 1, 'obligation_id' => self::id(1), 'payout_intent_id' => self::id(3), 'expected_version' => 1,
                'amount' => '100000', 'method' => 'CASH', 'delivery_reference' => 'Người nhận', 'confirmed_delivered' => true,
                'remainder_not_delivered' => false],
            'cancel' => ['schema' => 1, 'payout_intent_id' => self::id(3), 'expected_version' => 1,
                'confirmed_not_delivered' => true, 'reason' => 'Chưa giao tiền.'],
        };
        $input[$field] = $value;
        $this->expectException(DomainError::class);
        match ($type) {
            'intent' => PayoutIntentData::from($input),
            'confirm' => PayoutConfirmationData::from($input),
            'cancel' => PayoutCancellationData::from($input),
        };
    }

    public static function invalidPayout(): iterable
    {
        yield ['intent', 'method', 'TRANSFER'];
        yield ['intent', 'amount', '0'];
        yield ['intent', 'cash_session_id', self::id(4)];
        yield ['intent', 'cashier_id', self::id(4)];
        yield ['confirm', 'confirmed_delivered', 1];
        yield ['confirm', 'confirmed_delivered', false];
        yield ['confirm', 'remainder_not_delivered', 'true'];
        yield ['confirm', 'remainder_not_delivered', true];
        yield ['confirm', 'remainder_reason', 'Unneeded reason without partial delivery confirmation.'];
        yield ['cancel', 'confirmed_not_delivered', 'true'];
        yield ['cancel', 'confirmed_not_delivered', false];
        yield ['cancel', 'reason', ' '];
    }

    private static function approval(): array
    {
        return ['schema' => 1, 'resolution_id' => self::id(1), 'expected_version' => 1, 'expected_shift_id' => self::id(2),
            'expected_effective_source_version' => 1, 'expected_account_version' => 1,
            'confirmed_remaining_paid_amount' => '250000', 'confirmed_remaining_unpaid_amount' => '150000',
            'confirmed_paid_amount' => '60000', 'confirmed_unpaid_amount' => '40000', 'refund_amount' => '60000',
            'debt_cancel_amount' => '40000', 'reason' => 'Đối chiếu trả một phần.', 'evidence_note' => 'Căn cứ phần đã trả và còn nợ của đơn gốc.'];
    }

    private static function id(int $last): string
    {
        return '00000000-0000-0000-0000-'.str_pad((string) $last, 12, '0', STR_PAD_LEFT);
    }
}
