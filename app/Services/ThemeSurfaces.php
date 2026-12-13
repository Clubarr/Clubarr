<?php

namespace App\Services;

/** Presentation for server-rendered shared components. No user-supplied CSS. */
final class ThemeSurfaces
{
    public static function statsStrip(): bool
    {
        return Theme::current() === 'foyer';
    }

    public static function columns(int $count): string
    {
        return '--cb-n:'.max(1, min(4, $count));
    }

    public static function meter(int $percent): string
    {
        return 'width:'.max(0, min(100, $percent)).'%';
    }

    public static function chart(mixed $height): string
    {
        // Preserve the legacy height argument but never accept CSS expressions.
        return is_string($height) && preg_match('/^\d{1,3}(?:\.\d{1,2})?(?:px|rem|em|%)$/D', $height)
            ? 'height:'.$height : '';
    }

    public static function bar(float $ratio): string
    {
        return 'height:'.max(2, min(100, round($ratio * 100))).'%';
    }

    public static function backdropClass(bool $fixed): string
    {
        return $fixed ? 'cb-bg cb-bg-fixed' : 'cb-bg';
    }

    public static function image(string $place, ?string $url): string
    {
        return $url !== null
            ? '<div class="'.e($place).' cb-bg-image" aria-hidden="true" style="background-image:url(\''.e($url).'\')"></div>' : '';
    }

    public static function gradient(string $place, string $from, string $to): string
    {
        foreach ([$from, $to] as $hex) {
            if (! preg_match('/^#[0-9a-fA-F]{6}$/D', $hex)) {
                return '';
            }
        }

        return '<div class="'.e($place).'" aria-hidden="true" style="background:linear-gradient(135deg,'.$from.','.$to.')"></div>';
    }

    /** @param  array<array-key, string>  $urls */
    public static function posters(string $place, array $urls): string
    {
        $images = collect($urls)->map(fn ($url) => '<img src="'.e($url).'" alt="" loading="lazy">')->implode('');

        return '<div class="'.e($place).' cb-bg-posters" aria-hidden="true">'.str_repeat($images, count($urls) < 12 ? 3 : 2).'</div>';
    }

    public static function backdropStyles(): string
    {
        return '<style>.cb-bg{position:absolute;inset:0;z-index:0;background-size:cover;background-position:center;overflow:hidden;pointer-events:none}'
            .'.cb-bg-fixed{position:fixed;z-index:-1}'
            .'.cb-bg-image::after,.cb-bg-posters::after{content:"";position:absolute;inset:0;background:linear-gradient(to bottom,rgba(0,0,0,.35),rgba(0,0,0,.7))}'
            .'.cb-bg-posters{display:grid;grid-template-columns:repeat(auto-fill,minmax(130px,1fr));gap:10px;padding:10px;align-content:start}'
            .'.cb-bg-posters img{width:100%;aspect-ratio:2/3;object-fit:cover;border-radius:10px;opacity:.55}</style>';
    }
}
