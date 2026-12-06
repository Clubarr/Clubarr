<?php

namespace App\Http\Controllers;

use App\Jobs\SendNewsletter;
use App\Models\Newsletter;
use App\Models\User;
use App\Notifications\NewsletterMail;
use App\Services\Audit;
use App\Services\NewOnServers;
use App\Services\SiteMail;
use App\Services\SiteSettings;
use App\Support\AdminRole;
use App\Support\Permission;
use App\Support\StudioLayout;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

final class AdminNewsletterController
{
    private const EDITABLE = ['draft', 'scheduled'];

    public function index(Request $request): Response
    {
        $admin = $this->admin($request);
        $search = mb_substr($request->string('q')->trim()->value(), 0, 150);

        return Inertia::render('AdminNewsletters', StudioLayout::for($admin, 'newsletters') + AdminMailController::nav() + [
            'search' => $search, 'count' => SendNewsletter::recipients()->count(), 'createUrl' => route('filament.admin.studio.newsletters.create'),
            'entries' => Newsletter::query()->when($search !== '', fn (Builder $query) => $query->where('subject', 'like', '%'.$search.'%'))
                ->latest('id')->paginate(25)->withQueryString()->through(fn (Newsletter $item) => [
                    'id' => $item->id, 'subject' => $item->subject, 'status' => Newsletter::statuses()[$item->status] ?? $item->status,
                    'sendAt' => $item->send_at?->translatedFormat('j M Y, H:i'), 'sentAt' => $item->sent_at?->translatedFormat('j M Y, H:i'),
                    'recipients' => $item->recipients, 'editable' => in_array($item->status, self::EDITABLE, true),
                    'testable' => $item->status !== 'sent', 'deletable' => $item->status !== 'sending',
                    'editUrl' => route('filament.admin.studio.newsletters.edit', $item),
                    'actionUrl' => route('filament.admin.studio.newsletters.action', $item),
                    'deleteUrl' => route('filament.admin.studio.newsletters.remove', $item),
                ]),
        ]);
    }

    public function edit(Request $request, ?Newsletter $newsletter = null): Response
    {
        $admin = $this->admin($request);
        abort_if($newsletter !== null && ! in_array($newsletter->status, self::EDITABLE, true), 403);

        return Inertia::render('AdminNewsletter', StudioLayout::for($admin, 'newsletters') + AdminMailController::nav() + [
            'newsletter' => $newsletter === null ? null : [
                'subject' => $newsletter->subject, 'body' => $newsletter->body, 'include_new' => $newsletter->include_new,
                'send_at' => $newsletter->send_at?->format('Y-m-d\TH:i'),
            ],
            'timezone' => config('app.timezone'), 'count' => SendNewsletter::recipients()->count(),
            'saveUrl' => $newsletter === null ? route('filament.admin.studio.newsletters.store') : route('filament.admin.studio.newsletters.update', $newsletter),
        ]);
    }

    public function save(Request $request, ?Newsletter $newsletter = null): RedirectResponse
    {
        $admin = $this->admin($request);
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:150'], 'body' => ['required', 'string', 'max:10000'],
            'include_new' => ['required', 'boolean'], 'send_at' => ['nullable', 'date_format:Y-m-d\TH:i', 'after_or_equal:'.now()->startOfMinute()->format('Y-m-d H:i:s')],
        ]);
        $data['send_at'] ??= null;
        $data['status'] = $data['send_at'] === null ? 'draft' : 'scheduled';
        if ($newsletter === null) {
            Newsletter::create($data + ['created_by' => $admin->id]);
        } else {
            abort_unless(Newsletter::whereKey($newsletter->id)->whereIn('status', self::EDITABLE)->update($data) === 1, 403);
        }
        Inertia::flash('notice', __('Newsletter saved.'));

        return to_route('filament.admin.studio.newsletters');
    }

    public function action(Request $request, Newsletter $newsletter): RedirectResponse
    {
        $admin = $this->admin($request);
        $data = $request->validate(['action' => ['required', 'in:test,send']]);
        if ($data['action'] === 'test') {
            abort_if($newsletter->status === 'sent', 403);
            try {
                app(SiteMail::class)->apply();
                $items = $newsletter->include_new ? array_slice(app(NewOnServers::class)->addedSince($admin, now()->subMonth()), 0, 12) : [];
                $admin->notify(new NewsletterMail($newsletter, $items));
                Inertia::flash('notice', __('Test mail sent to :email.', ['email' => $admin->email]));
            } catch (Throwable) {
                Inertia::flash('problem', __('The test mail could not be sent.'));
            }
        } elseif (app(SiteSettings::class)->get('mail_enabled') !== '1') {
            Inertia::flash('problem', __('Set up mail first.'));
        } elseif (SendNewsletter::start($newsletter)) {
            Audit::log('newsletter.started', $newsletter, ['subject' => $newsletter->subject]);
            Inertia::flash('notice', __('Newsletter queued.'));
        } else {
            Inertia::flash('problem', __('This newsletter is already sending or has been sent.'));
        }

        return back();
    }

    public function remove(Request $request, Newsletter $newsletter): RedirectResponse
    {
        $this->admin($request);
        abort_unless(Newsletter::whereKey($newsletter->id)->where('status', '!=', 'sending')->delete() === 1, 403);
        Inertia::flash('notice', __('Newsletter removed.'));

        return back();
    }

    private function admin(Request $request, string $permission = Permission::MAIL): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && AdminRole::can($user, $permission), 403);

        return $user;
    }
}
