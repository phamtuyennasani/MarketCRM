<?php

declare(strict_types=1);

namespace Tests\Unit\Shared;

use App\Livewire\Reports\Payments\ReportDisplay;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use PHPUnit\Framework\TestCase;

class ReportDisplayTimeTest extends TestCase
{
    public function test_financial_timestamps_cross_the_business_day_without_losing_microseconds(): void
    {
        $previous = Container::getInstance();
        $container = new Container;
        $container->instance('config', new Repository(['crm' => ['business_timezone' => 'Asia/Ho_Chi_Minh']]));
        Container::setInstance($container);

        try {
            $this->assertSame('05/12/2026 00:00:00.123456', ReportDisplay::time('2026-12-04T17:00:00.123456Z'));
            $this->assertSame('04/12/2026 23:59:59.999999', ReportDisplay::time('2026-12-04T16:59:59.999999Z'));
            $this->assertSame('Chưa ghi nhận', ReportDisplay::time(null));

            config(['crm.business_timezone' => 'UTC']);
            $this->assertSame('04/12/2026 17:00:00.123456', ReportDisplay::time('2026-12-04T17:00:00.123456Z'));
        } finally {
            Container::setInstance($previous);
        }
    }
}
