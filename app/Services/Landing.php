<?php

namespace App\Services;

use App\Models\Maintenance;
use App\Models\MediaServer;
use App\Models\SiteImage;
use App\Models\SitePage;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Throwable;

/**
 * The public front page at the site's address, when the admin turns it on
 * (Site → Front page), built of blocks the admin puts in order, and the
 * admin's own pages. Off, the address goes to sign-in as before; signed-in
 * people never see it. Everything typed is escaped or safe Markdown; posters
 * never have titles and are shown only when the admin allows posters.
 */
class Landing
{
    public const BLOCKS = ['hero', 'text', 'image', 'posters', 'status', 'faq', 'buttons', 'join', 'pages'];

    public static function enabled(): bool
    {
        return app(SiteSettings::class)->get('landing_enabled') === '1';
    }

    public static function opensAt(string $key): ?Carbon
    {
        $value = app(SiteSettings::class)->get($key);

        return filled($value) ? Carbon::parse($value) : null;
    }

    public static function visible(): bool
    {
        return self::enabled() || self::opensAt('landing_opens_at')?->isFuture()
            || (Applications::acceptsApplications() && self::opensAt('apply_opens_at') !== null);
    }

    /** @return list<array{type: string, data: array<string, mixed>}> the blocks as set, or made from the settings of before */
    public static function blocks(): array
    {
        $s = app(SiteSettings::class);
        $stored = json_decode((string) $s->get('landing_blocks'), true);
        if (is_array($stored)) {
            return array_values(array_filter($stored, fn ($b) => is_array($b) && in_array($b['type'] ?? null, self::BLOCKS, true) && is_array($b['data'] ?? null)));
        }

        return array_values(array_filter([
            ['type' => 'hero', 'data' => ['title' => '', 'text' => (string) $s->get('landing_text'), 'logo' => true, 'buttons' => true, 'background' => 'none']],
            $s->get('landing_posters') === '1' ? ['type' => 'posters', 'data' => ['heading' => '', 'count' => '12']] : null,
            $s->get('landing_status') !== '0' ? ['type' => 'status', 'data' => ['heading' => '']] : null,
        ]));
    }

    /** @return array<string, mixed> for the front page view */
    public function data(): array
    {
        $site = self::opensAt('landing_opens_at');
        $applications = Applications::acceptsApplications() ? self::opensAt('apply_opens_at') : null;
        $prelaunch = $site?->isFuture() ?? false;
        $schedule = array_filter([
            __('Site opens') => $prelaunch ? $site : null,
            __('Applications open') => $applications?->isFuture() ? $applications : null,
        ]);

        return $this->common() + [
            'prelaunch' => $prelaunch || ! self::enabled(), 'schedule' => $schedule, 'serverTime' => now()->getTimestamp(),
            'applicationPending' => $applications?->isFuture() ?? false,
            'applicationScheduledOpen' => $applications !== null && ! $applications->isFuture(),
            'blocks' => $prelaunch || ! self::enabled() ? [] : array_values(array_filter(array_map(fn (array $b) => $this->prepare($b), self::blocks()))),
        ];
    }

    public function page(string $slug): Response
    {
        $page = SitePage::where('slug', $slug)->where('published', true)->first();
        abort_if($page === null, 404);

        return response()->view('site.page', $this->common() + ['page' => $page]);
    }

    /** @return array<string, mixed> what every public page has */
    private function common(): array
    {
        return [
            'site' => (string) app(SiteSettings::class)->get('site_name'),
            'logo' => Branding::logoUrl(),
            'color' => Theme::accentHex('public'),
            'theme' => Theme::current('public'),
            'font' => Theme::font('public'),
            'icon' => Theme::iconUrl(),
            'css' => Theme::customCss(),
            'menu' => SitePage::menu(),
            'login' => route('filament.app.auth.login'),
            'apply' => Applications::enabled() ? route('filament.app.apply') : null,
            'waitlist' => Waitlist::enabled() ? route('filament.app.waitlist') : null,
        ];
    }

