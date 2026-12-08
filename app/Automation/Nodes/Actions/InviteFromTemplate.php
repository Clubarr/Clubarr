<?php

namespace App\Automation\Nodes\Actions;

use App\Automation\Action;
use App\Automation\ActionFailed;
use App\Automation\RunContext;
use App\Models\Invitation;
use App\Services\InvitationMaker;
use App\Services\InvitationTemplateCatalog;
use App\Support\Permission;

/**
 * Makes a one-use invitation from a template and sends it to the member by
 * mail (and Discord when linked). Redeeming it sets the member up on the
 * template's servers the way each server works: a Plex share, a Jellyfin or
 * Emby user, a Silo claim link.
 */
final class InviteFromTemplate extends Action
{
    public function key(): string
    {
        return 'action.invite';
    }

    public function label(): string
    {
        return 'Send a server invitation';
    }

    public function description(): string
    {
        return 'Send the member a one-use invitation from a template, to set them up on its servers.';
    }

    public function permissions(): array
    {
        return [Permission::INVITATIONS];
    }

    public function category(): string
    {
        return 'media';
    }

    public function subject(): string
    {
        return 'user';
    }

    public function settings(): array
    {
        return [
            ['name' => 'template', 'label' => 'Invitation template', 'type' => 'template', 'required' => true],
            ['name' => 'days', 'label' => 'Valid for days', 'type' => 'number', 'required' => true, 'min' => 1, 'max' => 90, 'default' => 14],
        ];
    }

    /** @param array<string, mixed> $config */
    private function template(array $config): Invitation
    {
        $template = Invitation::query()->where('is_template', true)->find((int) ($config['template'] ?? 0));

        return $template ?? throw ActionFailed::permanent(__('The invitation template no longer exists.'));
    }

    public function run(RunContext $context, array $config): array
    {
        $member = $context->memberOrFail();
        $maker = app(InvitationMaker::class);
        $template = $this->template($config);
        if (! InvitationTemplateCatalog::ready($template)) {
            throw ActionFailed::permanent(__('Repair the template servers and libraries before creating invitations.'));
        }
        [$settings, $pivot] = $maker->setupOf($template);
        [$invitation, $code] = $maker->create(['label' => mb_substr($member->name, 0, 60), 'max_uses' => 1, 'expires_at' => now()->addDays((int) $config['days'])] + $settings, $pivot, null);
        $sent = collect($maker->send($invitation, $code, $member->email, $member->discord_id, null));
        if (! $sent->contains('ok', true)) {
            // Permanent: trying again would make another valid invitation each time.
            throw ActionFailed::permanent(__('Invitation #:id was made but could not be sent: :reason', ['id' => $invitation->id, 'reason' => (string) ($sent->first()['text'] ?? '')]));
        }

        return ['summary' => __('Invitation sent to :name', ['name' => $member->name]), 'data' => ['invitation' => $invitation->id]];
    }

    public function preview(RunContext $context, array $config): string
    {
        $member = $context->memberOrFail();
        $template = $this->template($config);

        return __('Would send :name an invitation from ":template" (:servers)', ['name' => $member->name, 'template' => $template->label ?? '#'.$template->id,
            'servers' => $template->mediaServers()->pluck('name')->implode(', ')]);
    }
}
