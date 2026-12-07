<?php

namespace App\Automation\Nodes\Actions;

use App\Automation\Action;
use App\Automation\ActionFailed;
use App\Automation\Placeholders;
use App\Automation\RunContext;
use App\Jobs\SendAdminAlert;
use App\Services\AlertChannels;
use App\Services\SiteSettings;

/** Sends a message to the admins' alert channels (Discord, ntfy, webhook) set under Notifications. */
final class AlertAdmins extends Action
{
    public function key(): string
    {
        return 'action.alert_admins';
    }

    public function label(): string
    {
        return 'Alert the admins';
    }

    public function description(): string
    {
        return 'Send a message to your alert channels (Discord, ntfy or a webhook).';
    }

    public function category(): string
    {
        return 'notify';
    }

    public function settings(): array
    {
        return [['name' => 'text', 'label' => 'Message', 'type' => 'textarea', 'required' => true, 'max' => 1000, 'placeholders' => true,
            'help' => 'You can use {name}, {ends}, {server}, {workflow} and {event}.']];
    }

    public function run(RunContext $context, array $config): array
    {
        $channels = AlertChannels::configured();
        if ($channels === []) {
            throw ActionFailed::permanent(__('No alert channel is set up under Notifications.'));
        }
        $text = app(SiteSettings::class)->get('site_name').': '.Placeholders::fill((string) $config['text'], $context);
        foreach ($channels as $channel) {
            SendAdminAlert::dispatch($text, $channel);
        }

        return ['summary' => __('Alert sent to :channels', ['channels' => implode(', ', $channels)])];
    }

    public function preview(RunContext $context, array $config): string
    {
        $channels = AlertChannels::configured();

        return $channels === [] ? __('Would fail: no alert channel is set up') : __('Would send ":text" to :channels', ['text' => Placeholders::fill((string) $config['text'], $context), 'channels' => implode(', ', $channels)]);
    }
}
