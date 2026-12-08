<?php

namespace App\Services;

use App\Models\Invitation;

/** The admin catalogue and reuse actions must agree about current stored library selections. */
final class InvitationTemplateCatalog
{
    public static function inspect(Invitation $template): array
    {
        $template->loadMissing('mediaServers.libraries');
        $servers = [];
        $choices = [];
        $issues = [];
        if ($template->mediaServers->isEmpty()) {
            $issues[] = __('No media servers assigned.');
        }
        foreach ($template->mediaServers as $server) {
            $restricted = $template->libraryIdsFor($server);
            $libraries = $restricted === null ? collect() : $server->libraries->whereIn('external_id', $restricted);
            $missing = $restricted === null ? 0 : count($restricted) - $libraries->count();
            if (! $server->is_enabled) {
                $issues[] = __(':server is disabled.', ['server' => $server->name]);
            }
            if ($missing > 0) {
                $issues[] = __(':server has unavailable selected libraries.', ['server' => $server->name]);
            }
            $servers[] = [
                'name' => $server->name, 'type' => $server->type->label(), 'enabled' => $server->is_enabled,
                'all' => $restricted === null, 'libraries' => $libraries->pluck('name')->values()->all(), 'missing' => $missing,
            ];
            $choices[] = ['id' => $server->id, 'libraries' => $libraries->pluck('id')->values()->all()];
        }
        $rules = $template->only(['max_uses', 'access_days', 'max_streams', 'seerr_access', 'request_limit', 'member_group_id', 'wizard_bundle_id']);

        return [
            'id' => $template->id,
            'name' => $template->label ?: __('Template #:id', ['id' => $template->id]),
            'ready' => $issues === [],
            'issues' => $issues,
            'servers' => $servers,
            'rules' => $rules,
            'defaults' => $issues === [] ? $rules + ['greeting' => $template->greeting, 'servers' => $choices] : null,
            'edit' => route('filament.admin.studio.invitations.detail', $template),
        ];
    }
}
