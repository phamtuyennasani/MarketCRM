<?php

declare(strict_types=1);

namespace Tests\Unit\Payments\CashClose;

use App\Modules\Payments\CashClose\Data\CashFundMovementResult;
use App\Modules\Payments\CashClose\Data\CurrentCashMovementClaim;
use App\Support\Commands\CommandContext;
use App\Support\Errors\DomainError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CurrentCashMovementClaimTest extends TestCase
{
    private const string ACTOR = '00000000-0000-4000-8000-000000000001';

    private const string SITE = '00000000-0000-4000-8000-000000000002';

    private const string CLAIM = '00000000-0000-4000-8000-000000000003';

    /** @return array<string,mixed> */
    private function row(): array
    {
        return ['id' => self::CLAIM, 'operation' => CashFundMovementResult::CONFIRM, 'request_key' => 'confirmed-exact-key',
            'actor_user_id' => self::ACTOR, 'site_id' => self::SITE, 'payload_hash' => str_repeat('a', 64),
            'posted_at' => null, 'result_reference' => null, 'result_payload' => null];
    }

    public static function corruptions(): iterable
    {
        yield 'refund operation cannot impersonate remittance' => [['operation' => 'payments.refund-payouts.post']];
        yield 'old request key' => [['request_key' => 'another-key']];
        yield 'another actor' => [['actor_user_id' => self::SITE]];
        yield 'another site' => [['site_id' => self::ACTOR]];
        yield 'committed request is not current pending' => [['posted_at' => '2026-12-03 01:00:00.000000']];
        yield 'prefilled reference' => [['result_reference' => self::CLAIM]];
        yield 'prefilled payload' => [['result_payload' => []]];
        yield 'invalid payload hash' => [['payload_hash' => str_repeat('z', 64)]];
        yield 'not an exact request identity' => [['id' => 'arbitrary']];
    }

    #[DataProvider('corruptions')]
    public function test_pending_exemption_rejects_wrong_scope_or_any_completed_result(array $changes): void
    {
        $this->expectException(DomainError::class);
        CurrentCashMovementClaim::fromRow(array_replace($this->row(), $changes), new CommandContext(self::ACTOR,
            CashFundMovementResult::CONFIRM, 'confirmed-exact-key', self::SITE));
    }

    public function test_exact_pending_claim_does_not_exempt_any_other_source_field_or_operation(): void
    {
        $row = $this->row();
        $claim = CurrentCashMovementClaim::fromRow($row, new CommandContext(self::ACTOR, CashFundMovementResult::CONFIRM, 'confirmed-exact-key', self::SITE));
        $source = ['site_id' => self::SITE, 'create_request_result_id' => self::ACTOR, 'finalize_request_result_id' => self::CLAIM];
        $this->assertTrue($claim->permits($row, $source, 'finalize_request_result_id', CashFundMovementResult::CONFIRM, self::ACTOR));
        $this->assertFalse($claim->permits($row, $source, 'create_request_result_id', CashFundMovementResult::CREATE, self::ACTOR));
        $this->assertFalse($claim->permits($row, array_replace($source, ['finalize_request_result_id' => self::ACTOR]), 'finalize_request_result_id', CashFundMovementResult::CONFIRM, self::ACTOR));
        $this->assertFalse($claim->permits(array_replace($row, ['request_key' => 'another-key']), $source, 'finalize_request_result_id', CashFundMovementResult::CONFIRM, self::ACTOR));
        $this->assertFalse($claim->permits($row, $source, 'finalize_request_result_id', CashFundMovementResult::CANCEL, self::ACTOR));
    }
}
