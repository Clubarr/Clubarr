<?php

namespace App\Http\Controllers;

use App\Analytics\Period;
use App\Analytics\Reports;
use App\Models\User;
use App\Services\Audit;
use App\Services\SiteSettings;
use App\Support\AdminRole;
use App\Support\Permission;
use App\Support\StudioLayout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Reports for a period, downloads, and the mailed schedule each admin can join. */
final class AdminReportsController
{
    public function index(Request $request, Reports $reports): Response
    {
        /** @var User $admin */
        $admin = $request->user();
        $period = Period::fromRequest($request);
        $layout = StudioLayout::for($admin, 'reports');
        $query = ['range' => $period->range] + ($period->range === 'custom' ? ['from' => $period->from->toDateString(), 'to' => $period->to->toDateString()] : []);
        $layout['urls'] += [
            'reports' => route('filament.admin.studio.reports'),
            'csv' => route('filament.admin.studio.reports.export', $query + ['format' => 'csv']),
            'json' => route('filament.admin.studio.reports.export', $query + ['format' => 'json']),
            'subscribe' => route('filament.admin.studio.reports.subscribe'),
            'schedule' => AdminRole::can($admin, Permission::SETTINGS) ? route('filament.admin.studio.reports.schedule') : null,
        ];

        return Inertia::render('AdminReports', $layout + [
            'period' => $period->toArray(), 'ranges' => Period::RANGES,
            'report' => Inertia::defer(fn () => $reports->build($period, $admin)),
            'schedule' => (string) app(SiteSettings::class)->get('report_schedule'),
            'subscribed' => Reports::recipients()->contains('id', $admin->id),
            'mailEnabled' => app(SiteSettings::class)->get('mail_enabled') === '1',
        ]);
    }

    public function export(Request $request, Reports $reports): StreamedResponse
    {
        $format = $request->query('format') === 'json' ? 'json' : 'csv';
        $report = $reports->build(Period::fromRequest($request), $request->user());
        $section = $request->query('section');
        if (is_string($section) && $section !== '') {
            $report['sections'] = array_intersect_key($report['sections'], [$section => true]);
        }
        Audit::log('report.exported', null, ['format' => $format, 'days' => $report['period']['days']]);
        $name = 'clubarr-report-'.now()->format('Y-m-d').'.'.$format;
        if ($format === 'json') {
            return response()->streamDownload(fn () => print (json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)), $name, ['Content-Type' => 'application/json']);
        }

        return response()->streamDownload(function () use ($reports, $report) {
            $out = fopen('php://output', 'w');
            foreach ($reports->csv($report) as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv']);
    }

    /** Each admin chooses for themselves whether the scheduled report is mailed to them. */
    public function subscribe(Request $request): RedirectResponse
    {
        $data = $request->validate(['on' => ['required', 'boolean']]);
        $settings = app(SiteSettings::class);
        $ids = array_filter(array_map('intval', explode(',', (string) $settings->get('report_recipients'))));
        $ids = $data['on'] ? array_values(array_unique([...$ids, (int) $request->user()?->id])) : array_values(array_diff($ids, [(int) $request->user()?->id]));
        $settings->set(['report_recipients' => implode(',', $ids)]);

        return back()->with('success', $data['on'] ? __('You get the scheduled report by mail.') : __('You no longer get the scheduled report.'));
    }

    public function schedule(Request $request): RedirectResponse
    {
        $data = $request->validate(['schedule' => ['required', Rule::in(Reports::SCHEDULES)]]);
        app(SiteSettings::class)->set(['report_schedule' => $data['schedule']]);
        Audit::log('report.schedule_saved', null, ['schedule' => $data['schedule']]);

        return back()->with('success', __('Report schedule saved.'));
    }
}
