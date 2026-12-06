<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Audit;
use App\Services\Backups;
use App\Services\SiteSettings;
use App\Support\AdminRole;
use App\Support\Permission;
use App\Support\StudioLayout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * The Backup Center: the schedule and the second folder, the history,
 * verifying a backup and previewing a restore without changing anything.
 * Making, downloading and restoring stay on their routes (AdminSettingsController).
 */
final class AdminBackupsController
{
    public function show(Request $request): Response
    {
        /** @var User $admin */
        $admin = $request->user();
        $settings = app(SiteSettings::class);
        $supported = Backups::supported();
        $layout = StudioLayout::for($admin, 'backups');
        $layout['urls'] += [
            'backups' => route('filament.admin.studio.backups'),
            'schedule' => route('filament.admin.studio.backups.schedule'),
            'verify' => route('filament.admin.studio.backups.verify'),
            'preview' => route('filament.admin.studio.backups.preview'),
            'create' => route('filament.admin.studio.backup.create'),
            'download' => route('filament.admin.studio.backup.download'),
            'restore' => route('filament.admin.studio.backup.restore'),
        ];

        return Inertia::render('AdminBackups', $layout + [
            'supported' => $supported,
            'canManage' => AdminRole::can($admin, Permission::BACKUPS_MANAGE),
            'directory' => $supported ? Backups::directory() : null,
            'backups' => $supported ? array_map(fn (array $b) => ['name' => $b['name'], 'size' => $b['size'], 'created_at' => now()->setTimestamp($b['time'])->toIso8601String(),
                'kind' => Backups::kind($b['name'])], Backups::list()) : [],
            'schedule' => [
                'frequency' => (string) $settings->get('backup_schedule'),
                'time' => (string) $settings->get('backup_time'),
                'keep' => Backups::keep(),
                'mirror' => (string) $settings->get('backup_mirror_path'),
            ],
            'last' => Backups::last(),
            'next' => $supported ? $this->next() : null,
        ]);
    }

    public function schedule(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'frequency' => ['required', Rule::in(['off', '6h', '12h', 'daily', 'weekly'])],
            'time' => ['required', 'date_format:H:i'],
            'keep' => ['required', 'integer', 'between:1,90'],
            'mirror' => ['nullable', 'string', 'max:255'],
        ]);
        $mirror = trim((string) ($data['mirror'] ?? ''));
        if (($problem = Backups::mirrorProblem($mirror)) !== null) {
            throw ValidationException::withMessages(['mirror' => $problem]);
        }
        app(SiteSettings::class)->set(['backup_schedule' => $data['frequency'], 'backup_time' => $data['time'], 'backup_keep' => (string) $data['keep'],
            'backup_mirror_path' => $mirror === '' ? '' : rtrim((string) realpath($mirror), '/')]);
        Audit::log('backup.schedule_changed', null, ['frequency' => $data['frequency'], 'time' => $data['time'], 'keep' => $data['keep'], 'mirror' => $mirror !== '']);
        Inertia::flash('notice', __('Backup schedule saved.'));

        return to_route('filament.admin.studio.backups');
    }

    public function verify(Request $request, Backups $backups): JsonResponse
    {
        abort_unless(Backups::supported(), 404);
        $data = $request->validate(['backup' => ['required', 'string', 'max:120']]);
        try {
            $result = $backups->verify($data['backup']);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        Audit::log('backup.verified', null, ['backup' => $result['name'], 'ok' => $result['ok']]);

        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }

    public function preview(Request $request, Backups $backups): JsonResponse
    {
        abort_unless(Backups::supported(), 404);
        $data = $request->validate([
            'source' => ['required', Rule::in(['automatic', 'file'])],
            'backup' => ['required_if:source,automatic', 'nullable', 'string', 'max:120'],
            'file' => ['required_if:source,file', 'nullable', 'file', 'max:512000'],
            'password' => ['required_if:source,file', 'nullable', 'string', 'max:200'],
        ]);
        try {
            $result = $data['source'] === 'file'
                ? $backups->previewFile((string) $request->file('file')?->get(), (string) $data['password'])
                : $backups->previewAutomatic((string) $data['backup']);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }

    /** When the next scheduled copy is due, roughly (the scheduler looks every ten minutes). */
    private function next(): ?string
    {
        $settings = app(SiteSettings::class);
        $frequency = (string) $settings->get('backup_schedule');
        $last = Backups::last()['at'];
        if (in_array($frequency, ['6h', '12h'], true)) {
            return ($last === null ? now() : now()->setTimestamp($last)->addHours((int) $frequency))->toIso8601String();
        }
        if (! in_array($frequency, ['daily', 'weekly'], true)) {
            return null;
        }
        [$h, $m] = array_map('intval', explode(':', (string) $settings->get('backup_time')) + [0, 0]);
        $at = now()->setTime($h, $m);
        while ($at->isPast() || ($last !== null && $at->getTimestamp() <= $last) || ($frequency === 'weekly' && $last !== null && $at->getTimestamp() < $last + 6 * 86400)) {
            $at->addDay();
        }

        return $at->toIso8601String();
    }
}
