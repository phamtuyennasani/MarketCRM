<?php

declare(strict_types=1);

namespace Tests\Unit\Payments\Refunds;

use App\Modules\Payments\Refunds\Data\RefundLockIds;
use App\Modules\Payments\Refunds\Data\RefundObligationSnapshot;
use App\Modules\Payments\Refunds\Sources\ObligationCreationFacts;
use App\Support\Commands\CanonicalPayload;
use App\Support\Errors\DomainError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RefundFoundationsTest extends TestCase
{
    public function test_paid_reserved_and_settled_progress_do_not_rewrite_historical_creation_hash(): void
    {
        $projector = new ObligationCreationFacts;
        $initial = $this->obligation();
        $creation = $projector->project($initial);
        $expected = array_intersect_key($initial, array_fill_keys(ObligationCreationFacts::HISTORICAL_FIELDS, true));
        $this->assertSame($expected, $creation);
        $hash = (new CanonicalPayload)->hash($creation);
        $partial = [...$initial, 'paid_amount' => '100000', 'remaining_amount' => '150000', 'reserved_amount' => '50000', 'version' => 5, 'status' => 'PARTIALLY_PAID'];
        $settled = [...$initial, 'paid_amount' => '250000', 'remaining_amount' => '0', 'reserved_amount' => '0', 'version' => 9, 'status' => 'SETTLED'];
        foreach ([$partial, $settled] as $current) {
            $before = serialize($current);
            $this->assertSame($creation, $projector->project($current));
            $this->assertSame($hash, (new CanonicalPayload)->hash($projector->project($current)));
            $this->assertSame($before, serialize($current));
        }
        $this->assertArrayNotHasKey('settlement_correction_id', $creation);
        $this->assertArrayNotHasKey('return_financial_resolution_id', $creation);
        $this->assertArrayNotHasKey('created_at', $creation);
    }

    public static function corruptCreation(): iterable
    {
        yield 'wrong typed correction id' => [['settlement_correction_id' => self::id(9)]];
        yield 'two typed origins' => [['return_financial_resolution_id' => self::id(9)]];
        yield 'source kind cannot bypass FK branch' => [['source_type' => 'ANYTHING']];
        yield 'reference cannot borrow customer key' => [['beneficiary_kind' => 'REFERENCE']];
        yield 'customer cannot have reference tuple' => [['recipient_reference' => 'Khách khác']];
        yield 'zero obligation is invalid' => [['approved_amount' => '0', 'remaining_amount' => '0', 'status' => 'SETTLED']];
        yield 'projection money mismatch' => [['paid_amount' => '1']];
        yield 'reserved cannot exceed remaining' => [['reserved_amount' => '250001']];
        yield 'partial status cannot be historical zero paid' => [['status' => 'PARTIALLY_PAID']];
        yield 'native integer money rejected' => [['approved_amount' => 250000]];
        yield 'noncanonical zero rejected' => [['paid_amount' => '00']];
        yield 'invalid calendar timestamp' => [['approved_at' => '2026-02-30 00:00:00.000000']];
        yield 'UTC six fractions required' => [['approved_at' => '2026-12-03 00:00:00']];
    }

    #[DataProvider('corruptCreation')]
    public function test_creation_projection_does_not_hide_structural_corruption(array $changes): void
    {
        $this->expectException(DomainError::class);
        (new ObligationCreationFacts)->project([...$this->obligation(), ...$changes]);
    }

    public function test_return_origin_is_typed_independently_from_correction(): void
    {
        $row = [...$this->obligation(), 'source_type' => 'RETURN', 'settlement_correction_id' => null,
            'return_financial_resolution_id' => self::id(2), 'correction_refund_source_id' => null, 'receipt_kind' => null];
        $creation = (new ObligationCreationFacts)->project($row);
        $this->assertSame('RETURN', $creation['source_type']);
        $this->assertSame(self::id(2), $creation['source_id']);
        $this->assertNull($creation['correction_refund_source_id']);
    }

    public function test_standalone_collection_correction_has_no_sale_and_keeps_actual_receipt_kind(): void
    {
        $row = [...$this->obligation(), 'receipt_kind' => 'DEBT_COLLECTION', 'sale_id' => null];
        $creation = (new ObligationCreationFacts)->project($row);
        $this->assertSame('DEBT_COLLECTION', $creation['receipt_kind']);
        $this->assertNull($creation['sale_id']);
    }

    public function test_lock_discovery_sorts_unique_union_without_cross_site_or_late_account_scope(): void
    {
        $first = RefundLockIds::normalize(['site_id' => self::id(1), 'account_ids' => [self::id(5), self::id(3), self::id(5)], 'customer_ids' => [self::id(6)]]);
        $second = RefundLockIds::normalize(['site_id' => self::id(1), 'account_ids' => [self::id(4)], 'receipt_ids' => [self::id(9)]]);
        $merged = RefundLockIds::merge($first, $second);
        $this->assertSame([self::id(3), self::id(4), self::id(5)], $merged['account_ids']);
        $this->assertSame([self::id(6)], $merged['customer_ids']);
        $this->assertSame([self::id(9)], $merged['receipt_ids']);
        $this->assertSame([], $merged['intent_ids']);
        $this->assertSame([], $merged['obligation_ids']);
        $this->expectException(DomainError::class);
        RefundLockIds::merge($merged, ['site_id' => self::id(2), 'account_ids' => [self::id(3)]]);
    }

    public static function malformedDiscovery(): iterable
    {
        yield 'extra bypass key' => [['site_id' => self::id(1), 'skip_accounts' => true]];
        yield 'not a UUID' => [['site_id' => self::id(1), 'account_ids' => ['123']]];
        yield 'not a list' => [['site_id' => self::id(1), 'account_ids' => ['account' => self::id(3)]]];
        yield 'wrong scalar' => [['site_id' => self::id(1), 'account_ids' => self::id(3)]];
    }

    #[DataProvider('malformedDiscovery')]
    public function test_invalid_lock_discovery_never_coerces_or_accepts_bypass_fields(array $input): void
    {
        $this->expectException(DomainError::class);
        RefundLockIds::normalize($input);
    }

    public function test_current_snapshot_has_its_own_hash_without_mutating_creation(): void
    {
        $creation = (new ObligationCreationFacts)->project($this->obligation());
        $current = ['id' => self::id(1), 'paid_amount' => '0', 'remaining_amount' => '250000', 'reserved_amount' => '0', 'status' => 'APPROVED_PENDING_PAYOUT', 'version' => 1];
        $before = new RefundObligationSnapshot($creation, $current, [], [], ['site_id' => self::id(3)]);
        $after = new RefundObligationSnapshot($creation, [...$current, 'reserved_amount' => '100000', 'version' => 2], [['id' => self::id(8)]], [], ['site_id' => self::id(3)]);
        $this->assertSame($before->creation, $after->creation);
        $this->assertNotSame($before->fingerprint, $after->fingerprint);
        $this->assertSame((new CanonicalPayload)->hash($before->creation), (new CanonicalPayload)->hash($after->creation));
        $this->assertArrayNotHasKey('fingerprint', $before->body());
    }

    /** @return array<string,mixed> */
    private function obligation(): array
    {
        return ['id' => self::id(1), 'source_type' => 'CORRECTION', 'source_id' => self::id(2), 'settlement_correction_id' => self::id(2),
            'return_financial_resolution_id' => null, 'correction_refund_source_id' => self::id(4), 'site_id' => self::id(3),
            'sale_id' => self::id(5), 'receipt_kind' => 'CHECKOUT', 'customer_id' => self::id(6), 'recipient_reference' => null,
            'beneficiary_kind' => 'CUSTOMER', 'beneficiary_key' => self::id(6), 'approved_amount' => '250000', 'paid_amount' => '0',
            'remaining_amount' => '250000', 'reserved_amount' => '0', 'version' => 1, 'status' => 'APPROVED_PENDING_PAYOUT',
            'approved_by' => self::id(7), 'approved_at' => '2026-12-03 00:00:00.123456', 'request_result_id' => self::id(9),
            'created_at' => '2026-12-03 00:00:00.123456'];
    }

    private static function id(int $number): string
    {
        return sprintf('10000000-0000-4000-8000-%012d', $number);
    }
}
