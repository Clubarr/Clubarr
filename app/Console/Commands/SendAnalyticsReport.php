<?php

namespace App\Console\Commands;

use App\Analytics\Reports;
use App\Notifications\AnalyticsReportMail;
use App\Services\SiteSettings;
use Illuminate\Console\Command;
use Throwable;

class SendAnalyticsReport extends Command
{
    protected $signature = 'clubarr:send-report';

    protected $description = 'Mail the scheduled statistics report to the staff who asked for it';

    public function handle(Reports $reports): int
    {
        $settings = app(SiteSettings::class);
        $period = Reports::due((string) $settings->get('report_schedule'), now());
        $recipients = Reports::recipients();
        if ($period === null || $recipients->isEmpty() || $settings->get('mail_enabled') !== '1') {
            return self::SUCCESS;
        }
        $report = $reports->build($period);
        $csv = $reports->csv($report);
        foreach ($recipients as $admin) {
            try {
                $admin->notify(new AnalyticsReportMail($report, $csv));
            } catch (Throwable $e) {
                report($e);
            }
        }
        $this->info('Sent to '.$recipients->count().'.');

        return self::SUCCESS;
    }
}
