<?php

namespace Tests\Unit\Payments\Cutover;

use App\Modules\Payments\Cutover\Data\ActivateCutoverData;
use App\Modules\Payments\Cutover\Data\PrepareCutoverData;
use App\Support\Errors\DomainError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CutoverDataTest extends TestCase
{
    public function test_prepare_canonicalizes_uuid_timezone_defaults_and_text_without_changing_code_case(): void
    {
        $v = PrepareCutoverData::from(['site_id' => 'ABCDEF00-0000-4000-8000-000000000001', 'code' => ' Cutover-A ',
            'source_note' => ' Đối chiếu thật ', 'proposed_cutoff_at' => '2026-12-03T08:00:00.123+07:00'])->payload();
        $this->assertSame(['site_id' => 'abcdef00-0000-4000-8000-000000000001', 'code' => 'Cutover-A',
            'proposed_cutoff_at' => '2026-12-03T01:00:00.123000Z', 'source_note' => 'Đối chiếu thật'], $v);
        $this->assertNull(PrepareCutoverData::from(['site_id' => $v['site_id'], 'code' => 'B', 'source_note' => 'X'])->payload()['proposed_cutoff_at']);
    }

    public static function malformed(): iterable
    {
        yield 'mode injection' => [['mode' => 'STOCK_AND_CASH']];
        yield 'epoch injection' => [['activation_epoch_id' => '20000000-0000-4000-8000-000000000001']];
        yield 'invalid calendar day' => [['proposed_cutoff_at' => '2026-02-30T00:00:00Z']];
        yield 'invalid timezone' => [['proposed_cutoff_at' => '2026-12-03T00:00:00+99:99']];
        yield 'blank note' => [['source_note' => ' ']];
        yield 'overlong code' => [['code' => str_repeat('X', 65)]];
        yield 'float cutoff' => [['proposed_cutoff_at' => 123.4]];
    }

    #[DataProvider('malformed')]
    public function test_prepare_rejects_unsupported_or_malformed_facts(array $changes): void
    {
        $this->expectException(DomainError::class);
        PrepareCutoverData::from(['site_id' => 'abcdef00-0000-4000-8000-000000000001', 'code' => 'B', 'source_note' => 'X', ...$changes]);
    }

    public function test_activate_rejects_float_version_instead_of_casting_it(): void
    {
        $this->expectException(DomainError::class);
        ActivateCutoverData::from(['site_id' => 'abcdef00-0000-4000-8000-000000000001', 'cutover_batch_id' => 'abcdef00-0000-4000-8000-000000000002',
            'expected_batch_version' => 2.0, 'expected_setting_version' => 2, 'effective_business_period_id' => 'abcdef00-0000-4000-8000-000000000003',
            'expected_basis_fingerprint' => str_repeat('f', 64)]);
    }
}
