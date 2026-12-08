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

    /** Display-only catalogue metadata, never raw config or credentials.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function previews(Registry $registry): array
    {
        $rows = [];
        foreach (self::definitions() as $key => $template) {
            $graph = Graph::from($template['graph']);
            $steps = [];
            $approval = false;
            $setup = [];
            foreach ($graph->nodes as $node) {
                $type = $registry->get($node['type']);
                $steps[] = ['label' => $type->label(), 'kind' => $type->kind()];
                $approval = $approval || ($type->destructive() && ($node['config']['require_approval'] ?? false));
                foreach ($type->fields() as $field) {
                    if (in_array($field['type'], ['server', 'group', 'template'], true) && ! filled($node['config'][$field['name']] ?? null)) {
                        $setup[] = $field['label'];
                    }
                }
            }
            $rows[$key] = [
                'name' => $template['name'],
                'description' => $template['description'],
                'category' => match ($key) {
                    'server_down', 'nightly_sync', 'server_recovered', 'library_sync_review' => 'Media servers',
                    'approve_group_requests', 'request_retry_alert', 'review_quota_after_refund' => 'Requests',
                    'workflow_failed' => 'Automation',
                    default => 'Membership',
                },
                'steps' => $steps,
                'approval' => $approval,
                'setup' => array_values(array_unique($setup)),
            ];
        }

        return $rows;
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
            'server_recovered' => [
                'name' => 'Notify when a server recovers',
                'description' => 'Alert administrators when a media server answers again.',
                'graph' => self::chain(['trigger.event', ['event' => 'server.up']], [
                    ['action.alert_admins', ['text' => '{server} is responding again.']],
                ]),
            ],
            'library_sync_review' => [
                'name' => 'Review a held library sync',
                'description' => 'Alert administrators when a media server library sync is held for safety.',
                'graph' => self::chain(['trigger.event', ['event' => 'server.library_sync_held']], [
                    ['action.alert_admins', ['text' => 'Library sync held on {server}. Review the server before retrying.']],
                ]),
            ],
            'request_retry_alert' => [
                'name' => 'Review scheduled request retries',
                'description' => 'Alert administrators when a direct request retry is scheduled.',
                'graph' => self::chain(['trigger.event', ['event' => 'request.retry_scheduled']], [
                    ['action.alert_admins', ['text' => 'A request retry was scheduled for {name}. Review the request queue.']],
                ]),
            ],
            'review_quota_after_refund' => [
                'name' => 'Review exhausted quota after refund',
                'description' => 'If quota remains exhausted after a refund, request approval to set a fixed quota of 5. Adjust the value before enabling.',
                'graph' => self::chain(['trigger.event', ['event' => 'request.quota_returned']], [
                    ['condition.request_quota', ['check' => 'exhausted']],
                    ['action.set_request_quota', ['limit' => 5, 'require_approval' => true]],
                ]),
            ],
            'extension_declined_notice' => [
                'name' => 'Review declined membership extension',
                'description' => 'Alert administrators when a membership extension is declined.',
                'graph' => self::chain(['trigger.event', ['event' => 'extension.declined']], [
                    ['action.alert_admins', ['text' => 'A membership extension for {name} was declined.']],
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
