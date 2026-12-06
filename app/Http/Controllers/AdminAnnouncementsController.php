<?php

namespace App\Http\Controllers;

use App\Jobs\SendAnnouncement;
use App\Models\Announcement;
use App\Models\MediaServer;
use App\Models\User;
use App\Services\Audit;
use App\Services\DiscordSync;
use App\Services\SiteSettings;
use App\Support\StudioLayout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class AdminAnnouncementsController
{
    public function index(Request $request): Response
    {
        /** @var User $admin */
        $admin = $request->user();
        $records = Announcement::with('mediaServer:id,name')->latest('id')->paginate(20)
            ->through(fn (Announcement $entry) => $entry->only(['id', 'title', 'body', 'by_mail', 'by_discord', 'as_banner', 'mailed', 'discorded']) + [
                'server' => $entry->mediaServer->name ?? null, 'sent' => $entry->sent_at?->diffForHumans(),
                'banner' => ! $entry->as_banner ? null : ($entry->banner_until?->translatedFormat('j M Y, H:i') ?? __('Until ended')),
                'endUrl' => $entry->as_banner && ($entry->banner_until === null || $entry->banner_until->isFuture())
                    ? route('filament.admin.studio.announcements.end', $entry) : null,
                'removeUrl' => route('filament.admin.studio.announcements.remove', $entry),
            ]);

        return Inertia::render('AdminAnnouncements', StudioLayout::for($admin, 'announcements') + [
            'records' => $records, 'servers' => MediaServer::orderBy('name')->get(['id', 'name']),
            'mail' => app(SiteSettings::class)->get('mail_enabled') === '1', 'discord' => app(DiscordSync::class)->enabled(),
            'bannerDefault' => now()->addDays(3)->startOfHour()->format('Y-m-d\TH:i'),
            'createUrl' => route('filament.admin.studio.announcements.store'),
            'showComposer' => $request->routeIs('filament.admin.studio.announcements.create'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'], 'body' => ['required', 'string', 'max:4000'],
            'media_server_id' => ['nullable', 'integer', 'exists:media_servers,id'],
            'by_mail' => ['boolean'], 'by_discord' => ['boolean'], 'as_banner' => ['boolean'],
            'banner_until' => ['exclude_unless:as_banner,true', 'nullable', 'date_format:Y-m-d\TH:i', 'after:now'],
        ]);
        $data['by_mail'] = ! empty($data['by_mail']) && app(SiteSettings::class)->get('mail_enabled') === '1';
        $data['by_discord'] = ! empty($data['by_discord']) && app(DiscordSync::class)->enabled();
        if (! $data['by_mail'] && ! $data['by_discord'] && empty($data['as_banner'])) {
            throw ValidationException::withMessages(['by_mail' => __('Choose at least one available delivery channel.')]);
        }
        $entry = new Announcement($data);
        $entry->forceFill(['created_by' => $request->user()?->id])->save();
        $count = $entry->recipients()->count();
        Audit::log('message.sent', $entry, ['title' => $entry->title, 'members' => $count]);
        if ($entry->by_mail || $entry->by_discord) {
            SendAnnouncement::dispatch($entry->id);
        } else {
            $entry->forceFill(['sent_at' => now(), 'finished_at' => now()])->save();
        }
        Inertia::flash('notice', trans_choice('Message saved for one member.|Message saved for :count members.', $count));

        return to_route('filament.admin.studio.announcements');
    }

    public function end(Announcement $announcement): RedirectResponse
    {
        if ($announcement->as_banner && ($announcement->banner_until === null || $announcement->banner_until->isFuture())) {
            $announcement->update(['banner_until' => now()]);
            Audit::log('message.banner_ended', $announcement);
        }
        Inertia::flash('notice', __('Banner ended.'));

        return back(303);
    }

    public function remove(Announcement $announcement): RedirectResponse
    {
        $announcement->delete();
        Audit::log('message.deleted', null, ['title' => $announcement->title]);
        Inertia::flash('notice', __('Message deleted.'));

        return back(303);
    }
}
