<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\VisualEffects;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class VisualEffectsController
{
    public function __invoke(Request $request, string $surface): JsonResponse
    {
        if ($surface !== 'public') {
            $user = $request->user();
            abort_unless($user instanceof User, 401);
            abort_unless($user->disabled_at === null && ($surface !== 'admin' || $user->is_admin), 403);
        }

        return response()->json(['effects' => VisualEffects::forSurface($surface)])
            ->header('Cache-Control', 'private, no-store');
    }
}
