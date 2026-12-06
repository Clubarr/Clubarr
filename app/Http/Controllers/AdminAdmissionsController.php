<?php

namespace App\Http\Controllers;

use App\Models\AccessRequest;
use App\Models\Invitation;
use App\Models\MediaServer;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Services\Applications;
use App\Services\Audit;
use App\Services\SiteSettings;
use App\Services\Waitlist;
use App\Support\AdminRole;
use App\Support\Permission;
use App\Support\StudioLayout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Throwable;

final class AdminAdmissionsController
{
    public function applications(Request $request): Response
    {
        $admin = $this->admin($request);
        $statuses = ['pending' => __('Waiting'), 'approved' => __('Invited'), 'declined' => __('Declined')];
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', Rule::in(['all', ...array_keys($statuses)])],
            'application_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $applicationId = isset($data['application_id']) ? (int) $data['application_id'] : null;
        $status = $applicationId === null ? ($data['status'] ?? 'all') : 'all';
        $search = trim($data['search'] ?? '');
        $records = AccessRequest::with(['renewing:id,label,code_hint', 'ticket:id,access_request_id', 'invitation.mediaServers'])
            ->when($applicationId !== null, fn ($query) => $query->whereKey($applicationId))
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->when($search !== '', fn ($query) => $query->where(fn ($matches) => $matches
                ->where('name', 'like', '%'.$search.'%')->orWhere('email', 'like', '%'.$search.'%')))
            ->latest('id')->paginate(20)->withQueryString();
        $serverIds = $records->getCollection()->flatMap(fn (AccessRequest $entry) => $entry->server_ids ?? [])->unique()->all();
        $servers = MediaServer::whereKey($serverIds)->pluck('name', 'id');
        $defaultTemplate = (int) app(SiteSettings::class)->get('apply_template_id');

        return Inertia::render('AdminAdmissions', StudioLayout::for($admin, 'admin-applications') + [
            'statuses' => $statuses, 'status' => $status, 'search' => $search, 'focused' => $applicationId !== null,
            'templates' => Invitation::where('is_template', true)->orderBy('label')->get(['id', 'label'])
                ->map(fn (Invitation $template) => ['id' => $template->id, 'name' => $template->label ?: __('Template #:id', ['id' => $template->id])]),
            'records' => $records->through(fn (AccessRequest $entry) => [
                'id' => $entry->id, 'name' => $entry->name, 'email' => $entry->email, 'status' => $entry->status,
                'time' => $entry->created_at?->diffForHumans(), 'decided' => $entry->decided_at?->diffForHumans(),
                'message' => $entry->message, 'answers' => $entry->answers ?? [], 'package' => $entry->package,
                'servers' => $servers->only($entry->server_ids ?? [])->values(),
                'template' => $entry->template_id ?? ($defaultTemplate ?: null),
                'renewal' => $entry->renew_of !== null,
                'original' => $entry->renewing->label ?? $entry->renewing?->code_hint,
                'ticketUrl' => $entry->ticket === null ? null : route('filament.admin.studio.tickets.show', $entry->ticket),
                'inviteUrl' => $entry->invitation_id === null ? null : route('filament.admin.studio.invitations.detail', $entry->invitation_id),
                'inviteProblem' => $entry->invitation?->problem(),
                'emailPending' => $entry->status === 'approved' && $entry->invitation?->sent_at === null && $entry->invitation_id !== null,
                'retryEmail' => $entry->status === 'approved' && $entry->invitation?->sent_at === null
                    && $entry->invitation?->isUsable() && $entry->invitation->getRawOriginal('code_secret') !== null
                    && app(SiteSettings::class)->get('mail_enabled') === '1',
                'actionUrl' => route('filament.admin.studio.applications.decide', $entry),
                'removeUrl' => route('filament.admin.studio.applications.remove', $entry),
            ]),
        ]);
    }

