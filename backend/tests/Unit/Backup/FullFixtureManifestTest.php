<?php

declare(strict_types=1);

namespace Tests\Unit\Backup;

use App\Support\Backup\BackupFailure;
use App\Support\Backup\FullFixtureManifest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FullFixtureManifestTest extends TestCase
{
    public function test_full_descriptor_accepts_application_uuid7_sources_without_relaxing_service_owner_uuid4(): void
    {
        $value = $this->fixture();
        self::assertSame($value, FullFixtureManifest::validate($value));
    }

    #[DataProvider('invalidCases')]
    public function test_missing_or_untyped_financial_proof_is_rejected(string $case): void
    {
        $value = $this->fixture();
        match ($case) {
            'wrong-profile' => $value['kind'] = 'B12_APPLICATION_FIXTURE',
            'missing-group' => $value['financial']['resolution_ids'] = [],
            'duplicate' => $value['financial']['receipt_ids'][] = $value['financial']['receipt_ids'][0],
            'nested-id' => $value['financial']['receipt_ids'] = [['not-a-source']],
            'scalar-id' => $value['fixture_id'] = 17,
            'negative' => $value['financial']['expected_cash'][0]['balance'] = '-1',
            'counter-string' => $value['financial']['expected_accounts'][0]['version'] = '1',
            'no-open' => $value['financial']['expected_cash'][1]['state'] = 'CLOSED',
            'unknown-field' => $value['financial']['password'] = 'forbidden',
            'scalar-row' => $value['financial']['expected_accounts'][0] = 3,
            default => throw new \LogicException('Unknown fixture case.'),
        };
        $this->expectException(BackupFailure::class);
        FullFixtureManifest::validate($value);
    }

    /** @return iterable<string,array{string}> */
    public static function invalidCases(): iterable
    {
        foreach (['wrong-profile', 'missing-group', 'duplicate', 'nested-id', 'scalar-id', 'negative', 'counter-string', 'no-open', 'unknown-field', 'scalar-row'] as $case) {
            yield $case => [$case];
        }
    }

    /** @return array<string,mixed> */
    private function fixture(): array
    {
        $id = '01944d76-9171-744a-bb91-44bc072e7193';
        $financial = array_fill_keys(['receipt_ids', 'correction_ids', 'resolution_ids', 'cash_count_ids', 'handover_ids', 'movement_ids', 'unknown_customer_ids'], [$id]);
        $financial += ['expected_accounts' => [['id' => $id, 'balance' => '150000', 'version' => 1, 'sequence' => '0']],
            'expected_obligations' => [['id' => $id, 'approved_amount' => '100000', 'paid_amount' => '10000', 'remaining_amount' => '90000', 'reserved_amount' => '20000', 'version' => 3]],
            'expected_cash' => array_map(fn (string $state): array => ['id' => $id, 'state' => $state, 'balance' => '100000', 'reserved_amount' => '20000', 'available_amount' => '80000', 'version' => 3, 'sequence' => '2'], ['CLOSED', 'OPEN']),
            'replays' => [['actor_id' => $id, 'operation' => 'shifts.open', 'request_key' => 'original-key', 'site_id' => $id, 'api_path' => '/api/v1/shifts', 'input_encrypted' => 'encrypted-input', 'result_sha256' => str_repeat('a', 64)]],
            'exports' => [['id' => $id, 'kind' => 'pay_collections', 'owner_actor_id' => $id, 'denied_actor_id' => '01944d76-9171-744a-bb91-44bc072e7194', 'sha256' => str_repeat('b', 64), 'size' => 50]]];

        return ['format_version' => 1, 'kind' => 'B19_FULL_APPLICATION_FIXTURE', 'fixture_id' => '6ea0e693-08f7-4f95-a543-03067e46562a', 'warehouse' => ['kind' => 'B12_APPLICATION_FIXTURE'], 'financial' => $financial];
    }
}
