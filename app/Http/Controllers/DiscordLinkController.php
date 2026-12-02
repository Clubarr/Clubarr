<?php

namespace App\Http\Controllers;

use App\Integrations\Discord;
use App\MediaServers\MediaServerException;
use App\Models\User;
use App\Services\Audit;
use App\Services\DiscordSync;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Linking a member's Discord account: Discord's OAuth with a one-time state
 * in the session (against forged callbacks), "identify" only.
 */
class DiscordLinkController
{
    public function connect(Request $request): RedirectResponse
    {
        $discord = Discord::fromSettings();
        abort_if($discord === null, 404);
        $state = Str::random(40);
        $request->session()->put('discord.state', $state);

        return redirect()->away($discord->authorizeUrl($state));
    }

    public function callback(Request $request): RedirectResponse
    {
        $discord = Discord::fromSettings();
        abort_if($discord === null, 404);
        $expected = (string) $request->session()->pull('discord.state', '');
        if ($expected === '' || ! hash_equals($expected, (string) $request->query('state', '')) || ! is_string($request->query('code'))) {
            return $this->profile(__('Discord was not linked. Please try again.'));
        }
        /** @var User $user */
        $user = Auth::user();
        try {
            [$id, $name] = $discord->accountFromCode((string) $request->query('code'));
        } catch (MediaServerException $e) {
            return $this->profile($e->getMessage());
        }
        if (User::where('discord_id', $id)->whereKeyNot($user->id)->exists()) {
            return $this->profile(__('That Discord account is linked to someone else.'));
        }
        $user->forceFill(['discord_id' => $id, 'discord_username' => mb_substr($name, 0, 100)])->save();
        Audit::log('discord.linked', $user, ['discord' => $name]);
        app(DiscordSync::class)->sync($user);

        return $this->profile(__('Discord is linked.'));
    }

    public function disconnect(): RedirectResponse
    {
        /** @var User $user */
        $user = Auth::user();
        if ($user->discord_id !== null) {
            $discord = Discord::fromSettings();
            try {
                if ($discord?->hasRole()) {
                    $discord->removeRole($user->discord_id);
                }
            } catch (MediaServerException) {
                // Unlinked all the same.
            }
            $user->forceFill(['discord_id' => null, 'discord_username' => null])->save();
            Audit::log('discord.unlinked', $user);
        }

        return $this->profile(__('Discord is unlinked.'));
    }

    private function profile(string $notice): RedirectResponse
    {
        return to_route('filament.app.auth.profile')->with('profileNotice', $notice);
    }
}
