<?php

namespace App\Http\Controllers;

use App\Models\KnownDevice;
use App\Models\MemberDevice;
use App\Models\User;
use App\Security\Enforcer;
use App\Security\PersonalData;
use App\Security\SecurityCenter;
use App\Services\Audit;
use App\Support\StudioLayout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A member's own devices and sign-ins: what played where, which browsers
 * are signed in, signing out, telling the club about a device that isn't
 * theirs, and downloading what Clubarr keeps about them. Members see their
 * own full addresses; they can't trust or unblock devices (that is the
 * club's decision).
 */
final class MemberSecurityController
{
    public function show(Request $request): Response
    {
        /** @var User $member */
        $member = $request->user();
        $view = new SecurityCenter(true);

        return Inertia::render('MemberSecurity', StudioLayout::for($member, 'my-security') + [
            'devices' => MemberDevice::query()->with('mediaServer:id,name')->where('user_id', $member->id)->orderByDesc('last_seen_at')->limit(50)->get()->map(fn (MemberDevice $d) => [
                'id' => $d->id, 'name' => $d->name, 'client' => $d->client, 'platform' => $d->platform, 'server' => $d->mediaServer->name ?? null, 'ip' => $d->last_ip, 'country' => $d->last_country,
                'blocked' => $d->blocked, 'last' => $d->last_seen_at->toIso8601String(), 'first' => $d->first_seen_at->toIso8601String(),
                'reportUrl' => route('filament.app.studio.security.report', $d)]),
            'browsers' => KnownDevice::query()->where('user_id', $member->id)->orderByDesc('last_used_at')->get(['id', 'name', 'last_used_at']),
            'sessions' => SecurityCenter::webSessions($member, $view),
            'urls' => ['endSession' => route('filament.app.studio.security.session'), 'signOutOthers' => route('filament.app.studio.security.sign-out-others'),
                'export' => route('filament.app.studio.security.export')],
        ]);
    }

    public function endSession(Request $request): RedirectResponse
    {
        if (! SecurityCenter::endWebSession($request->user(), $request->validate(['id' => ['required', 'string', 'size:64']])['id'])) {
            throw ValidationException::withMessages(['id' => __('That browser session is no longer available.')]);
        }

        return back()->with('success', __('Signed out on that browser.'));
    }

    public function signOutOthers(Request $request): RedirectResponse
    {
        /** @var User $member */
        $member = $request->user();
        DB::table('sessions')->where('user_id', $member->id)->where('id', '!=', $request->session()->getId())->delete();
        Audit::log('security.signed_out_others', $member, [], $member->id);

        return back()->with('success', __('Signed out on every other browser.'));
    }

    /** "This isn't my device": a case for the club to look at. */
    public function report(Request $request, MemberDevice $device, Enforcer $enforcer): RedirectResponse
    {
        /** @var User $member */
        $member = $request->user();
        abort_unless($device->user_id === $member->id, 404);
        $enforcer->event($member, 'device', 'reported_device', null, $device->media_server_id, __('Reported a device that is not theirs: :device', ['device' => $device->name ?? $device->client ?? '?']),
            ['device' => $device->name, 'client' => $device->client, 'device_id' => $device->id], now(), 50, 'critical');

        return back()->with('success', __('Thank you. The club will look at it; change your password if you think someone knows it.'));
    }

    public function export(Request $request): JsonResponse
    {
        /** @var User $member */
        $member = $request->user();
        Audit::log('security.data_exported', $member, ['by' => 'member'], $member->id);

        return response()->json(PersonalData::export($member), 200, ['Content-Disposition' => 'attachment; filename="my-clubarr-data.json"'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
