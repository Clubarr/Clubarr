<?php

namespace App\Http\Controllers;

use App\Jobs\QueueNames;
use App\Models\User;
use App\Services\Jobs\JobManager;
use App\Support\AdminRole;
use App\Support\Permission;
use App\Support\StudioLayout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/** The job and queue manager. */
final class AdminJobsController
{
    public function show(Request $request, JobManager $jobs): Response
    {
        /** @var User $admin */
        $admin = $request->user();
        $tab = in_array($request->query('tab'), ['current', 'failed', 'history', 'timings'], true) ? (string) $request->query('tab') : 'current';
        $queue = in_array($request->query('queue'), QueueNames::all(), true) ? (string) $request->query('queue') : null;
        $status = in_array($request->query('status'), ['done', 'error', 'failed', 'released'], true) ? (string) $request->query('status') : null;
        $search = mb_substr(trim($request->string('q')->value()), 0, 80);
        $page = max(1, $request->integer('page', 1));

        $layout = StudioLayout::for($admin, 'jobs');
        $layout['urls'] += [
            'jobs' => route('filament.admin.studio.jobs'),
            'retry' => route('filament.admin.studio.jobs.retry'),
            'retryAll' => route('filament.admin.studio.jobs.retry-all'),
            'forget' => route('filament.admin.studio.jobs.forget'),
        ];

        return Inertia::render('AdminJobs', $layout + [
            'tab' => $tab, 'queue' => $queue, 'status' => $status, 'search' => $search, 'page' => $page,
            'database' => $jobs->database(),
            'queues' => $jobs->queues(),
            'live' => $tab === 'current' ? $jobs->current($queue) : null,
            'failed' => $tab === 'failed' ? $jobs->failed($queue, $search, $page) + ['perPage' => 25] : null,
            'history' => $tab === 'history' ? $jobs->history($status, $queue, 100) : null,
            'timings' => $tab === 'timings' ? $jobs->timings(7, $queue) : null,
            'daily' => $jobs->daily(14),
            'canRetry' => AdminRole::can($admin, Permission::JOBS),
        ]);
    }

    public function retry(Request $request, JobManager $jobs): RedirectResponse
    {
        $data = $request->validate(['uuid' => ['required', 'uuid']]);
        try {
            $jobs->retry($data['uuid'], (int) $request->user()?->getAuthIdentifier());
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['uuid' => $e->getMessage()]);
        }
        Inertia::flash('notice', __('The job is back on its queue.'));

        return back(fallback: route('filament.admin.studio.jobs', ['tab' => 'failed']));
    }

    public function retryAll(Request $request, JobManager $jobs): RedirectResponse
    {
        $data = $request->validate(['queue' => ['nullable', Rule::in(QueueNames::all())], 'confirm' => ['accepted']]);
        $count = $jobs->retryAll($data['queue'] ?? null, (int) $request->user()?->getAuthIdentifier());
        Inertia::flash('notice', trans_choice(':count job is back on its queue.|:count jobs are back on their queues.', $count));

        return back(fallback: route('filament.admin.studio.jobs', ['tab' => 'failed']));
    }

    public function forget(Request $request, JobManager $jobs): RedirectResponse
    {
        $data = $request->validate(['uuid' => ['required', 'uuid']]);
        if (! $jobs->forget($data['uuid'], (int) $request->user()?->getAuthIdentifier())) {
            throw ValidationException::withMessages(['uuid' => __('That failed job is not there any more.')]);
        }
        Inertia::flash('notice', __('The failed job was removed.'));

        return back(fallback: route('filament.admin.studio.jobs', ['tab' => 'failed']));
    }
}
