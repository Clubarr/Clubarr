<?php

namespace App\Http\Controllers;

use App\Enums\AccountStatus;
use App\Models\MediaServer;
use App\Models\ServerAccount;
use App\Models\User;
use App\Services\Waitlist;
use App\Support\AdminRole;
use App\Support\Permission;
use App\Support\StudioLayout;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class AdminServerUsersController
{
    public function show(Request $request, MediaServer $server): Response
    {
        /** @var User $admin */
        $admin = $request->user();
        abort_unless(AdminRole::can($admin, Permission::SERVERS), 403);
        $search = mb_substr($request->string('search')->trim()->value(), 0, 100);
        $status = AccountStatus::tryFrom($request->string('status')->value());
        $counts = $server->accounts()->selectRaw('status, count(*) as total')->groupBy('status')->toBase()->pluck('total', 'status');
        $records = null;
        if (AdminRole::can($admin, Permission::MEMBERS_VIEW)) {
            $records = $server->accounts()->with('user:id,name,is_admin,admin_role,disabled_at,access_expires_at')
                ->when(! AdminRole::full($admin), fn ($query) => $query->whereHas('user', fn ($user) => $user->where('is_admin', false)))
                ->when($status !== null, fn ($query) => $query->where('status', $status))
                ->when($search !== '', fn ($query) => $query->where(fn ($q) => $q->where('remote_username', 'like', '%'.$search.'%')
                    ->orWhereHas('user', fn ($user) => $user->where('name', 'like', '%'.$search.'%'))))
                ->orderBy('remote_username')->orderBy('id')->paginate(25)->withQueryString()
                ->through(fn (ServerAccount $account) => [
                    'id' => $account->id, 'username' => $account->remote_username,
                    'member' => $account->user->name, 'status' => $account->status->value,
                    'access' => match (true) {
                        ! $server->is_enabled => 'server_disabled',
                        $account->user->disabled_at !== null => 'member_disabled',
                        $account->user->hasAccessExpired() => 'expired',
                        default => $account->status->value,
                    },
                    'memberUrl' => AdminRole::mayHandle($admin, $account->user, change: false)
                        ? route('filament.admin.studio.members.detail', $account->user).'#server-account-'.$account->id : null,
                ]);
        }

        return Inertia::render('ServerUsers', StudioLayout::for($admin, 'servers') + [
            'server' => ['id' => $server->id, 'name' => $server->name, 'provider' => $server->type->label(), 'enabled' => $server->is_enabled, 'capacity' => $server->capacity],
            'counts' => [
                'active' => (int) $counts->get('active', 0), 'pending' => (int) $counts->get('pending', 0),
                'disabled' => (int) $counts->get('disabled', 0), 'held' => Waitlist::held($server),
            ],
            'records' => $records, 'search' => $search, 'status' => $status?->value ?? '',
            'links' => [
                'self' => route('filament.admin.studio.servers.accounts', $server),
                'dashboard' => route('filament.admin.studio.servers.dashboard', $server),
                'scan' => route('filament.admin.studio.servers.users', $server),
                'tools' => route('filament.admin.studio.servers.tools', $server),
                'settings' => route('filament.admin.studio.servers.edit', $server).'#server-tools',
            ],
        ]);
    }
}
