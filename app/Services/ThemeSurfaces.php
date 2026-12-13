<?php

namespace App\Services;

use Illuminate\Support\HtmlString;
use InvalidArgumentException;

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

    /**
     * Render only shipped presentation fragments. Request data never selects a file.
     *
     * @param  array<string, mixed>  $data
     */
    public static function fragment(string $name, array $data = []): HtmlString
    {
        $file = match ($name) {
            'public-head' => 'public-head',
            'status-head' => 'status-head',
            'newsletter-head' => 'newsletter-head',
            'plex-return-head' => 'plex-return-head',
            'cinema-mark' => 'cinema-mark',
            'server-mark' => 'server-mark',
            'brand-logo' => 'brand-logo',
            'theme-toggle-icons' => 'theme-toggle-icons',
            default => throw new InvalidArgumentException('Unknown theme surface.'),
        };

        return new HtmlString(view()->file(resource_path('theme/server/'.$file.'.blade.php'), $data)->render());
    }

    /** Email clients require presentation attributes, not just stylesheet classes. */
    public static function mailAlign(string $align): HtmlString
    {
        $align = in_array($align, ['left', 'center', 'right'], true) ? $align : 'center';

        return new HtmlString('align="'.$align.'"');
    }

    public static function mailTable(string $role, string $align = 'center'): HtmlString
    {
        $geometry = match ($role) {
            'action' => self::mailAlign($align)->toHtml().' width="100%"',
            'button' => 'border="0"',
            'footer' => 'align="center" width="570"',
            default => throw new InvalidArgumentException('Unknown mail table role.'),
        };

        return new HtmlString($geometry.' cellpadding="0" cellspacing="0" role="presentation"');
    }

    public static function mailStyle(string $role, ?string $accent = null): HtmlString
    {
        $accent = is_string($accent) && preg_match('/^#[0-9a-fA-F]{6}$/D', $accent) ? $accent : Theme::accentHex();
        $style = match ($role) {
            'button' => 'background-color:'.$accent.';border:solid '.$accent.';border-width:10px 22px;border-radius:'.(Theme::current() === 'foyer' ? '4px' : '10px').';color:'.Theme::onAccentHex().';font-weight:600',
            'header' => 'padding:24px 0;text-align:center',
            'brand-link' => 'display:inline-block;text-decoration:none',
            'brand-logo' => 'max-height:44px;max-width:220px;border:0',
            'brand-name' => 'font-size:22px;font-weight:800;color:'.(Theme::onAccentHex() === '#ffffff' ? $accent : '#1a1c22'),
            'footer' => 'font-size:12px;color:#71717a',
            default => throw new InvalidArgumentException('Unknown mail style role.'),
        };

        return new HtmlString('style="'.e($style).'"');
    }
}
