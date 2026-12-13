<?php

namespace App\Services;

use App\Models\SiteImage;
use Illuminate\Support\HtmlString;
use Throwable;

/**
 * The background of sign-in (and, when the admin wants, of invitations,
 * applying and the waiting list): the theme's own, a picture, posters from
 * the servers (never titles) or two colours. Also used for the front page's
 * top block.
 */
class Backdrop
{
    public const MODES = ['theme', 'image', 'posters', 'gradient'];

    /** For the simple pages (sign-in, invitation, …). */
    public static function forSimplePage(): HtmlString|string
    {
        $s = app(SiteSettings::class);
        $signIn = request()->routeIs('filament.*.auth.*');
        if (! $signIn && $s->get('bg_everywhere') !== '1') {
            return Theme::backdrop();
        }
        $html = self::render((string) $s->get('bg_mode'), (string) $s->get('bg_image'), (string) $s->get('bg_from'), (string) $s->get('bg_to'));

        return $html === '' ? Theme::backdrop() : new HtmlString(self::style().$html);
    }

    /**
     * One background as HTML (an absolutely placed layer, or fixed with
     * $fixed); '' when there is nothing to show.
     */
    public static function render(string $mode, string $imageKey, string $from, string $to, bool $fixed = true): string
    {
        $place = ThemeSurfaces::backdropClass($fixed);

        return match ($mode) {
            'image' => ThemeSurfaces::image($place, SiteImage::urlFor($imageKey)),
            'gradient' => ThemeSurfaces::gradient($place, $from, $to),
            'posters' => self::posters($place),
            default => '',
        };
    }

    public static function style(): string
    {
        return ThemeSurfaces::backdropStyles();
    }

    private static function posters(string $place): string
    {
        // An invitation page's own posters, else the newest (the ones this visitor may then load).
        $keys = (array) session('join.poster_keys', []);
        if ($keys === []) {
            try {
                $keys = array_column(app(NewOnServers::class)->forVisitors(24), 'key');
            } catch (Throwable) {
                $keys = [];
            }
        }
        if ($keys === []) {
            return '';
        }
        $urls = collect($keys)->take(24)->map(fn ($key) => route('filament.app.join-poster', ['key' => $key]))->all();

        return ThemeSurfaces::posters($place, $urls);
    }
}
