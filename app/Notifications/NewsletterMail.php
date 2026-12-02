<?php

namespace App\Notifications;

use App\Http\Controllers\NewsletterUnsubscribeController;
use App\Models\Newsletter;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Symfony\Component\Mime\Email;

/** A newsletter, with a link (and a header for mail programs) to leave it. */
class NewsletterMail extends Notification
{
    /** @param list<array{title: string, year: int|null, server: string}> $new */
    public function __construct(private Newsletter $newsletter, private array $new = []) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        /** @var User $notifiable */
        $leave = NewsletterUnsubscribeController::url($notifiable);
        $mail = (new MailMessage)->subject(app(SiteSettings::class)->get('site_name').': '.$this->newsletter->subject)
            ->greeting(__('Hi :name,', ['name' => $notifiable->name]));
        foreach (preg_split('/\R{2,}/', trim($this->newsletter->body)) ?: [] as $paragraph) {
            $mail->line($paragraph);
        }
        if ($this->new !== []) {
            $mail->line('**'.__('New this month').'**');
            foreach ($this->new as $item) {
                $mail->line('• '.$item['title'].($item['year'] ? ' ('.$item['year'].')' : ''));
            }
        }

        return $mail->line(__('You get this because you asked for the newsletter. [Unsubscribe](:url)', ['url' => $leave]))
            ->withSymfonyMessage(function (Email $message) use ($leave) {
                $message->getHeaders()->addTextHeader('List-Unsubscribe', '<'.$leave.'>');
                $message->getHeaders()->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
            });
    }
}
