<?php

namespace Tests\Unit\Core;

use App\Modules\Inventory\Services\CostDueDate;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Unit\Shared\FrozenClock;

class CostDueDateTest extends TestCase
{
    /** @return array<string, array{string, int, string, string}> */
    public static function receiptDates(): array
    {
        return [
            'AC68 received at 01 local in previous business period' => ['2026-12-02T18:00:00Z', 2, '2026-12-03', '2026-12-05'],
            'before local midnight' => ['2026-12-02T16:59:59.999999Z', 2, '2026-12-02', '2026-12-04'],
            'exact local midnight' => ['2026-12-02T17:00:00Z', 2, '2026-12-03', '2026-12-05'],
            'leap day' => ['2028-02-28T18:00:00Z', 2, '2028-02-29', '2028-03-02'],
            'year boundary' => ['2026-12-31T16:00:00Z', 2, '2026-12-31', '2027-01-02'],
            'same day promise' => ['2026-12-02T18:00:00Z', 0, '2026-12-03', '2026-12-03'],
        ];
    }

    #[DataProvider('receiptDates')]
    public function test_promise_uses_the_actual_receipt_calendar_date_in_vietnam(string $received, int $days, string $local, string $due): void
    {
        $service = new CostDueDate(new FrozenClock(new DateTimeImmutable('2026-12-02T00:00:00Z')));
        $this->assertSame(['received_local_date' => $local, 'cost_due_timezone' => 'Asia/Ho_Chi_Minh',
            'cost_due_days_applied' => $days, 'cost_due_date' => $due], $service->forReceipt(new DateTimeImmutable($received), $days));
    }

    public function test_due_date_includes_the_entire_saved_day_and_new_configuration_does_not_change_old_terms(): void
    {
        $clock = new FrozenClock(new DateTimeImmutable('2026-12-05T16:59:59.999999Z'));
        $service = new CostDueDate($clock);
        $old = $service->forReceipt(new DateTimeImmutable('2026-12-02T18:00:00Z'));
        $new = $service->forReceipt(new DateTimeImmutable('2026-12-02T18:00:00Z'), 5);
        $this->assertSame('2026-12-05', $old['cost_due_date']);
        $this->assertSame('2026-12-08', $new['cost_due_date']);
        $this->assertFalse($service->isPastDue($old['cost_due_date'], $old['cost_due_timezone']));
        $afterMidnight = new CostDueDate(new FrozenClock(new DateTimeImmutable('2026-12-05T17:00:00Z')));
        $this->assertTrue($afterMidnight->isPastDue($old['cost_due_date'], $old['cost_due_timezone']));
        $this->assertFalse($afterMidnight->isPastDue($new['cost_due_date'], $new['cost_due_timezone']));
        $this->assertFalse($afterMidnight->isPastDue(null, 'Asia/Ho_Chi_Minh'));
    }

    public function test_invalid_terms_and_overflow_cannot_be_persisted_as_a_due_date(): void
    {
        $service = new CostDueDate(new FrozenClock(new DateTimeImmutable('2026-12-02T00:00:00Z')));
        foreach ([['2026-12-02T00:00:00Z', -1], ['9999-12-30T00:00:00Z', 2], ['0001-01-01T00:00:00Z', 2], ['2026-12-02T00:00:00Z', PHP_INT_MAX]] as [$instant, $days]) {
            try {
                $service->forReceipt(new DateTimeImmutable($instant), $days);
                $this->fail('Invalid terms must fail.');
            } catch (InvalidArgumentException) {
                $this->assertTrue(true);
            }
        }
        $this->expectException(InvalidArgumentException::class);
        $service->isPastDue('2026-02-30', 'Asia/Ho_Chi_Minh');
    }
}
