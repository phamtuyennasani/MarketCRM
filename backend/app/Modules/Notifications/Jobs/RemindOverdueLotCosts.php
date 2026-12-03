<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Jobs;

use App\Modules\Inventory\Notifications\LotCostReminders;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class RemindOverdueLotCosts implements ShouldQueue
{
    use Queueable;

    public function handle(LotCostReminders $reminders): void
    {
        $reminders->run();
    }
}
