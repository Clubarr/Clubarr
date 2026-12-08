<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\AdminDashboardLayout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class AdminDashboardPreferencesController
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->is_admin && $user->disabled_at === null, 403);
        $data = $request->validate([
            'layout' => ['present', 'array', 'list', 'max:6'],
            'layout.*' => ['required', 'array:id,size,hidden'],
            'layout.*.id' => ['required', 'string', 'distinct', Rule::in(AdminDashboardLayout::IDS)],
            'layout.*.size' => ['required', 'string', Rule::in(AdminDashboardLayout::SIZES)],
            'layout.*.hidden' => ['required', 'boolean'],
        ]);
        foreach ($data['layout'] as &$item) {
            $item['hidden'] = (bool) $item['hidden'];
            if ($item['id'] === 'operations' && $item['hidden']) {
                throw ValidationException::withMessages(['layout' => __('The attention and system widget must remain visible.')]);
            }
        }
        unset($item);

        $layout = AdminDashboardLayout::normalize($data['layout']);
        $user->forceFill(['admin_dashboard_layout' => $layout])->save();

        return response()->json(['layout' => $layout])->header('Cache-Control', 'private, no-store');
    }
}
