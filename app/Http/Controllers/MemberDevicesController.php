<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Watching;
use App\Support\StudioLayout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

final class MemberDevicesController
{
    public function show(Request $request, Watching $watching): Response
    {
        abort_unless($watching->enabled(), 403);
        /** @var User $member */
        $member = $request->user();

        try {
            $streams = $watching->streamsOf($member);
        } catch (Throwable) {
            $streams = null;
        }

        return Inertia::render('MemberDevices', StudioLayout::for($member, 'devices') + [
            'streams' => $streams === null ? null : array_map(static fn (array $stream) => [
                'id' => (string) ($stream['id'] ?? ''),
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

    public function stop(Request $request, Watching $watching): RedirectResponse
    {
        abort_unless($watching->enabled(), 403);
        /** @var User $member */
        $member = $request->user();
        $data = $request->validate(['id' => ['required', 'string', 'max:255']]);
        try {
            $stopped = $watching->stop($member, $data['id']);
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
