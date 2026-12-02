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
        $place = $fixed ? 'cb-bg cb-bg-fixed' : 'cb-bg';

        return match ($mode) {
            'image' => ($url = SiteImage::urlFor($imageKey)) !== null
                ? '<div class="'.$place.' cb-bg-image" aria-hidden="true" style="background-image:url(\''.e($url).'\')"></div>' : '',
            'gradient' => self::color($from) !== null && self::color($to) !== null
                ? '<div class="'.$place.'" aria-hidden="true" style="background:linear-gradient(135deg,'.self::color($from).','.self::color($to).')"></div>' : '',
            'posters' => self::posters($place),
            default => '',
        };
    }

    public static function style(): string
    {
        return '<style>.cb-bg{position:absolute;inset:0;z-index:0;background-size:cover;background-position:center;overflow:hidden;pointer-events:none}'
            .'.cb-bg-fixed{position:fixed;z-index:-1}'
            .'.cb-bg-image::after,.cb-bg-posters::after{content:"";position:absolute;inset:0;background:linear-gradient(to bottom,rgba(0,0,0,.35),rgba(0,0,0,.7))}'
            .'.cb-bg-posters{display:grid;grid-template-columns:repeat(auto-fill,minmax(130px,1fr));gap:10px;padding:10px;align-content:start}'
            .'.cb-bg-posters img{width:100%;aspect-ratio:2/3;object-fit:cover;border-radius:10px;opacity:.55}'
            .'body:has(.cb-bg-fixed) .fi-simple-layout,body:has(.cb-bg-fixed) .fi-simple-main-ctn{background:transparent!important}</style>';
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
        $images = collect($keys)->take(24)->map(fn ($key) => '<img src="'.e(route('filament.app.join-poster', ['key' => $key])).'" alt="" loading="lazy">')->implode('');

        return '<div class="'.$place.' cb-bg-posters" aria-hidden="true">'.str_repeat($images, count($keys) < 12 ? 3 : 2).'</div>';
    }

    private static function color(string $hex): ?string
    {
        return preg_match('/^#[0-9a-fA-F]{6}$/', $hex) === 1 ? $hex : null;
    }
}