    public function waitingList(Request $request): Response
    {
        $admin = $this->admin($request);
        $statuses = ['waiting' => __('Waiting'), 'review' => __('Needs approval'), 'invited' => __('Invited'), 'joined' => __('Joined'), 'expired' => __('Not used')];
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'server' => ['nullable', 'integer', Rule::exists('media_servers', 'id')],
            'status' => ['nullable', Rule::in(['all', ...array_keys($statuses)])],
        ]);
        $status = $data['status'] ?? 'all';
        $search = trim($data['search'] ?? '');
        $template = Waitlist::template();
        $records = WaitlistEntry::with(['mediaServer:id,name', 'invitation.mediaServers'])
            ->when(isset($data['server']), fn ($query) => $query->where('media_server_id', $data['server']))
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->when($search !== '', fn ($query) => $query->where(fn ($matches) => $matches
                ->where('name', 'like', '%'.$search.'%')->orWhere('email', 'like', '%'.$search.'%')))
            ->orderByDesc('priority')->orderByRaw('COALESCE(queued_at, created_at)')->orderBy('id')->paginate(20)->withQueryString();

        return Inertia::render('AdminAdmissions', StudioLayout::for($admin, 'admin-waitlist') + [
            'statuses' => $statuses, 'status' => $status, 'search' => $search,
            'waitingEnabled' => $template !== null && $template->mediaServers->isNotEmpty(),
            'queueServers' => MediaServer::orderBy('name')->get(['id', 'name']),
            'queueServer' => isset($data['server']) ? (int) $data['server'] : null,
            'waitingAutoInvite' => Waitlist::autoInviteEnabled(),
            'waitingSettingsUrl' => AdminRole::can($admin, Permission::SETTINGS) ? route('filament.admin.studio.automation') : null,
            'records' => $records->through(fn (WaitlistEntry $entry) => [
                'id' => $entry->id, 'name' => $entry->name, 'email' => $entry->email, 'status' => $entry->status,
                'queue' => $entry->mediaServer->name ?? ($entry->queue_key === 'shared' ? __('Shared queue') : __('Server no longer available')),
                'returning' => $entry->returning_user_id !== null, 'priority' => $entry->priority,
                'deliveryFailed' => $entry->delivery_failed_at?->diffForHumans(),
                'time' => ($entry->queued_at ?? $entry->created_at)?->diffForHumans(), 'decided' => $entry->invited_at?->diffForHumans(),
                'inviteUrl' => $entry->invitation_id === null ? null : route('filament.admin.studio.invitations.detail', $entry->invitation_id),
                'heldUntil' => $entry->status === 'invited' && $entry->invitation?->isUsable()
                    ? $entry->invitation->expires_at?->translatedFormat('j M Y, H:i') : null,
                'inviteProblem' => $entry->status === 'invited' ? $entry->invitation?->problem() : null,
                'actionUrl' => route('filament.admin.studio.waitlist.invite', $entry),
                'removeUrl' => route('filament.admin.studio.waitlist.remove', $entry),
            ]),
        ]);
    }

    public function decide(Request $request, AccessRequest $application, Applications $applications): RedirectResponse
    {
        $this->admin($request);
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'renew', 'decline', 'retry-email'])],
            'template' => ['exclude_unless:decision,approve', 'required', 'integer', Rule::exists('invitations', 'id')->where('is_template', true)],
            'reason' => ['exclude_unless:decision,decline', 'nullable', 'string', 'max:1000'],
        ]);

        return $this->withApplication($application, function (AccessRequest $current) use ($data, $applications): string {
            if ($data['decision'] === 'retry-email') {
                $invitation = $current->invitation;
                if ($current->status !== 'approved' || $invitation === null || $invitation->sent_at !== null
                    || ! $invitation->isUsable() || ($code = $invitation->code()) === null) {
                    return __('This invitation is no longer available for an email retry.');
                }

                return $applications->sendApproval($current, $invitation, $code) ? __('Invitation sent.')
                    : __('The invitation email could not be sent. Check the email settings and retry.');
            }
            if ($current->status !== 'pending') {
                return __('This application has already been decided.');
            }
            if ($data['decision'] === 'decline') {
                $applications->decline($current, $data['reason'] ?? null);

                return __('Application declined.');
            }
            if ($data['decision'] === 'renew' && $current->renew_of !== null) {
                if ($current->renewing?->revoked_at !== null) {
                    return __('The original invitation was withdrawn.');
                }
                $applications->approveRenewal($current);
            } elseif ($data['decision'] === 'approve' && $current->renew_of === null) {
                $template = Invitation::where('is_template', true)->findOrFail($data['template']);
                $applications->approve($current, $template);
            } else {
                return __('This action is unavailable for the application.');
            }

            Inertia::flash('admissionInvitation', route('filament.admin.studio.invitations.detail', $current->invitation_id));

            return $current->invitation?->sent_at !== null
                ? __('Invitation sent.')
                : __('Invitation created. Open it to copy the link or retry email delivery.');
        });
    }

    public function removeApplication(Request $request, AccessRequest $application): RedirectResponse
    {
        $this->admin($request);

        return $this->withApplication($application, function (AccessRequest $current): string {
            $current->delete();
            Audit::log('access.removed', null, ['name' => $current->name]);

            return __('Application deleted.');
        });
    }

    public function inviteWaiting(Request $request, WaitlistEntry $entry, Waitlist $waitlist): RedirectResponse
    {
        $this->admin($request);
        $template = Waitlist::template();
        if ($template === null || $template->mediaServers->isEmpty()) {
            return $this->done(__('Choose an invitation with media servers in waiting list settings first.'));
        }
        try {
            $sent = $waitlist->invite($entry, $template);

            return $this->done($sent ? __('Invitation sent.') : __('The invitation could not be issued. Check whether the entry is eligible and its servers have room.'));
        } catch (Throwable $error) {
            report($error);

            return $this->done(__('Could not send the invitation. Check the entry and email settings.'));
        }
    }

    public function removeWaiting(Request $request, WaitlistEntry $entry): RedirectResponse
    {
        $this->admin($request);
        if ($entry->status === 'invited' && $entry->invitation?->uses === 0) {
            Invitation::whereKey($entry->invitation_id)->where('uses', 0)->update(['revoked_at' => now()]);
        }
        $entry->delete();
        Audit::log('waitlist.removed', null, ['email' => $entry->email]);

        return $this->done(__('Waiting list entry deleted.'));
    }

    private function withApplication(AccessRequest $application, callable $action): RedirectResponse
    {
        $lock = Cache::lock('clubarr:admin-application:'.$application->id, 120);
        if (! $lock->get()) {
            return $this->done(__('Another administrator is handling this application.'));
        }
        try {
            $current = $application->fresh();

            return $this->done($current === null ? __('This application has been deleted.') : $action($current));
        } catch (RuntimeException $error) {
            report($error);

            return $this->done(__('Could not complete the application action. Refresh and check its status.'));
        } finally {
            $lock->release();
        }
    }

    private function done(string $notice): RedirectResponse
    {
        Inertia::flash('notice', $notice);

        return back(303);
    }

    private function admin(Request $request): User
    {
        $admin = $request->user();
        abort_unless($admin instanceof User && $admin->is_admin, 403);

        return $admin;
    }
}
