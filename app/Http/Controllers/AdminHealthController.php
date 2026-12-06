<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Health\SystemHealth;
use App\Support\AdminRole;
use App\Support\Permission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The whole health snapshot as JSON, for full admins (and the coming Admin Control Center). */
final class AdminHealthController
{
    public function __invoke(Request $request, SystemHealth $health): JsonResponse
    {
        $admin = $request->user();
        abort_unless($admin instanceof User && AdminRole::can($admin, Permission::SYSTEM), 403);

        return response()->json($health->snapshot(), 200, ['Cache-Control' => 'no-store']);
    }
}
