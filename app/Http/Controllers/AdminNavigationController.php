<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\AdminNavigation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class AdminNavigationController
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->is_admin && $user->disabled_at === null, 403);
        $data = $request->validate([
            'favorites' => ['present', 'array', 'list', 'max:20'],
            'favorites.*' => ['required', 'string', 'distinct', Rule::in(array_keys(AdminNavigation::links($user)))],
            'closed' => ['present', 'array', 'list', 'max:'.count(AdminNavigation::GROUPS)],
            'closed.*' => ['required', 'string', 'distinct', Rule::in(AdminNavigation::GROUPS)],
        ]);
        $user->forceFill(['admin_navigation' => $data])->save();

        return response()->json(AdminNavigation::preferences($user));
    }
}
