<?php

declare(strict_types=1);

namespace Tests\Unit\Reporting;

use App\Modules\Reporting\Financial\Services\ReportRefundHistory;
use App\Support\Errors\DomainError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RefundPrefixTest extends TestCase
{
    public static function moments(): iterable
    {
        yield 'before creation completion' => ['10:00:00', '0', '0', '250000', 1, 0];
        yield 'reserved full first intent' => ['10:01:00', '0', '150000', '250000', 2, 0];
        yield 'delivery business time before completion' => ['10:02:00', '0', '150000', '250000', 2, 0];
        yield 'partial delivery releases only proven remainder' => ['10:03:00', '100000', '0', '150000', 3, 1];
        yield 'second reservation' => ['10:04:00', '100000', '150000', '150000', 4, 1];
        yield 'cancel business time before completion' => ['10:05:00', '100000', '150000', '150000', 4, 1];
        yield 'verified cancellation releases reservation' => ['10:06:00', '100000', '0', '150000', 5, 1];
    }

    #[DataProvider('moments')]
    public function test_literal_prefix_keeps_actual_paid_remaining_and_reserved_separate(string $time, string $paid, string $reserved, string $remaining, int $version, int $payouts): void
    {
        [$creation, $steps, $actual] = $this->graph();
        $state = ReportRefundHistory::select($creation, $steps, $actual, '2026-12-03T'.$time.'Z');
        $this->assertSame([$paid, $reserved, $remaining, $version], [$state['current']['paid_amount'], $state['current']['reserved_amount'], $state['current']['remaining_amount'], $state['current']['version']]);
        $this->assertCount($payouts, $state['payouts']);
        $this->assertSame($reserved === '0' ? 0 : 1, count($state['intents']));
    }

    public function test_noncausal_completion_gap_fails_instead_of_showing_later_terminal_without_creation(): void
    {
        [$creation, $steps, $actual] = $this->graph();
        $steps[0]['completed_at'] = '2026-12-03T11:00:00Z';
        $this->expectException(DomainError::class);
        $this->expectExceptionMessage('Nguồn báo cáo không khớp');
        ReportRefundHistory::select($creation, $steps, $actual, '2026-12-03T10:03:00Z');
    }

    public function test_version_gap_fails_even_when_all_timestamps_are_eligible(): void
    {
        [$creation, $steps, $actual] = $this->graph();
        $steps[1]['before'] = 3;
        $this->expectException(DomainError::class);
        ReportRefundHistory::select($creation, $steps, $actual, '2026-12-03T12:00:00Z');
    }

    /** Literal oracle for a fully proven graph: reserve150, actually deliver100, reserve150, cancel it.
     * @return array{array<string,mixed>,list<array<string,mixed>>,array<string,array<string,mixed>>}
     */
    private function graph(): array
    {
        $a = ['id' => 'intent-a', 'amount' => '150000', 'cash_session_id' => 'cash-a', 'shift_id' => 'shift-a', 'business_period_id' => 'period-a', 'cashier_id' => 'giver-a', 'payout_id' => 'payout-a'];
        $b = [...$a, 'id' => 'intent-b', 'payout_id' => null];

        return [['approved_amount' => '250000'], [
            ['kind' => 'CREATE', 'before' => 1, 'at' => '2026-12-03T10:00:00Z', 'completed_at' => '2026-12-03T10:01:00Z', 'intent' => $a],
            ['kind' => 'POST', 'before' => 2, 'at' => '2026-12-03T10:02:00Z', 'completed_at' => '2026-12-03T10:03:00Z', 'intent' => $a],
            ['kind' => 'CREATE', 'before' => 3, 'at' => '2026-12-03T10:04:00Z', 'completed_at' => '2026-12-03T10:04:00Z', 'intent' => $b],
            ['kind' => 'CANCEL', 'before' => 4, 'at' => '2026-12-03T10:05:00Z', 'completed_at' => '2026-12-03T10:06:00Z', 'intent' => $b],
        ], ['payout-a' => ['id' => 'payout-a', 'amount' => '100000']]];
    }
}
