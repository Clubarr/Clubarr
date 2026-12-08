<?php

namespace App\Automation\Nodes\Actions;

use App\Automation\Action;
use App\Automation\Placeholders;
use App\Automation\RunContext;
use App\Services\MemberRequests;
use App\Support\MemberNotifications;
use App\Support\Permission;

/** Tells the member by mail, Discord, push and in-app, as they chose for that kind of message. */
final class NotifyMember extends Action
{
    public function key(): string
    {
        return 'action.notify_member';
    }

    public function label(): string
    {
        return 'Notify the member';
    }

    public function description(): string
    {
        return 'Send the member a message by mail, Discord and push, following their notification choices.';
    }

    public function permissions(): array
    {
        return [Permission::COMMUNITY];
    }

    public function category(): string
    {
        return 'notify';
    }

    public function subject(): string
    {
        return 'user';
    }

    public function settings(): array
    {
        return [
            ['name' => 'kind', 'label' => 'Kind of message', 'type' => 'select', 'required' => true, 'default' => MemberNotifications::MEMBERSHIP,
                'options' => [MemberNotifications::MEMBERSHIP => 'Membership', MemberNotifications::ACCESS => 'Server access', MemberNotifications::REQUEST_STATUS => 'Request status', MemberNotifications::SYSTEM => 'News from the club'],
                'help' => 'Members choose per kind how they hear from you.'],
            ['name' => 'subject', 'label' => 'Subject', 'type' => 'text', 'required' => true, 'max' => 150, 'placeholders' => true],
            ['name' => 'text', 'label' => 'Message', 'type' => 'textarea', 'required' => true, 'max' => 2000, 'placeholders' => true,
                'help' => 'You can use {name}, {first_name}, {ends} and {server}.'],
        ];
    }

    public function run(RunContext $context, array $config): array
    {
        $member = $context->memberOrFail();
        MemberRequests::tell($member, fn () => Placeholders::fill((string) $config['subject'], $context), fn () => Placeholders::fill((string) $config['text'], $context), (string) $config['kind']);

        return ['summary' => __('Told :name: :subject', ['name' => $member->name, 'subject' => Placeholders::fill((string) $config['subject'], $context)])];
    }

    public function preview(RunContext $context, array $config): string
    {
        $member = $context->memberOrFail();
        $channels = array_filter([...MemberNotifications::availableChannels($member), 'in_app'], fn ($c) => MemberNotifications::wants($member, (string) $config['kind'], $c));

        return __('Would tell :name ":subject" (:channels)', ['name' => $member->name, 'subject' => Placeholders::fill((string) $config['subject'], $context),
            'channels' => $channels === [] ? __('they turned this kind off') : implode(', ', $channels)]);
    }
}
