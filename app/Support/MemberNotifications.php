<?php

namespace App\Support;

use App\Integrations\Discord;
use App\Models\User;
use App\Services\Audit;
use App\Services\SiteSettings;
use App\Services\WebPush;

/**
 * What each member wants to hear about, and where: per kind of message, by
 * mail, Discord and/or push. Stored in users.notification_preferences as
 * {kind: {channel: bool}}; a kind or channel that is missing is on, so every
 * member keeps what Clubarr did before they chose anything.
 *
 * Security mails (new sign-in, email change, password reset) and invitation
 * links are not kinds here: they always go out.
 */
final class MemberNotifications
{
    /** Membership and its end: warnings, ended, extended, paused, inactivity. */
    public const MEMBERSHIP = 'membership';

    /** Access to servers given, changed or removed; setup reminders; invitations of friends. */
    public const ACCESS = 'access';

    /** Answers to the member's requests and wishes. */
    public const REQUESTS = 'requests';

    /** Something they asked for is ready, or new episodes of their shows. */
    public const REQUEST_STATUS = 'request_status';

    /** Messages from the club and its staff, and support answers. */
    public const SYSTEM = 'system';

    /** Maintenance and events such as movie nights. */
    public const OPERATIONS = 'operations';

    public const EVENTS = [self::MEMBERSHIP, self::ACCESS, self::REQUESTS, self::REQUEST_STATUS, self::SYSTEM, self::OPERATIONS];

    public const CHANNELS = ['mail', 'discord', 'push', 'in_app'];

    public static function wants(User $user, string $event, string $channel): bool
    {
        $value = $user->notification_preferences[$event][$channel] ?? null;

        return $value !== false;
    }

    /** @return list<string> the channels this site has set up and this member can receive on */
    public static function availableChannels(User $user): array
    {
        $settings = app(SiteSettings::class);

        return array_values(array_filter([
            $settings->get('mail_enabled') === '1' ? 'mail' : null,
            $user->discord_id !== null && Discord::fromSettings() !== null ? 'discord' : null,
            WebPush::enabled() ? 'push' : null,
        ]));
    }

    /** Discord is set up for the site but this member has not linked it yet. */
    public static function discordLinkable(User $user): bool
    {
        return $user->discord_id === null && Discord::fromSettings() !== null;
    }

    /** @return array<string, array<string, bool>> every kind with the offered channels, as the member has them */
    public static function matrix(User $user): array
    {
        $channels = [...self::availableChannels($user), 'in_app'];
        $matrix = [];
        foreach (self::EVENTS as $event) {
            foreach ($channels as $channel) {
                $matrix[$event][$channel] = self::wants($user, $event, $channel);
            }
        }

        return $matrix;
    }

    /** Keeps known kinds and channels with true/false only; anything else is dropped. */
    public static function save(User $user, array $input): void
    {
        $clean = $user->notification_preferences ?? [];
        foreach ($input as $event => $channels) {
            if (! in_array($event, self::EVENTS, true) || ! is_array($channels)) {
                continue;
            }
            foreach ($channels as $channel => $on) {
                if (in_array($channel, self::CHANNELS, true) && is_bool($on)) {
                    $clean[$event][$channel] = $on;
                }
            }
        }
        if ($clean === ($user->notification_preferences ?? [])) {
            return;
        }
        $user->forceFill(['notification_preferences' => $clean === [] ? null : $clean])->save();
        Audit::log('member.notifications_changed', $user, [], $user->id);
    }
}
