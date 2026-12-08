<?php

namespace App\Automation\Nodes\Triggers;

use App\Automation\Trigger;

/**
 * Starts when something happens in Clubarr: one of the audit actions below.
 * "who" says what the run is about: the entry's subject, or for an
 * invitation redeemed the member who redeemed it.
 */
final class EventTrigger extends Trigger
{
    /** action => [label, what the run is about: user, account, server, request, invitation, other] */
    public const EVENTS = [
        'invitation.redeemed' => ['A member joined with an invitation', 'user'],
        'member.access_changed' => ['A member\'s access end date changed', 'user'],
        'member.access_ended' => ['A member\'s access ended', 'user'],
        'member.disabled' => ['A member was disabled', 'user'],
        'member.enabled' => ['A member was enabled', 'user'],
        'member.self_paused' => ['A member paused their access', 'user'],
        'member.self_resumed' => ['A member resumed their access', 'user'],
        'member.moved_server' => ['A member moved to another server', 'user'],
        'member.onboarding_completed' => ['A member finished getting started', 'user'],
        'member.cleaned_up' => ['A member\'s server users were removed after expiry', 'user'],
        'extension.requested' => ['A member asked for more time', 'user'],
        'extension.approved' => ['More time was given to a member', 'user'],
        'auth.locked' => ['A member\'s sign-in was locked', 'user'],
        'auth.new_device' => ['A member signed in from a new device', 'user'],
        'account.gone_on_server' => ['A member\'s user disappeared from a server', 'user'],
        'account.disabled' => ['A server account was disabled', 'account'],
        'account.enabled' => ['A server account was enabled', 'account'],
        'account.claimed' => ['A member finished setting up a server account', 'account'],
        'account.libraries_changed' => ['A server account\'s libraries changed', 'account'],
        'request.made' => ['A member made a request in Seerr', 'user'],
        'request.queued' => ['A member made a direct request', 'request'],
        'stream.limit' => ['A member went over their stream limit', 'user'],
        'server.down' => ['A media server stopped answering', 'server'],
        'server.up' => ['A media server answers again', 'server'],
        'server.sync_held' => ['A server sync was held (many users missing)', 'server'],
        'waitlist.joined' => ['Someone joined the waiting list', 'other'],
        'integration.webhook_received' => ['An integration sent a notification', 'other'],
        'workflow.failed' => ['A workflow failed', 'other'],
        'alert.opened' => ['The alert center opened an alert', 'other'],
        'alert.resolved' => ['An alert was resolved', 'other'],
        'security.violation' => ['A member broke an access policy', 'user'],
        'security.sharing_suspected' => ['Possible account sharing was found', 'user'],
        'security.blocked_device' => ['A member played on a blocked device', 'user'],
        'security.sanction_applied' => ['A member was suspended or lost access by a policy', 'user'],
        'security.reactivated' => ['A suspension ended and access is back', 'user'],
    ];

    /** Events whose member is the one who did it, not the entry's subject. */
    public const BY_ACTOR = ['invitation.redeemed'];

    public function key(): string
    {
        return 'trigger.event';
    }

    public function type(): string
    {
        return 'event';
    }

    public function label(): string
    {
        return 'When something happens';
    }

    public function description(): string
    {
        return 'Start when an event happens in Clubarr, such as a member\'s access ending or a server going down.';
    }

    public function fields(): array
    {
        return [['name' => 'event', 'label' => 'Event', 'type' => 'event', 'required' => true,
            'options' => array_map(fn (array $event) => $event[0], self::EVENTS)]];
    }

    public function triggerKey(array $config): ?string
    {
        return is_string($config['event'] ?? null) ? $config['event'] : null;
    }

    /** @param array<string, mixed> $config */
    public function subjectFor(array $config): string
    {
        return match (self::EVENTS[$config['event'] ?? '']['1'] ?? 'other') {
            'user', 'account', 'request' => 'user',
            'server' => 'server',
            default => 'none',
        };
    }
}
