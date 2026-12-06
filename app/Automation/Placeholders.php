<?php

namespace App\Automation;

/**
 * Fills {name}, {first_name}, {ends}, {server}, {workflow} and {event} in a
 * text an admin wrote for a notification. Nothing else is read.
 */
final class Placeholders
{
    public const ALL = ['{name}', '{first_name}', '{ends}', '{server}', '{workflow}', '{event}'];

    public static function fill(string $text, RunContext $context): string
    {
        $member = $context->member();
        $server = $context->server();
        $eventServer = $context->event()['meta']['server'] ?? '';
        $name = (string) ($member->name ?? '');

        return strtr($text, [
            '{name}' => $name,
            '{first_name}' => (string) strtok($name, ' '),
            '{ends}' => $member?->access_expires_at?->translatedFormat('j F Y') ?? __('no end date'),
            '{server}' => $server !== null ? $server->name : (is_string($eventServer) ? $eventServer : ''),
            '{workflow}' => $context->run->workflow->name,
            '{event}' => (string) ($context->event()['action'] ?? ''),
        ]);
    }
}
