<?php

namespace App\Http\Controllers;

use App\Models\SentMail;
use App\Models\User;
use App\Services\Audit;
use App\Services\Imap;
use App\Services\MailLog;
use App\Services\MailTexts;
use App\Services\SiteMail;
use App\Services\SiteSettings;
use App\Support\AdminRole;
use App\Support\Permission;
use App\Support\StudioLayout;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

final class AdminMailController
{
    private const MAIL_FIELDS = [
        'mail_enabled' => ['Send mail', 'checkbox'],
        'mail_host' => ['SMTP server', 'text', 190],
        'mail_port' => ['SMTP port', 'number', 65535],
        'mail_encryption' => ['Encryption', 'select', ['tls' => 'STARTTLS (587)', 'ssl' => 'SSL/TLS (465)', 'none' => 'None']],
        'mail_username' => ['User name', 'text', 190],
        'mail_password' => ['SMTP password', 'password', 500],
        'mail_from_address' => ['From address', 'email', 190],
        'mail_from_name' => ['From name', 'text', 100],
        'mail_signature' => ['Signature', 'textarea', 500],
        'mail_footer' => ['Footer', 'text', 200],
        'monthly_report' => ['Email full admins a report on the first of every month', 'checkbox'],
        'mail_log_days' => ['Mail log retention (days)', 'number', 365],
        'imap_enabled' => ['Read replies from the mailbox', 'checkbox'],
        'imap_host' => ['IMAP server', 'text', 190],
        'imap_port' => ['IMAP port', 'number', 65535],
        'imap_encryption' => ['Encryption', 'select', ['ssl' => 'SSL/TLS (993)', 'tls' => 'STARTTLS (143)']],
        'imap_folder' => ['Folder', 'text', 100],
        'imap_username' => ['User name', 'text', 190],
        'imap_password' => ['IMAP password', 'password', 500],
    ];

    public function show(Request $request, SiteSettings $settings): Response
    {
        $admin = $this->admin($request);

        return Inertia::render('AdminMailSettings', StudioLayout::for($admin, 'mail') + $this->nav() + [
            'groups' => [
                ['title' => __('Sending (SMTP)'), 'help' => __('Sends account emails, ticket updates and newsletters.'), 'action' => 'smtp',
                    'fields' => $this->fields($settings, array_slice(self::MAIL_FIELDS, 0, 8, true))],
                ['title' => __('Appearance and retention'), 'help' => __('The logo and accent come from Appearance. Set retention to 0 to turn off the mail log.'),
                    'fields' => $this->fields($settings, array_slice(self::MAIL_FIELDS, 8, 4, true))],
                ['title' => __('Replies (IMAP)'), 'help' => __('Use a dedicated Clubarr mailbox. Clubarr reads unread messages and accepts replies from the ticket’s email address.'), 'action' => 'imap',
                    'fields' => $this->fields($settings, array_slice(self::MAIL_FIELDS, 12, null, true))],
            ],
            'saveUrl' => route('filament.admin.studio.mail.save'),
        ]);
    }

    public function save(Request $request, SiteSettings $settings): RedirectResponse
    {
        $admin = $this->admin($request);
        $rules = [
            'action' => ['required', Rule::in(['save', 'smtp', 'imap'])],
            'mail_host' => ['required_if:mail_enabled,true,1', 'nullable', 'string', 'max:190'],
            'mail_port' => ['required_if:mail_enabled,true,1', 'nullable', 'integer', 'min:1', 'max:65535'],
            'mail_from_address' => ['required_if:mail_enabled,true,1', 'nullable', 'email', 'max:190'],
            'imap_host' => ['required_if:imap_enabled,true,1', 'nullable', 'string', 'max:190'],
            'imap_port' => ['required_if:imap_enabled,true,1', 'nullable', 'integer', 'min:1', 'max:65535'],
            'imap_username' => ['required_if:imap_enabled,true,1', 'nullable', 'string', 'max:190'],
            'imap_folder' => ['nullable', 'string', 'max:100', 'regex:/^[\w .\/-]+$/'],
        ];
        foreach (self::MAIL_FIELDS as $id => $field) {
            $rules[$id] ??= match ($field[1]) {
                'checkbox' => ['boolean'],
                'select' => ['nullable', Rule::in(array_keys($field[2]))],
                'number' => ['nullable', 'integer', 'min:0', 'max:'.$field[2]],
                default => ['nullable', 'string', 'max:'.$field[2]],
            };
        }
        $data = $request->validate($rules);
        $this->store($settings, array_intersect_key($data, self::MAIL_FIELDS));
        $notice = __('Mail settings saved.');
        if ($data['action'] !== 'save') {
            try {
                if ($data['action'] === 'smtp') {
                    app(SiteMail::class)->apply();
                    Mail::raw(__('This is a test from :site. Mail works.', ['site' => $settings->get('site_name')]), fn ($mail) => $mail->to($admin->email)->subject(__('Test mail')));
                    MailLog::clearDeliveryFailure();
                    $notice = __('Test mail sent to :email.', ['email' => $admin->email]);
                } else {
                    $notice = __('The mailbox works: :count unread.', ['count' => app(Imap::class)->test()]);
                }
            } catch (Throwable) {
                if ($data['action'] === 'smtp') {
                    MailLog::deliveryFailed();
                }
                Inertia::flash('problem', $data['action'] === 'smtp' ? __('The test mail could not be sent. Check the SMTP settings.') : __('Could not read the mailbox. Check the IMAP settings.'));
            }
        }
        Inertia::flash('notice', $notice);

        return to_route('filament.admin.studio.mail');
    }

