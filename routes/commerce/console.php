<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('clubarr:commerce-outbox')->everyMinute()->withoutOverlapping();
Schedule::command('clubarr:commerce-expire-capacity')->everyMinute()->withoutOverlapping();
Schedule::command('clubarr:commerce-expire-orders')->everyMinute()->withoutOverlapping();
Schedule::command('clubarr:commerce-renewal-reminders')->hourly()->withoutOverlapping();
Schedule::command('clubarr:commerce-reconcile')->everyTenMinutes()->withoutOverlapping(30);
