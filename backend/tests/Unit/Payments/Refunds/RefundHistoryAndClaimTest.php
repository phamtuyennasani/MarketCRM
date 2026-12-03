<?php

declare(strict_types=1);

namespace Tests\Unit\Payments\Refunds;

use App\Modules\Payments\Refunds\Data\CurrentRefundClaim;
use App\Modules\Payments\Refunds\Data\RefundCommandResult as Results;
use App\Modules\Payments\Refunds\Sources\RefundClaimProof;
use App\Support\Commands\CanonicalPayload;
use App\Support\Commands\CommandContext;
use App\Support\Errors\DomainError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Unit\Payments\Corrections\GraphFixture;

final class RefundHistoryAndClaimTest extends TestCase
{
    public function test_historical_payment_basis_selects_verified_revision_without_moving_current_tip(): void
    {
        $fixture = new GraphFixture;
        $original = $fixture->proof->read($fixture->graph());
        $fixture->post($fixture->request('AMOUNT', ['amount_tendered' => '80']));
        $first = $fixture->proof->read($fixture->graph());
        $fixture->post($fixture->request('AMOUNT', ['amount_tendered' => '60']));
        $latest = $fixture->proof->read($fixture->graph());
        $this->assertSame('60', $latest->body['money']['retained']);
        $this->assertSame($first->manifest(), $fixture->proof->readAtVersion($fixture->graph(), 2)->manifest());
        $this->assertSame($original->manifest(), $fixture->proof->readAtVersion($fixture->graph(), 1)->manifest());
        $this->assertSame($latest->manifest(), $fixture->proof->read($fixture->graph())->manifest());
    }

    public function test_selecting_old_basis_still_rejects_corrupt_newer_chain(): void
    {
        $fixture = new GraphFixture;
        $fixture->post($fixture->request());
        $fixture->rows['root']['manifest_fingerprint'] = str_repeat('f', 64);
        $this->expectException(DomainError::class);
        $fixture->proof->readAtVersion($fixture->graph(), 1);
    }

    public function test_unmaterialized_original_has_no_fictitious_second_revision(): void
    {
        $fixture = new GraphFixture;
        $this->expectException(DomainError::class);
        $fixture->proof->readAtVersion($fixture->graph(), 2);
    }

    public function test_only_actual_matching_current_pending_claim_can_finalize_source(): void
    {
        [$source, $request, $result, $hash] = $this->claim();
        $request = [...$request, 'posted_at' => null, 'result_reference' => null, 'result_payload' => null];
        $context = new CommandContext(self::id(3), Results::REGISTER, 'return-register-key', self::id(2));
        $current = CurrentRefundClaim::fromRow($request, $context);
        (new RefundClaimProof)->claim($source, [self::id(4) => $request], 'create_request_result_id', Results::REGISTER,
            self::id(3), self::id(1), $result, $hash, $current);
        $this->assertTrue($current->permits($request, $source, 'create_request_result_id', Results::REGISTER, self::id(3)));
        $this->assertFalse($current->permits($request, [...$source, 'create_request_result_id' => self::id(9)], 'create_request_result_id', Results::REGISTER, self::id(3)));
        $this->assertFalse($current->permits($request, $source, 'create_request_result_id', Results::APPROVE, self::id(3)));
        $this->assertFalse($current->permits($request, $source, 'create_request_result_id', Results::REGISTER, self::id(9)));
        $this->expectException(DomainError::class);
        (new RefundClaimProof)->claim($source, [self::id(4) => $request], 'create_request_result_id', Results::REGISTER,
            self::id(3), self::id(1), $result, $hash);
    }

    public static function tamperedClaims(): iterable
    {
        yield 'status in full historical result' => [['result_payload' => ['status' => 'SETTLED']]];
        yield 'version in full historical result' => [['result_payload' => ['version' => 2]]];
        yield 'extra cash aggregate' => [['result_payload' => ['cash_balance' => '900000']]];
        yield 'wrong site' => [['site_id' => self::id(9)]];
        yield 'wrong actor' => [['actor_user_id' => self::id(9)]];
        yield 'wrong operation' => [['operation' => Results::APPROVE]];
        yield 'wrong canonical payload hash' => [['payload_hash' => str_repeat('f', 64)]];
        yield 'wrong result reference' => [['result_reference' => self::id(9)]];
        yield 'old unrelated pending claim' => [['posted_at' => null, 'result_payload' => null, 'result_reference' => null]];
        yield 'invalid committed time' => [['posted_at' => '2026-02-30 01:00:00.000000']];
    }

    #[DataProvider('tamperedClaims')]
    public function test_historical_command_proof_rejects_tampering_without_pending_exemption(array $changes): void
    {
        [$source, $request, $result, $hash] = $this->claim();
        $request = array_replace_recursive($request, $changes);
        $this->expectException(DomainError::class);
        (new RefundClaimProof)->claim($source, [self::id(4) => $request], 'create_request_result_id', Results::REGISTER,
            self::id(3), self::id(1), $result, $hash);
    }

    public function test_committed_claim_uses_complete_minimal_result_allowlist(): void
    {
        [$source, $request, $result, $hash] = $this->claim();
        (new RefundClaimProof)->claim($source, [self::id(4) => $request], 'create_request_result_id', Results::REGISTER,
            self::id(3), self::id(1), $result, $hash);
        $this->assertCount(10, $result);
    }

    public function test_missing_pending_fields_are_not_treated_as_explicit_null(): void
    {
        [, $request] = $this->claim();
        unset($request['posted_at'], $request['result_reference'], $request['result_payload']);
        $this->expectException(DomainError::class);
        CurrentRefundClaim::fromRow($request, new CommandContext(self::id(3), Results::REGISTER, 'return-register-key', self::id(2)));
    }

    /** @return array{array<string,mixed>,array<string,mixed>,array<string,mixed>,string} */
    private function claim(): array
    {
        $source = ['id' => self::id(1), 'site_id' => self::id(2), 'code' => 'RF-001', 'source_kind' => 'RETURN', 'source_id' => self::id(8),
            'create_request_result_id' => self::id(4), 'created_by' => self::id(3), 'status' => 'PENDING_REVIEW', 'version' => 1];
        $result = Results::fromSourceFacts($source, Results::REGISTER);
        $hash = (new CanonicalPayload)->hash(['schema' => 1, 'source_id' => self::id(8)]);
        $request = ['id' => self::id(4), 'operation' => Results::REGISTER, 'request_key' => 'return-register-key', 'actor_user_id' => self::id(3),
            'site_id' => self::id(2), 'payload_hash' => $hash, 'posted_at' => '2026-12-03 01:00:00.000001', 'result_reference' => self::id(1), 'result_payload' => $result];

        return [$source, $request, $result, $hash];
    }

    private static function id(int $number): string
    {
        return sprintf('10000000-0000-4000-8000-%012d', $number);
    }
}
