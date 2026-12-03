<?php

namespace App\Notifications;

use App\Enums\AccountStatus;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class RequestedMediaReady extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private int $requestId) {}

    /** @return list<string> */
    public function via(User $member): array
    {
        return ['mail'];
    }

    public function shouldSend(User $member, string $channel): bool
    {
        return $member->seerr_access && $member->hasActiveAccess() && app(SiteSettings::class)->get('mail_enabled') === '1'
            && $member->mediaRequests()->whereKey($this->requestId)->where('email_when_ready', true)->whereNotNull('ready_at')
                ->whereIn('media_server_id', $member->serverAccounts()->where('status', AccountStatus::Active)
                    ->whereHas('mediaServer', fn ($query) => $query->where('is_enabled', true))->select('media_server_id'))->exists();
    }

    public function toMail(User $member): MailMessage
    {
        $request = $member->mediaRequests()->findOrFail($this->requestId);

        return (new MailMessage)->subject(__('Ready to watch: :title', ['title' => $request->title]))
            ->line(__(':title has content ready to watch on :server.', ['title' => $request->title, 'server' => $request->server_name]))
            ->action(__('View request'), route('filament.app.studio.requests', ['historyServer' => $request->media_server_id]).'#request-'.$request->id);
    }
}
