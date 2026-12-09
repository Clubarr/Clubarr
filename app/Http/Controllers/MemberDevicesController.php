<?php

namespace App\Http\Controllers;

use App\Analytics\MemberLiveSessions;
use App\Models\MemberDevice;
use App\Models\User;
use App\Services\Watching;
use App\Support\StudioLayout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

final class MemberDevicesController
{
    public function show(Request $request, Watching $watching, MemberLiveSessions $native): Response
    {
        /** @var User $member */
        $member = $request->user();
        $useNative = $native->available($member);
        abort_unless($useNative || $watching->enabled(), 403);
        if ($useNative) {
            $snapshot = $native->snapshot($member);

            return Inertia::render('MemberDevices', StudioLayout::for($member, 'devices') + [
                'streams' => $snapshot['streams'], 'partial' => $snapshot['partial'], 'liveUrl' => route('filament.app.studio.devices.live'),
                'devices' => MemberDevice::query()->with('mediaServer:id,name')->where('user_id', $member->id)->where('last_seen_at', '>=', now()->subDays(30))
                    ->latest('last_seen_at')->limit(30)->get()->map(fn (MemberDevice $device) => [
                        'device' => $device->name ?? $device->platform ?? '?', 'player' => $device->client ?? '', 'server' => $device->mediaServer->name,
                        'last' => $device->last_seen_at->diffForHumans(), 'plays' => $device->plays,
                    ])->all(),
                'maxStreams' => $member->max_streams, 'stopUrl' => route('filament.app.studio.devices.stop'),
            ]);
        }

        try {
            $streams = $watching->streamsOf($member);
        } catch (Throwable) {
            $streams = null;
        }

        return Inertia::render('MemberDevices', StudioLayout::for($member, 'devices') + [
            'streams' => $streams === null ? null : array_map(static fn (array $stream) => [
                'id' => (string) ($stream['id'] ?? ''),
                'canStop' => true,
                'title' => implode(' · ', array_filter([$stream['show_title'] ?? null, $stream['media_title'] ?? null])),
                'details' => implode(' · ', array_filter([$stream['device'] ?? null, $stream['player'] ?? null, ucfirst((string) ($stream['server_type'] ?? ''))])),
            ], $streams),
            'devices' => array_map(static fn (array $device) => [
                ...$device,
                'last' => $device['last'] > 0 ? Carbon::createFromTimestamp($device['last'])->diffForHumans() : null,
            ], array_slice($watching->devicesOf($member), 0, 30)),
            'maxStreams' => $member->max_streams,
            'stopUrl' => route('filament.app.studio.devices.stop'),
        ]);
    }

    public function live(Request $request, MemberLiveSessions $native): JsonResponse
    {
        /** @var User $member */
        $member = $request->user();
        abort_unless($native->available($member), 403);

        return response()->json($native->snapshot($member))->header('Cache-Control', 'private, no-store');
    }

    public function stop(Request $request, Watching $watching, MemberLiveSessions $native): RedirectResponse
    {
        /** @var User $member */
        $member = $request->user();
        abort_unless($native->available($member) || $watching->enabled(), 403);
        $data = $request->validate(['id' => ['required', 'string', 'max:255']]);
        try {
            $stopped = str_starts_with($data['id'], 'native:') ? $native->stop($member, $data['id']) : (! $native->available($member) && $watching->stop($member, $data['id']));
        } catch (Throwable) {
            $stopped = false;
        }
        if (! $stopped) {
            throw ValidationException::withMessages(['id' => __('It could not be stopped right now. Please try again in a moment.')]);
        }
        Inertia::flash('notice', __('Stopped.'));

        return to_route('filament.app.studio.devices');
    }
}
