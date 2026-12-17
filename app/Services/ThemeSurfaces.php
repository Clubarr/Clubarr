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
            'inertia-head' => 'inertia-head',
            'inertia-mode' => 'inertia-mode',
            'inertia-motion' => 'inertia-motion',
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
            'invitation' => 'width="100%"',
            'invitation-action' => '',
            default => throw new InvalidArgumentException('Unknown mail table role.'),
        };

        return new HtmlString(ltrim($geometry.' cellpadding="0" cellspacing="0" role="presentation"'));
    }

    public static function mailStyle(string $role, ?string $accent = null): HtmlString
    {
        $accent = is_string($accent) && preg_match('/^#[0-9a-fA-F]{6}$/D', $accent) ? $accent : Theme::accentHex();
        $style = match ($role) {
            'button' => 'background-color:'.$accent.';border:solid '.$accent.';border-width:10px 22px;border-radius:'.(Theme::current() === 'foyer' ? '4px' : '10px').';color:'.Theme::onAccentHex($accent).';font-weight:600',
            'header' => 'padding:24px 0;text-align:center',
            'brand-link' => 'display:inline-block;text-decoration:none',
            'brand-logo' => 'max-height:44px;max-width:220px;border:0',
            'brand-name' => 'font-size:22px;font-weight:800;color:'.(Theme::onAccentHex() === '#ffffff' ? $accent : '#1a1c22'),
            'footer' => 'font-size:12px;color:#71717a',
            default => throw new InvalidArgumentException('Unknown mail style role.'),
        };

        return new HtmlString('style="'.e($style).'"');
    }

    /**
     * Resolve the complete inline presentation for invitation emails. Email clients
     * need inline declarations; no user-supplied CSS or arbitrary roles are accepted.
     *
     * @return array<string, HtmlString|bool>
     */
    public static function invitationAppearance(string $accent): array
    {
        $accent = preg_match('/^#[0-9a-fA-F]{6}$/D', $accent) ? $accent : Theme::accentHex();
        $foyer = Theme::current() === 'foyer';
        $on = Theme::onAccentHex($accent);
        $system = "-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif";
        $sans = "'Instrument Sans',".$system;
        $display = "'Bricolage Grotesque',".$sans;
        $paper = $foyer ? '#eef0f2' : '#f4f4f5';
        $displayStyle = $foyer ? ';font-family:'.$display.';letter-spacing:-.02em' : '';
        $styles = [
            'body' => 'margin:0;padding:0;background:'.$paper.';font-family:'.($foyer ? $sans : $system).';color:'.($foyer ? '#1a1c22' : '#18181b'),
            'outer' => 'background:'.$paper.';padding:24px 12px',
            'card' => 'max-width:520px;background:#ffffff;border-radius:'.($foyer ? '8px' : '16px').';overflow:hidden'.($foyer ? ';border:1px solid #d9dce1' : ''),
            'heading-cell' => 'background:'.($foyer ? '#1a1c22' : $accent).';padding:28px 28px 24px;text-align:center'.($foyer ? ';border-bottom:3px solid '.$accent : ''),
            'logo' => 'max-height:44px;max-width:220px',
            'brand' => 'font-size:22px;font-weight:800;color:'.($foyer ? '#ece6da' : $on).$displayStyle,
            'content' => 'padding:28px',
            'title' => 'margin:0 0 12px;font-size:22px;line-height:1.3'.$displayStyle,
            'greeting' => 'margin:0 0 18px;padding:14px 16px;border-left:'.($foyer ? '2px' : '4px').' solid '.$accent.';background:'.($foyer ? '#f4f5f7' : '#fafafa').';border-radius:'.($foyer ? '4px' : '8px').';font-size:15px;line-height:1.55',
            'access-label' => 'margin:0 0 6px;font-size:15px;line-height:1.55',
            'server-list' => 'margin:0 0 16px;padding-left:20px;font-size:15px;line-height:1.6',
            'ticket' => 'margin:4px 0 24px;border-top:1px dashed #c4c8cf',
            'ticket-start' => 'padding:14px 0 0;vertical-align:top',
            'ticket-end' => 'padding:14px 0 0;vertical-align:top;text-align:right',
            'ticket-label' => 'font-size:12px;color:#6b6f78',
            'ticket-value' => 'font-family:'.$display.';font-size:19px;font-weight:700',
            'duration' => 'margin:0 0 22px;font-size:15px;line-height:1.55;color:#52525b',
            'action-table' => 'margin:0 auto 22px',
            'action-cell' => 'border-radius:'.($foyer ? '4px' : '10px').';background:'.$accent,
            'action-link' => 'display:inline-block;padding:14px 28px;font-size:16px;font-weight:700;color:'.$on.';text-decoration:none',
            'note' => 'margin:0;font-size:13px;line-height:1.5;color:#71717a',
            'link' => 'margin:10px 0 0;font-size:12px;line-height:1.5;color:#71717a;word-break:break-all',
            'footer' => 'margin:16px 0 0;font-size:12px;color:#71717a',
        ];

        return ['ticket-layout' => $foyer, ...array_map(fn (string $style) => new HtmlString('style="'.e($style).'"'), $styles)];
    }
}
