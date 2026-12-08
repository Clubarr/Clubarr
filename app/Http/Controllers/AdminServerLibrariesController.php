<?php

namespace App\Http\Controllers;

use App\Models\MediaServer;
use App\Models\User;
use App\Services\ServerLibraryCatalog;
use App\Support\AdminRole;
use App\Support\Permission;
use App\Support\StudioLayout;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class AdminServerLibrariesController
{
    public function show(Request $request, MediaServer $server, ServerLibraryCatalog $catalog): Response
    {
        /** @var User $admin */
        $admin = $request->user();
        abort_unless(AdminRole::can($admin, Permission::SERVERS), 403);
        $library = $request->integer('library');
        $search = mb_substr($request->string('search')->trim()->value(), 0, 100);
        $kind = mb_substr($request->string('kind')->value(), 0, 100);

        return Inertia::render('ServerLibraries', StudioLayout::for($admin, 'servers') + [
            'server' => ['id' => $server->id, 'name' => $server->name, 'provider' => $server->type->label(), 'enabled' => $server->is_enabled],
            'links' => [
                'self' => route('filament.admin.studio.servers.libraries', $server),
                'dashboard' => route('filament.admin.studio.servers.dashboard', $server),
                'users' => route('filament.admin.studio.servers.accounts', $server),
                'tools' => route('filament.admin.studio.servers.tools', $server),
                'invitations' => AdminRole::can($admin, Permission::INVITATIONS) ? route('filament.admin.studio.invitations') : null,
            ],
        ] + $catalog->for($admin, $server, $search, $kind, $library > 0 ? $library : null));
    }
}