    /** @param array{type: string, data: array<string, mixed>} $block @return array{type: string, data: array<string, mixed>}|null */
    private function prepare(array $block): ?array
    {
        $d = $block['data'];
        $text = fn (string $key, int $max = 300) => mb_substr(trim((string) ($d[$key] ?? '')), 0, $max);
        $postersAllowed = app(SiteSettings::class)->get('landing_posters') === '1';

        $data = match ($block['type']) {
            'hero' => [
                'title' => $text('title', 120), 'text' => $text('text', 2000), 'logo' => (bool) ($d['logo'] ?? true), 'buttons' => (bool) ($d['buttons'] ?? true),
                'height' => in_array($d['height'] ?? '', ['tall', 'full'], true) ? $d['height'] : 'normal',
                'background' => ($d['background'] ?? 'none') === 'posters' && ! $postersAllowed ? ''
                    : match ($d['background'] ?? 'none') {
                        'site' => Backdrop::render((string) app(SiteSettings::class)->get('bg_mode'), (string) app(SiteSettings::class)->get('bg_image'), (string) app(SiteSettings::class)->get('bg_from'), (string) app(SiteSettings::class)->get('bg_to'), false),
                        'image', 'posters', 'gradient' => Backdrop::render((string) $d['background'], (string) ($d['image'] ?? ''), (string) ($d['from'] ?? ''), (string) ($d['to'] ?? ''), false),
                        default => '',
                    },
            ],
            'text' => ['heading' => $text('heading', 120), 'html' => SitePage::markdown($text('body', 10000))],
            'image' => ($url = SiteImage::urlFor((string) ($d['image'] ?? ''))) !== null
                ? ['url' => $url, 'caption' => $text('caption', 200), 'wide' => (bool) ($d['wide'] ?? false), 'link' => $this->link((string) ($d['link'] ?? ''))] : null,
            'posters' => $postersAllowed && ($posters = $this->posters((int) ($d['count'] ?? 12))) !== [] ? ['heading' => $text('heading', 120), 'posters' => $posters] : null,
            'status' => ($status = $this->status())['servers'] !== [] ? ['heading' => $text('heading', 120)] + $status : null,
            'faq' => ($items = collect((array) ($d['items'] ?? []))->filter(fn ($i) => is_array($i) && filled($i['question'] ?? null))
                ->map(fn ($i) => ['question' => mb_substr((string) $i['question'], 0, 200), 'answer' => SitePage::markdown(mb_substr((string) ($i['answer'] ?? ''), 0, 3000))])->values()->all()) !== []
                ? ['heading' => $text('heading', 120), 'items' => $items] : null,
            'buttons' => ($buttons = collect((array) ($d['items'] ?? []))->filter(fn ($i) => is_array($i) && filled($i['label'] ?? null) && $this->link((string) ($i['url'] ?? '')) !== null)
                ->map(fn ($i) => ['label' => mb_substr((string) $i['label'], 0, 60), 'url' => $this->link((string) $i['url']), 'primary' => ($i['style'] ?? '') === 'primary'])->values()->all()) !== []
                ? ['buttons' => $buttons] : null,
            'join' => [],
            'pages' => ($pages = SitePage::where('published', true)->orderBy('sort')->orderBy('title')->get(['title', 'slug']))->isNotEmpty() ? ['heading' => $text('heading', 120), 'pages' => $pages] : null,
            default => null,
        };

        return $data === null ? null : ['type' => $block['type'], 'data' => $data];
    }

    /** Only http(s) links and paths on this site: never javascript: or data:. */
    private function link(string $url): ?string
    {
        $url = trim($url);

        return preg_match('~^(https?://[^\s"\'<>]+|/[^\s"\'<>]*)$~i', $url) === 1 && ! str_starts_with($url, '//') ? $url : null;
    }

    /** @return list<array<string, mixed>> */
    private function posters(int $count): array
    {
        try {
            return app(NewOnServers::class)->forVisitors(max(6, min(24, $count)));
        } catch (Throwable) {
            return [];
        }
    }

    /** @return array{servers: list<array{name: string, state: string}>, maintenance: list<string>} */
    private function status(): array
    {
        /** @var Collection<int, Maintenance> $upcoming */
        $upcoming = Maintenance::upcoming();

        return [
            'servers' => MediaServer::where('is_enabled', true)->orderBy('name')->get()->map(fn (MediaServer $server) => [
                'name' => $server->name,
                'state' => $upcoming->contains(fn (Maintenance $m) => $m->isNow() && ($m->media_server_id === null || $m->media_server_id === $server->id))
                    ? 'maintenance' : ($server->last_error === null ? 'up' : 'down'),
            ])->values()->all(),
            'maintenance' => $upcoming->reject(fn (Maintenance $m) => $m->isNow())->map(fn (Maintenance $m) => $m->describe())->values()->all(),
        ];
    }
}
