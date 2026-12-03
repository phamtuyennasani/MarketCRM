<?php

namespace Tests\Unit\Payments\Cutover;

use App\Modules\Payments\Services\ShiftOpeningClaim;
use App\Support\Commands\CanonicalPayload;
use App\Support\Errors\DomainError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ShiftOpeningClaimTest extends TestCase
{
    public function test_public_payload_sorts_actual_sources_and_nested_result_is_original_not_current(): void
    {
        [$shift, $cash, $prefix, $ids] = $this->facts();
        $proof = new ShiftOpeningClaim(new CanonicalPayload);
        $payload = $proof->publicPayload($shift, $cash, array_reverse($ids));
        $this->assertSame(['business_period_id' => self::id(3), 'site_id' => self::id(2), 'responsible_user_id' => self::id(4),
            'opening' => ['opening_amount' => '500000', 'cash_source_ids' => [self::id(7), self::id(8)]]], $payload);
        $result = $proof->publicResult($shift, $cash, $prefix);
        $this->assertSame('OPEN', $result['status']);
        $this->assertSame(1, $result['version']);
        $this->assertSame(self::id(5), $result['cash_session']['document_id']);
        $this->assertSame('OPEN', $result['cash_session']['state']);
        $this->assertSame(1, $result['cash_session']['version']);
        $this->assertSame('500000', $result['cash_session']['posted_balance']);
        $claim = $this->claim($payload, $result);
        $this->assertSame($result, $proof->verifyCommitted($claim, $shift, $cash, $prefix, array_reverse($ids)));
    }

    public function test_historical_flat_contract_remains_exactly_supported(): void
    {
        [$shift, $cash, $prefix, $ids] = $this->facts();
        $proof = new ShiftOpeningClaim(new CanonicalPayload);
        $payload = ['period_id' => self::id(3), 'opening' => ['opening_amount' => '500000', 'cash_source_ids' => $ids]];
        $result = [...$proof->cashResult($cash, $prefix), 'document_id' => $shift['id']];
        $this->assertSame($result, $proof->verifyCommitted($this->claim($payload, $result), $shift, $cash, $prefix, $ids));
    }

    public static function corruptions(): iterable
    {
        foreach (['nested-extra', 'flat-for-public', 'hash', 'pending', 'wrong-actor', 'wrong-site', 'wrong-reference', 'wrong-version', 'later-prefix', 'wrong-source-set'] as $kind) {
            yield $kind => [$kind];
        }
    }

    #[DataProvider('corruptions')]
    public function test_full_contract_cannot_be_weakened_by_payload_or_historical_result_tampering(string $kind): void
    {
        [$shift, $cash, $prefix, $ids] = $this->facts();
        $proof = new ShiftOpeningClaim(new CanonicalPayload);
        $claim = $this->claim($proof->publicPayload($shift, $cash, $ids), $proof->publicResult($shift, $cash, $prefix));
        switch ($kind) {
            case 'nested-extra': $claim['result_payload']['cash_session']['private_fact'] = '900000';
                break;
            case 'flat-for-public': $claim['result_payload'] = [...$proof->cashResult($cash, $prefix), 'document_id' => $shift['id']];
                break;
            case 'hash': $claim['payload_hash'] = str_repeat('a', 64);
                break;
            case 'pending': $claim['posted_at'] = null;
                break;
            case 'wrong-actor': $claim['actor_user_id'] = self::id(9);
                break;
            case 'wrong-site': $claim['site_id'] = self::id(9);
                break;
            case 'wrong-reference': $claim['result_reference'] = $cash['id'];
                break;
            case 'wrong-version': $claim['result_payload']['cash_session']['version'] = 2;
                break;
            case 'later-prefix': $prefix['version'] = 2;
                $prefix['sequence'] = '2';
                break;
            case 'wrong-source-set': $ids[0] = self::id(9);
                break;
        }
        $this->expectException(DomainError::class);
        $proof->verifyCommitted($claim, $shift, $cash, $prefix, $ids);
    }

    private function facts(): array
    {
        return [['id' => self::id(1), 'site_id' => self::id(2), 'business_period_id' => self::id(3), 'responsible_user_id' => self::id(4),
            'opened_by' => self::id(4), 'operating_mode' => 'STOCK_AND_CASH', 'status' => 'CLOSED', 'version' => 9],
            ['id' => self::id(5), 'site_id' => self::id(2), 'shift_id' => self::id(1), 'business_period_id' => self::id(3),
                'responsible_user_id' => self::id(4), 'opened_by' => self::id(4), 'expected_operating_mode' => 'STOCK_AND_CASH',
                'opening_amount' => '500000', 'opening_event_id' => self::id(6), 'opened_at' => '2026-12-03 01:00:00.123456', 'state' => 'CLOSED', 'version' => 11],
            ['balance' => '500000', 'version' => 1, 'sequence' => '1'], [self::id(7), self::id(8)]];
    }

    private function claim(array $payload, array $result): array
    {
        return ['operation' => 'shifts.open', 'site_id' => self::id(2), 'actor_user_id' => self::id(4), 'result_reference' => self::id(1),
            'posted_at' => '2026-12-03 01:00:00.123456', 'payload_hash' => (new CanonicalPayload)->hash(['site_id' => self::id(2), 'payload' => $payload]), 'result_payload' => $result];
    }

    private static function id(int $number): string
    {
        return sprintf('20000000-0000-4000-8000-%012d', $number);
    }
}