    public function texts(Request $request, SiteSettings $settings): Response
    {
        $admin = $this->admin($request);
        $site = $settings->get('site_name');
        $defaults = [
            'welcome' => [__('Welcome to :site', ['site' => $site]), __('Your account is ready. On your page you see your servers, how to open them, and your user name.')],
            'ending_soon' => [__('Your access to :site ends soon', ['site' => $site]), __('Your access ends on :date. Want to keep watching? Ask the person who invited you.', ['date' => '{date}'])],
            'ended' => [__('Your access to :site has ended', ['site' => $site]), __('Your access has ended and your users on the servers are paused. If you get a new invitation, open it while signed in and you are back.')],
            'request_ready' => [__('Ready to watch: :title', ['title' => '{title}']), __(':title has content ready to watch on :server.', ['title' => '{title}', 'server' => '{server}'])],
        ];
        $groups = [];
        foreach (MailTexts::mails() as $key => $mail) {
            $fields = $this->fields($settings, ['mail_text_'.$key.'_subject' => ['Subject', 'text', 150], 'mail_text_'.$key.'_body' => ['Text', 'textarea', 3000]]);
            $fields[0]['placeholder'] = $defaults[$key][0];
            $fields[1]['placeholder'] = $defaults[$key][1];
            $groups[] = ['title' => $mail['label'], 'help' => __('You can use :vars. Start a new paragraph with an empty line.', [
                'vars' => implode(', ', array_map(fn (string $var) => '{'.$var.'}', $mail['vars'])),
            ]), 'fields' => $fields, 'previewVars' => array_intersect_key([
                'name' => __('Example member'), 'site' => (string) $site, 'date' => now()->addWeek()->toDateString(),
                'title' => __('Example movie'), 'server' => __('Example server'),
            ], array_flip($mail['vars']))];
        }

        return Inertia::render('AdminMailSettings', StudioLayout::for($admin, 'mail-texts') + $this->nav() + [
            'groups' => $groups, 'saveUrl' => route('filament.admin.studio.mail-texts.save'),
        ]);
    }

    public function saveTexts(Request $request, SiteSettings $settings): RedirectResponse
    {
        $this->admin($request);
        $rules = [];
        foreach (MailTexts::keys() as $id) {
            $rules[$id] = ['nullable', 'string', str_ends_with($id, '_subject') ? 'max:150' : 'max:3000'];
        }
        $this->store($settings, $request->validate($rules));
        Inertia::flash('notice', __('Mail texts saved.'));

        return to_route('filament.admin.studio.mail-texts');
    }

