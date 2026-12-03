<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Inventory\Notifications\LotCostReminders;
use Illuminate\Console\Command;

final class RemindOverdueLotCosts extends Command
{
    protected $signature = 'crm:remind-overdue-lot-costs';

    protected $description = 'Tạo một nhắc tổng hợp mỗi người/ngày UTC+7 cho các lô quá hạn chưa có giá';

    public function handle(LotCostReminders $reminders): int
    {
        $this->line(json_encode($reminders->run(), JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
