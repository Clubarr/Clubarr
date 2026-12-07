<?php

namespace App\Automation;

/**
 * Ready-made workflows an admin starts from. Each is made switched off;
 * steps that need a server or group are left for the admin to choose (the
 * builder shows them as to-do until then).
 */
final class Templates
{
    /** @return array<string, array{name: string, description: string}> */
    public static function all(): array
    {
        return array_map(fn (array $t) => ['name' => $t['name'], 'description' => $t['description']], self::definitions());
    }

    /** @return array{name: string, description: string, graph: array<string, mixed>}|null */
    public static function get(string $key): ?array
    {
        return self::definitions()[$key] ?? null;
    }

    /** @return array<string, array{name: string, description: string, graph: array<string, mixed>}> */
    private static function definitions(): array
    {
        return [
            'remind_before_end' => [
                'name' => 'Remind before access ends',
                'description' => 'Tell each member a week before their access ends.',
                'graph' => self::chain(['trigger.membership_window', ['when' => 'before', 'days' => 7]], [
                    ['action.notify_member', ['kind' => 'membership', 'subject' => 'Your access ends {ends}', 'text' => "Hi {first_name},\n\nyour access ends {ends}. Ask for more time on your page if you want to keep watching."]],
                ]),
            ],
            'grace_after_end' => [
                'name' => 'Grace period after access ends',
                'description' => 'A day after access ends, tell the member; a week later, if it is still ended, tell the admins.',
                'graph' => self::chain(['trigger.membership_window', ['when' => 'after', 'days' => 1]], [
                    ['action.notify_member', ['kind' => 'membership', 'subject' => 'Your access has ended', 'text' => "Hi {first_name},\n\nyour access ended {ends}. Ask for more time on your page within a week to keep your account."]],
                    ['flow.delay', ['amount' => 7, 'unit' => 'days']],
                    ['condition.member_access', ['check' => 'ended']],
                    ['action.alert_admins', ['text' => '{name}\'s grace period is over: access ended {ends}.']],
                ]),
            ],
            'welcome' => [
                'name' => 'Welcome new members',
                'description' => 'A day after someone joins with an invitation, send them a welcome.',
                'graph' => self::chain(['trigger.event', ['event' => 'invitation.redeemed']], [
                    ['flow.delay', ['amount' => 1, 'unit' => 'days']],
                    ['action.notify_member', ['kind' => 'system', 'subject' => 'Welcome, {first_name}', 'text' => "Hi {first_name},\n\ngood to have you. Your page has everything you need to get started."]],
                ]),
            ],
            'server_down' => [
                'name' => 'Alert when a server is down',
                'description' => 'Tell the admins when a media server stops answering.',
                'graph' => self::chain(['trigger.event', ['event' => 'server.down']], [
                    ['action.alert_admins', ['text' => '{server} does not answer.']],
                ]),
            ],
            'workflow_failed' => [
                'name' => 'Alert when a workflow fails',
                'description' => 'Tell the admins when any other workflow fails.',
                'graph' => self::chain(['trigger.event', ['event' => 'workflow.failed']], [
                    ['action.alert_admins', ['text' => 'A workflow failed. See Automation in Clubarr.']],
                ]),
            ],
            'nightly_sync' => [
                'name' => 'Nightly server check',
                'description' => 'Every night, sync a server and compare its users with Clubarr\'s.',
                'graph' => self::chain(['trigger.schedule', ['every' => 'daily', 'time' => '03:30']], [
                    ['action.sync_server', ['server' => null]],
                ]),
            ],
            'approve_group_requests' => [
                'name' => 'Approve requests from a group',
                'description' => 'Approve Seerr requests made through Clubarr by members of a chosen group.',
                'graph' => self::chain(['trigger.event', ['event' => 'request.made']], [
                    ['condition.member_group', ['group' => null]],
                    ['action.seerr_decide', ['decision' => 'approve']],
                ]),
            ],
        ];
    }

    /**
     * A straight line of steps; after a condition the line goes on from its "yes" side.
     *
     * @param  array{0: string, 1: array<string, mixed>}  $trigger
     * @param  list<array{0: string, 1: array<string, mixed>}>  $steps
     * @return array<string, mixed>
     */
    private static function chain(array $trigger, array $steps): array
    {
        $nodes = [['id' => 'trigger', 'type' => $trigger[0], 'config' => $trigger[1], 'position' => ['x' => 0, 'y' => 0]]];
        $edges = [];
        $previous = 'trigger';
        foreach ($steps as $i => [$type, $config]) {
            $id = 'step'.($i + 1);
            $nodes[] = ['id' => $id, 'type' => $type, 'config' => array_filter($config, fn ($v) => $v !== null), 'position' => ['x' => 0, 'y' => 140 * ($i + 1)]];
            $edges[] = ['id' => 'e'.($i + 1), 'source' => $previous, 'target' => $id, 'branch' => str_starts_with($nodes[count($nodes) - 2]['type'], 'condition.') ? 'true' : null];
            $previous = $id;
        }

        return ['nodes' => $nodes, 'edges' => $edges];
    }
}
