<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('crm:recover-notifications')->everyMinute()->withoutOverlapping(5);
