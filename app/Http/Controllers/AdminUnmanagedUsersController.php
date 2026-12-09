<?php

namespace App\Http\Controllers;

use App\MediaServers\Data\RemoteUser;
use App\MediaServers\MediaServerException;
use App\Models\ExtraUser;
use App\Models\MediaServer;
use App\Models\User;
use App\Services\Audit;
use App\Services\ExistingUsers;
use App\Services\UnmanagedUsers;
use App\Services\UserImport;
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

final class AdminUnmanagedUsersController
{
    public function index(Request $request): Response
    {
        /** @var User $admin */
        $admin = $request->user();
        abort_unless(AdminRole::can($admin, Permission::SERVERS), 403);

        return Inertia::render('UnmanagedUsers', StudioLayout::for($admin, 'unmanaged-users') + [
            'servers' => MediaServer::orderBy('name')->get()->map(fn (MediaServer $server) => [
                'id' => $server->id, 'name' => $server->name, 'provider' => $server->type->label(), 'enabled' => $server->is_enabled,
                'count' => $server->setting('unlinked'), 'observedAt' => $server->setting('unlinked_observed_at'),
                'scanUrl' => route('filament.admin.studio.servers.unmanaged.scan', $server),
                'actionUrl' => route('filament.admin.studio.servers.unmanaged.action', $server),
                'membersUrl' => route('filament.admin.studio.servers.unmanaged.members', $server),
                'usersUrl' => route('filament.admin.studio.servers.accounts', $server),
            ])->all(),
            'selectedServer' => $request->integer('server'),
            'canLink' => AdminRole::can($admin, Permission::MEMBERS_VIEW) && AdminRole::can($admin, Permission::MEMBERS_MANAGE),
        ]);
    }

    public function scan(MediaServer $server, ExistingUsers $users): JsonResponse
    {
        abort_unless(AdminRole::can(null, Permission::SERVERS), 403);
        if (! $server->is_enabled) {
            return response()->json(['message' => 'Enable this server before scanning users.'], 409)->header('Cache-Control', 'private, no-store');
        }
        try {
            $remote = $users->unlinked($server, fresh: true, throwOnFailure: true);
            $count = UnmanagedUsers::observe($server, $remote);
            $ignored = UnmanagedUsers::ignored($server);
            $rows = array_map(fn (RemoteUser $user) => [
                'id' => $user->id, 'name' => $user->username, 'email' => $user->email, 'disabled' => $user->isDisabled,
                'ignored' => UnmanagedUsers::isIgnored($server, $user->id, $ignored),
                'method' => $user->email !== null && filter_var($user->email, FILTER_VALIDATE_EMAIL) ? 'email' : 'claim',
            ], $remote);

            return response()->json(['users' => $rows, 'count' => $count, 'observedAt' => now()->toIso8601String()])->header('Cache-Control', 'private, no-store');
        } catch (MediaServerException) {
            return response()->json(['message' => 'Could not load the server users. Try again.'], 503)->header('Cache-Control', 'private, no-store');
        }
    }

    public function members(Request $request, MediaServer $server): JsonResponse
    {
        abort_unless(AdminRole::can(null, Permission::SERVERS) && AdminRole::can(null, Permission::MEMBERS_VIEW) && AdminRole::can(null, Permission::MEMBERS_MANAGE), 403);
        $term = mb_substr($request->string('search')->trim()->value(), 0, 100);
        $members = $term === '' ? [] : User::where('is_admin', false)
            ->whereDoesntHave('serverAccounts', fn ($q) => $q->where('media_server_id', $server->id))
            ->where(fn ($q) => $q->where('name', 'like', '%'.$term.'%')->orWhere('email', 'like', '%'.$term.'%'))
            ->orderBy('name')->limit(25)->get(['id', 'name', 'email'])->toArray();

        return response()->json(['members' => $members])->header('Cache-Control', 'private, no-store');
    }

    public function action(Request $request, MediaServer $server, ExistingUsers $users, UserImport $import): RedirectResponse
    {
        /** @var User $admin */
        $admin = $request->user();
        abort_unless(AdminRole::can($admin, Permission::SERVERS), 403);
        $data = $request->validate([
            'action' => ['required', Rule::in(['ignore', 'restore', 'import', 'link'])],
            'remote' => ['required', 'string', 'max:200'],
            'member' => ['required_if:action,link', 'nullable', 'integer'],
        ]);
        abort_unless($server->is_enabled, 409);
        $member = null;
        if ($data['action'] === 'link') {
            abort_unless(AdminRole::can($admin, Permission::MEMBERS_VIEW) && AdminRole::can($admin, Permission::MEMBERS_MANAGE), 403);
            $member = User::where('is_admin', false)->findOrFail($data['member']);
            abort_unless(AdminRole::mayHandle($admin, $member), 403);
        }

        try {
            $rows = $users->unlinked($server, fresh: true, throwOnFailure: true);
            $remote = collect($rows)->first(fn (RemoteUser $user) => $user->id === $data['remote']);
            if ($remote === null) {
                throw ValidationException::withMessages(['remote' => 'This account is no longer available. Scan again.']);
            }
            $ignored = UnmanagedUsers::isIgnored($server, $remote->id, UnmanagedUsers::ignored($server));
            if ($data['action'] === 'ignore' || $data['action'] === 'restore') {
                UnmanagedUsers::setIgnored($server, $remote->id, $data['action'] === 'ignore');
                Audit::log('server.unmanaged_'.$data['action'], $server, ['remote_username' => $remote->username]);
                $notice = $data['action'] === 'ignore' ? 'Account ignored. Remote access is unchanged.' : 'Account returned to review.';
            } else {
                if ($ignored) {
                    throw ValidationException::withMessages(['remote' => 'Restore the ignored account before importing or linking it.']);
                }
                if ($member !== null) {
                    $users->link($member, $server, $remote, 'admin');
                    $notice = 'Server user linked.';
                } else {
                    Inertia::flash('imports', $import->import($server, [$remote]));
                    $notice = 'Import processed. Review the result.';
                }
            }
            // Re-evaluate the already scanned rows against current local links.
            // No second remote write or deletion is performed.
            $linked = $server->accounts()->whereNotNull('remote_id')->pluck('remote_id')
                ->concat(ExtraUser::where('media_server_id', $server->id)->pluck('remote_id'))->map(fn ($id) => (string) $id)->all();
            UnmanagedUsers::observe($server, array_values(array_filter($rows, fn (RemoteUser $row) => ! in_array($row->id, $linked, true))));
        } catch (RuntimeException $error) {
            report($error);
            throw ValidationException::withMessages(['remote' => 'Could not complete the action. Scan the server again.']);
        }

        Inertia::flash('notice', $notice);

        return to_route('filament.admin.studio.servers.unmanaged', ['server' => $server->id]);
    }
}
