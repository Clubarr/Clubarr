<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('clubarr:check-requests')->everyMinute()->withoutOverlapping();
Schedule::command('clubarr:workflows')->everyMinute()->withoutOverlapping();
Schedule::command('clubarr:collect-activity')->everyThirtySeconds()->withoutOverlapping(5);
Schedule::command('clubarr:tracearr-events')->everyMinute()->withoutOverlapping(2)->runInBackground();
Schedule::command('clubarr:silo-events')->everyMinute()->withoutOverlapping(2)->runInBackground();
Schedule::command('clubarr:import-activity --history')->hourlyAt(23)->withoutOverlapping(60);
Schedule::command('clubarr:monitor')->everyMinute()->withoutOverlapping();
Schedule::command('clubarr:send-report')->dailyAt('07:15');
if (config('clubarr.access_engine') === true) {
    Schedule::command('clubarr:access-dispatch')->everyMinute()->withoutOverlapping();
}
Schedule::command('clubarr:check-access')->hourly()->withoutOverlapping();
Schedule::command('clubarr:stream-limits')->everyMinute()->withoutOverlapping();
Schedule::command('clubarr:waitlist')->everyTenMinutes()->withoutOverlapping();
Schedule::command('clubarr:check-servers')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('clubarr:check-integrations')->everyFiveMinutes()->withoutOverlapping(10)->runInBackground();
Schedule::command('clubarr:sync-servers')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('clubarr:check-update')->dailyAt('04:17');
Schedule::command('clubarr:backup --scheduled')->everyTenMinutes()->withoutOverlapping();
Schedule::command('clubarr:invite-reminders')->hourly()->withoutOverlapping();
Schedule::command('clubarr:new-episodes')->dailyAt('18:07')->withoutOverlapping();
Schedule::command('clubarr:newsletters')->everyMinute()->withoutOverlapping();
Schedule::command('clubarr:resume-sends')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('clubarr:prune-cache')->hourlyAt(23)->withoutOverlapping();
Schedule::command('clubarr:read-mail')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('clubarr:monthly-report')->monthlyOn(1, '08:37');
Schedule::command('clubarr:weekly-new')->weeklyOn(1, '09:23');
Schedule::command('clubarr:housekeeping')->dailyAt('05:13');
Schedule::command('queue:prune-failed --hours=720')->daily();
Schedule::command('auth:clear-resets')->hourly();
Schedule::command('clubarr:plugin-updates')->dailyAt('04:40')->withoutOverlapping();
Schedule::command('clubarr:plugin-webhooks')->everyMinute()->withoutOverlapping();
Schedule::command('clubarr:plugin-effects')->everyMinute()->withoutOverlapping();
Schedule::command('clubarr:webhooks')->everyMinute()->withoutOverlapping();
Schedule::command('clubarr:security-cleanup')->dailyAt('03:50')->withoutOverlapping();
Schedule::command('clubarr:enforce-policies')->everyMinute()->withoutOverlapping(5);
Schedule::command('clubarr:detect-sharing')->hourlyAt(41)->withoutOverlapping(30);
