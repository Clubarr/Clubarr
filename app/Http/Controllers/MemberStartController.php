<?php

namespace App\Http\Controllers;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Models\ServerAccount;
use App\Models\User;
use App\Services\MemberOnboarding;
use App\Services\SiteSettings;
use App\Services\WizardSteps;
use App\Support\StudioLayout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final class MemberStartController
{
    public function show(Request $request, WizardSteps $guides, SiteSettings $settings, MemberOnboarding $onboarding): Response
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
                    'openUrl' => $account->mediaServer->is_enabled && ! $member->hasAccessExpired() && $member->disabled_at === null ? $account->mediaServer->openUrl() : null,
                    'watchUrl' => $account->mediaServer->is_enabled && ! $member->hasAccessExpired() && $member->disabled_at === null && $account->status === AccountStatus::Active ? $account->mediaServer->watchUrl() : null,
                    'claimUrl' => $account->mediaServer->is_enabled && ! $member->hasAccessExpired() && $member->disabled_at === null && $account->status === AccountStatus::Pending && preg_match('#^https?://#i', (string) $account->claim_url) === 1 ? $account->claim_url : null,
                    'username' => $account->remote_username,
                ]),
            'helpText' => $settings->get('help_text'),
            'onboarding' => $onboarding->state($member, $serverIds ?: null) + ['save' => route('filament.app.studio.start.progress')],
        ]);
    }

    /** The device the member chose and the steps they ticked off; only their own. */
    public function progress(Request $request, MemberOnboarding $onboarding): RedirectResponse
    {
        /** @var User $member */
        $member = $request->user();
        $data = $request->validate([
            'device' => ['sometimes', 'nullable', Rule::in(MemberOnboarding::DEVICES)],
            'done' => ['sometimes', 'array', 'max:3'],
            'done.*' => [Rule::in(MemberOnboarding::TICKED)],
        ]);
        $onboarding->record($member, $data);

        return back();
    }
}