    public function log(Request $request): Response
    {
        $admin = $this->admin($request);
        $search = mb_substr($request->string('q')->trim()->value(), 0, 150);
        $kind = mb_substr($request->string('kind')->value(), 0, 100);
        $member = $request->integer('member');
        $oldest = $request->boolean('oldest');
        $mail = SentMail::query()->select(['id', 'to', 'subject', 'kind', 'created_at'])
            ->selectRaw('(html is not null or text is not null) as has_words')
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $row) => $row->where('subject', 'like', '%'.$search.'%')->orWhere('to', 'like', '%'.$search.'%')))
            ->when($kind !== '', fn (Builder $query) => $query->where('kind', $kind))
            ->when($member > 0, fn (Builder $query) => $query->where('user_id', $member))
            ->orderBy('created_at', $oldest ? 'asc' : 'desc')->orderBy('id', $oldest ? 'asc' : 'desc')->paginate(25)->withQueryString()
            ->through(fn (SentMail $entry) => [
                'id' => $entry->id, 'to' => $entry->to, 'subject' => $entry->subject, 'kind' => $entry->kindLabel(),
                'when' => $entry->created_at?->translatedFormat('j M Y, H:i'), 'hasWords' => (bool) $entry->getAttribute('has_words'),
                'previewUrl' => route('filament.admin.studio.mail-log.preview', $entry),
                'resendUrl' => route('filament.admin.studio.mail-log.resend', $entry),
            ]);

        return Inertia::render('AdminMailLog', StudioLayout::for($admin, 'mail-log') + $this->nav() + [
            'entries' => $mail, 'filters' => ['q' => $search, 'kind' => $kind, 'member' => $member ?: '', 'oldest' => $oldest],
            'members' => User::whereIn('id', SentMail::query()->select('user_id')->whereNotNull('user_id'))->orderBy('name')->pluck('name', 'id'),
            'kinds' => SentMail::query()->distinct()->whereNotNull('kind')->pluck('kind')->mapWithKeys(fn (string $key) => [$key => (new SentMail(['kind' => $key]))->kindLabel()]),
        ]);
    }

    public function preview(Request $request, SentMail $mail): JsonResponse
    {
        $this->admin($request);
        abort_if($mail->html === null && $mail->text === null, 404);

        return response()->json(['subject' => $mail->subject, 'html' => $mail->html, 'text' => $mail->text]);
    }

    public function resend(Request $request, SentMail $mail, MailLog $log): RedirectResponse
    {
        $this->admin($request);
        abort_if($mail->html === null && $mail->text === null, 404);
        try {
            $log->resend($mail);
            Audit::log('mail.resent', $mail->user, ['to' => $mail->to, 'subject' => $mail->subject]);
            Inertia::flash('notice', __('Sent to :email.', ['email' => $mail->to]));
        } catch (Throwable) {
            Inertia::flash('problem', __('The mail could not be sent.'));
        }

        return back();
    }

    /** @param array<string, array{0: string, 1: string, 2?: int|array<string, string>}> $definitions */
    private function fields(SiteSettings $settings, array $definitions): array
    {
        $fields = [];
        foreach ($definitions as $id => [$label, $type]) {
            $limit = $definitions[$id][2] ?? null;
            $value = $settings->get($id);
            $fields[] = ['id' => $id, 'label' => __($label), 'type' => $type, 'max' => is_int($limit) ? $limit : null,
                'options' => is_array($limit) ? $limit : [], 'secret' => $type === 'password', 'stored' => $type === 'password' && filled($value),
                'value' => match ($type) {
                    'password' => '',
                    'checkbox' => $value === '1',
                    default => $value ?? '',
                }];
        }

        return $fields;
    }

    private function store(SiteSettings $settings, array $data): void
    {
        $values = collect($data)->reject(fn ($value, string $key) => in_array($key, SiteSettings::SECRET, true) && blank($value))
            ->map(fn ($value) => is_bool($value) ? ($value ? '1' : '0') : trim((string) $value))->all();
        $settings->set($values);
        Audit::log('settings.saved', null, ['keys' => array_keys($values)]);
    }

    public static function nav(): array
    {
        return ['mailLinks' => [
            ['id' => 'mail', 'label' => __('Mail settings'), 'url' => route('filament.admin.studio.mail')],
            ['id' => 'mail-texts', 'label' => __('Mail texts'), 'url' => route('filament.admin.studio.mail-texts')],
            ['id' => 'newsletters', 'label' => __('Newsletters'), 'url' => route('filament.admin.studio.newsletters')],
            ['id' => 'mail-log', 'label' => __('Mail log'), 'url' => route('filament.admin.studio.mail-log')],
        ]];
    }

    private function admin(Request $request, string $permission = Permission::MAIL): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && AdminRole::can($user, $permission), 403);

        return $user;
    }
}
