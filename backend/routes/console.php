<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('crm:recover-notifications')->everyMinute()->withoutOverlapping(5);
Schedule::command('crm:remind-overdue-lot-costs')->everyFifteenMinutes()->timezone('Asia/Ho_Chi_Minh')->withoutOverlapping(5);
Schedule::command('crm:recover-lot-valuations')->everyMinute()->withoutOverlapping(5);
