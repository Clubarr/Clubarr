<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Notifications\MonthlyReportMail;
use App\Services\MonthlyReport;
use App\Services\SiteMail;
use App\Services\SiteSettings;
use Illuminate\Console\Command;
use Throwable;

/** On the 1st: last month's numbers to full admins (when mail and the report are on). */
class SendMonthlyReport extends Command
{
    protected $signature = 'clubarr:monthly-report';

    protected $description = 'Mail full admins the numbers of last month';

    public function handle(MonthlyReport $reports): int
    {
        $settings = app(SiteSettings::class);
        if ($settings->get('mail_enabled') !== '1' || $settings->get('monthly_report') === '0') {
            return self::SUCCESS;
        }
        app(SiteMail::class)->apply();
        $report = $reports->for(now()->subMonthNoOverflow());
        User::where('is_admin', true)->whereNull('admin_role')->whereNull('disabled_at')->each(function (User $admin) use ($report) {
            try {
                $admin->notify(new MonthlyReportMail($report));
            } catch (Throwable $e) {
                report($e);
            }
        });

        return self::SUCCESS;
    }
}
