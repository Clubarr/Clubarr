<?php

namespace App\Services;

use App\Models\AccessRequest;
use App\Models\ClubPost;
use App\Models\ExtensionRequest;
use App\Models\Invitation;
use App\Models\MediaRequest;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Models\Wish;
use App\Support\AdminRole;
use App\Support\Permission;

final class NavigationBadges
{
    public function __construct(private TicketReads $reads) {}

    /** @return array<string, int|string|null> */
    public function for(User $viewer, bool $staff): array
    {
        if (! $staff || ! $viewer->is_admin) {
            $unread = $this->reads->unreadTickets($viewer, false);

            return [
                'help' => $unread,
                'helpLink' => match ($unread) {
                    0 => null,
                    1 => route('filament.app.studio.help', ['ticket' => $this->reads->unreadTicketIds($viewer, false)->value('message.ticket_id')]),
                    default => route('filament.app.studio.help', ['unread' => 1]),
                },
                'requests' => app(Requests::class)->unreadReady($viewer),
            ];
        }

        $tickets = $this->reads->unreadTickets($viewer, true);
        $extensions = ExtensionRequest::query()->where('status', 'pending')->whereHas('user', fn ($query) => $query->where('is_admin', false))->count();
        $wishes = Wish::query()->where('status', 'open')->whereDoesntHave('mediaRequest', fn ($query) => $query
            ->whereIn('status', [...MediaRequest::ACTIVE, 'available']))->count();
        $reports = ClubPost::query()->where('reports', '>', 0)->count();
        $applications = AccessRequest::query()->where('status', 'pending')->count();
        $waitlist = WaitlistEntry::query()->whereIn('status', ['waiting', 'review'])->count();

        return [
            'tickets' => $tickets, 'extensions' => $extensions, 'wishes' => $wishes, 'reports' => $reports,
            'ticketsLink' => match ($tickets) {
                0 => null,
                1 => ($id = $this->reads->unreadTicketIds($viewer, true)->value('message.ticket_id')) !== null
                    ? route('filament.admin.studio.tickets.show', $id) : null,
                default => route('filament.admin.studio.tickets', ['status' => 'unread']),
            },
            'applications' => $applications, 'waitlist' => $waitlist,
            'admin-tickets' => $tickets + $extensions + $wishes + $reports,
            'admin-applications' => $applications + $waitlist,
            'invitations' => Invitation::query()->where('awaiting_approval', true)->whereNull('revoked_at')->count(),
            'request-settings' => AdminRole::can($viewer, Permission::INTEGRATIONS) ? MediaRequest::query()->whereNotNull('arr_title_id')
                ->whereNotNull('last_error')->whereIn('status', MediaRequest::ACTIVE)->count() : 0,
        ];
    }
}
