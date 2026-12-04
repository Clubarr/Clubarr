<?php

namespace App\Http\Controllers;

use App\Models\Invitation;
use App\Models\User;
use App\Services\MemberInvites;
use App\Services\SiteSettings;
use App\Support\StudioLayout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

final class MemberInvitationsController
{
    public function show(Request $request, SiteSettings $settings): Response
    {
        /** @var User $member */
        $member = $request->user();
        abort_unless(MemberInvites::allowed($member), 403);

        return Inertia::render('MemberInvitations', StudioLayout::for($member, 'invite') + [
            'remaining' => MemberInvites::remaining($member),
            'validDays' => MemberInvites::VALID_DAYS,
            'mailEnabled' => $settings->get('mail_enabled') === '1',
            'storeUrl' => route('filament.app.studio.invite.store'),
            'invitations' => Invitation::where('created_by', $member->id)->where('by_member', true)
                ->with(['accounts.user', 'mediaServers'])->latest()->limit(20)->get()->map(static function (Invitation $invitation): array {
                    $joined = $invitation->accounts->pluck('user.name')->filter()->unique()->implode(', ');

                    return [
                        'id' => $invitation->id,
                        'label' => $invitation->label,
                        'date' => $invitation->created_at?->translatedFormat('j M'),
                        'expiry' => $invitation->expires_at?->translatedFormat('j M Y, H:i'),
                        'servers' => $invitation->mediaServers->pluck('name'),
                        'joined' => $joined !== '',
                        'status' => match (true) {
                            $joined !== '' => __('Joined: :name', ['name' => $joined]),
                            $invitation->awaiting_approval => __('Awaiting approval'),
                            $invitation->revoked_at !== null => __('Withdrawn'),
                            $invitation->isUsable() => __('Waiting'),
                            default => __('Expired'),
                        },
                    ];
                }),
        ]);
    }

    public function store(Request $request, MemberInvites $invites, SiteSettings $settings): RedirectResponse
    {
        /** @var User $member */
        $member = $request->user();
        abort_unless(MemberInvites::allowed($member), 403);
        $data = $request->validate([
            'email' => ['nullable', 'email', 'max:190'],
            'greeting' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            [$invitation, $code, $results] = $invites->invite($member, $settings->get('mail_enabled') === '1' ? ($data['email'] ?? null) : null, $data['greeting'] ?? null);
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages(['invitation' => $exception->getMessage()]);
        }

        Inertia::flash('memberInvitation', [
            'url' => route('filament.app.join', ['code' => $code]),
            'pending' => $invitation->awaiting_approval,
            'results' => $results,
        ]);

        return to_route('filament.app.studio.invite');
    }
}
