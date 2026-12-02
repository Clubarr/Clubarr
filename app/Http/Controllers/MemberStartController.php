<?php

namespace App\Http\Controllers;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Models\ServerAccount;
use App\Models\User;
use App\Services\SiteSettings;
use App\Services\WizardSteps;
use App\Support\StudioLayout;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class MemberStartController
{
    public function show(Request $request, WizardSteps $guides, SiteSettings $settings): Response
    {
        /** @var User $member */
        $member = $request->user();
        $invitation = $request->integer('invitation');
        $serverIds = $invitation > 0
            ? $member->serverAccounts()->where('invitation_id', $invitation)->pluck('media_server_id')->all()
            : [];

        return Inertia::render('MemberStart', StudioLayout::for($member, 'home') + [
            'guides' => $guides->forDisplay($member, $serverIds ?: null),
            'accounts' => $member->serverAccounts()->with('mediaServer')->whereIn('status', [AccountStatus::Active, AccountStatus::Pending])
                ->when($serverIds !== [], fn ($query) => $query->whereIn('media_server_id', $serverIds))
                ->orderBy('id')->get()->map(fn (ServerAccount $account) => [
                    'id' => $account->id,
                    'name' => $account->mediaServer->name,
                    'type' => $account->mediaServer->type->label(),
                    'plex' => $account->mediaServer->type === ServerType::Plex,
                    'pending' => $account->status === AccountStatus::Pending,
                    'apps' => $account->mediaServer->type->apps(),
                    'openUrl' => $account->mediaServer->openUrl(),
                    'watchUrl' => $account->mediaServer->watchUrl(),
                    'claimUrl' => $account->status === AccountStatus::Pending ? $account->claim_url : null,
                    'username' => $account->remote_username,
                ]),
            'helpText' => $settings->get('help_text'),
        ]);
    }
}
