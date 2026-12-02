<?php

namespace App\Http\Controllers;

use App\Models\PushSubscription;
use App\Models\User;
use App\Services\Audit;
use App\Services\WebPush;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** A signed-in member's devices: turn push on or off, and fetch the words of a push. */
class PushController extends Controller
{
    private const MAX_DEVICES = 10;

    public function subscribe(Request $request): JsonResponse
    {
        $user = $request->user();
        $endpoint = (string) $request->input('endpoint');
        abort_unless($user instanceof User && WebPush::enabled(), 404);
        if (! WebPush::allowedEndpoint($endpoint)) {
            return response()->json(['ok' => false], 422);
        }
        $hash = hash('sha256', $endpoint);
        // An endpoint belongs to one browser: whoever signs in there last gets its pushes.
        PushSubscription::updateOrCreate(['endpoint_hash' => $hash], ['user_id' => $user->id, 'endpoint' => $endpoint, 'created_at' => now()]);
        PushSubscription::where('user_id', $user->id)->orderByDesc('id')->skip(self::MAX_DEVICES)->take(100)->get()->each->delete();
        Audit::log('push.on', $user, [], $user->id);

        return response()->json(['ok' => true]);
    }

    public function unsubscribe(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 404);
        PushSubscription::where('user_id', $user->id)->where('endpoint_hash', hash('sha256', (string) $request->input('endpoint')))->delete();

        return response()->json(['ok' => true]);
    }

    public function inbox(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 404);

        return response()->json(['messages' => app(WebPush::class)->inbox($user)])->header('Cache-Control', 'no-store');
    }
}
