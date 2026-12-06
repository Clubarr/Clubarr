<?php

namespace App\Http\Controllers;

use App\Jobs\SendAnnouncement;
use App\Models\Announcement;
use App\Models\Maintenance;
use App\Models\MediaServer;
use App\Models\User;
use App\Services\Audit;
use App\Services\Checks;
use App\Support\AdminRole;
use App\Support\Permission;
use App\Support\StudioLayout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

final class AdminOperationsController
{
    public function checks(Request $request, Checks $checks): Response
    {
        $admin = $this->admin($request, Permission::SYSTEM);

        return Inertia::render('AdminChecks', StudioLayout::for($admin, 'checks') + ['rows' => $checks->all()]);
    }

    public function maintenance(Request $request): Response
    {
        $admin = $this->admin($request);

        return Inertia::render('AdminMaintenance', StudioLayout::for($admin, 'maintenance') + [
            'records' => Maintenance::with('mediaServer:id,name')->orderByDesc('starts_at')->paginate(20)
                ->through(fn (Maintenance $entry) => [
                    'id' => $entry->id, 'server' => $entry->mediaServer?->name, 'window' => $entry->describe(),
                    'note' => $entry->note, 'status' => $entry->isNow() ? __('In progress') : ($entry->ends_at->isPast() ? __('Done') : __('Planned')),
                    'told' => $entry->told, 'removeUrl' => route('filament.admin.studio.maintenance.remove', $entry),
                ]),
            'servers' => MediaServer::orderBy('name')->get(['id', 'name']),
            'defaults' => ['starts_at' => now()->addDay()->setTime(2, 0)->format('Y-m-d\TH:i'), 'ends_at' => now()->addDay()->setTime(4, 0)->format('Y-m-d\TH:i')],
            'createUrl' => route('filament.admin.studio.maintenance.create'),
        ]);
    }

    public function createMaintenance(Request $request): RedirectResponse
    {
        $admin = $this->admin($request);
        $data = $request->validate([
            'media_server_id' => ['nullable', 'integer', 'exists:media_servers,id'],
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'ends_at' => ['required', 'date_format:Y-m-d\TH:i', 'after:starts_at'],
            'note' => ['nullable', 'string', 'max:500'], 'tell' => ['boolean'],
        ]);
        $announcement = DB::transaction(function () use ($admin, $data): ?Announcement {
            $maintenance = new Maintenance($data);
            $maintenance->created_by = $admin->id;
            $maintenance->told = (bool) ($data['tell'] ?? false);
            $maintenance->save();
            Audit::log('maintenance.planned', $maintenance, ['when' => $maintenance->describe()]);
            if (! $maintenance->told) {
                return null;
            }

            return Announcement::create([
                'title' => __('Planned maintenance'),
                'body' => $maintenance->describe().($maintenance->note ? "\n\n".$maintenance->note : '')."\n\n".__('Watching may not work in that time.'),
                'media_server_id' => $maintenance->media_server_id,
                'by_mail' => true, 'by_discord' => true, 'as_banner' => true, 'banner_until' => $maintenance->ends_at,
            ]);
        });
        if ($announcement !== null) {
            SendAnnouncement::dispatch($announcement->id);
        }
        Inertia::flash('notice', __('Maintenance planned.'));

        return to_route('filament.admin.studio.maintenance');
    }

    public function removeMaintenance(Request $request, Maintenance $maintenance): RedirectResponse
    {
        $this->admin($request);
        $window = $maintenance->describe();
        $maintenance->delete();
        Audit::log('maintenance.deleted', null, ['when' => $window]);
        Inertia::flash('notice', __('Maintenance removed.'));

        return back(303);
    }

    private function admin(Request $request, string $permission = Permission::SERVERS): User
    {
        $admin = $request->user();
        abort_unless($admin instanceof User && AdminRole::can($admin, $permission), 403);

        return $admin;
    }
}
