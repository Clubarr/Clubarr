<?php

use App\Commerce\CommerceMode;
use Illuminate\Support\Facades\Schedule;

Schedule::command('clubarr:commerce-outbox')->everyMinute()->when(fn () => app(CommerceMode::class)->setupVisible())->withoutOverlapping();
Schedule::command('clubarr:commerce-expire-capacity')->everyMinute()->when(fn () => app(CommerceMode::class)->setupVisible())->withoutOverlapping();
Schedule::command('clubarr:commerce-expire-orders')->everyMinute()->when(fn () => app(CommerceMode::class)->setupVisible())->withoutOverlapping();
Schedule::command('clubarr:commerce-renewal-reminders')->hourly()->when(fn () => app(CommerceMode::class)->setupVisible())->withoutOverlapping();
Schedule::command('clubarr:commerce-reconcile')->everyTenMinutes()->when(fn () => app(CommerceMode::class)->setupVisible())->withoutOverlapping(30);
