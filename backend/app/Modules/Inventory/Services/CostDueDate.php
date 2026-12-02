<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Services;

use App\Support\Clock\Clock;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

final readonly class CostDueDate
{
    public function __construct(private Clock $clock) {}

    /**
     * Calculate once when receiving goods; persist every field on the lot.
     * Future configuration changes must not recalculate an existing lot's terms.
     *
     * @return array{received_local_date: string, cost_due_timezone: string, cost_due_days_applied: int, cost_due_date: string}
     */
    public function forReceipt(DateTimeImmutable $receivedAt, int $days = 2): array
    {
        if ($days < 0 || $days > 3652424) {
            throw new InvalidArgumentException('Số ngày hẹn giá phải không âm và trong khoảng ngày lưu được.');
        }
        $timezone = new DateTimeZone('Asia/Ho_Chi_Minh');
        $local = $receivedAt->setTimezone($timezone);
        $date = $this->date($local->format('Y-m-d'));
        $due = $date->add(new DateInterval('P'.$days.'D'));
        $this->date($due->format('Y-m-d'));

        return ['received_local_date' => $date->format('Y-m-d'), 'cost_due_timezone' => $timezone->getName(),
            'cost_due_days_applied' => $days, 'cost_due_date' => $due->format('Y-m-d')];
    }

    /** Compare the current local calendar date with the saved promise, not a new configuration. */
    public function isPastDue(?string $savedDueDate, string $savedTimezone): bool
    {
        if ($savedDueDate === null) {
            return false;
        }
        $this->date($savedDueDate);

        return $this->clock->now()->setTimezone(new DateTimeZone($savedTimezone))->format('Y-m-d') > $savedDueDate;
    }

    private function date(string $date): DateTimeImmutable
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('Asia/Ho_Chi_Minh'));
        $errors = DateTimeImmutable::getLastErrors();
        if (! $parsed || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            || $parsed->format('Y-m-d') !== $date || $date < '1000-01-01' || $date > '9999-12-31') {
            throw new InvalidArgumentException('Ngày hẹn giá nằm ngoài khoảng DATE hoặc không hợp lệ.');
        }

        return $parsed;
    }
}
