<?php

namespace App\Services;

use Illuminate\Support\Facades\Mail;
use Illuminate\Support\HtmlString;

/** Uses the mail settings from the admin (Mail → Mail settings) instead of the .env fallback. */
class SiteMail
{
    public function apply(): void
    {
        $s = app(SiteSettings::class);
        if ($s->get('mail_enabled') !== '1' || blank($s->get('mail_host'))) {
            return;
        }
        $encryption = $s->get('mail_encryption');
        config([
            'mail.default' => 'clubarr',
            'mail.mailers.clubarr' => [
                'transport' => 'smtp',
                'scheme' => $encryption === 'ssl' ? 'smtps' : 'smtp',
                'host' => $s->get('mail_host'),
                'port' => (int) $s->get('mail_port'),
                'username' => $s->get('mail_username'),
                'password' => $s->get('mail_password'),
                'timeout' => 15,
                'require_tls' => $encryption === 'tls',
            ],
            'mail.from.address' => $s->get('mail_from_address'),
            'mail.from.name' => $s->get('mail_from_name') ?: $s->get('site_name'),
        ]);
        Mail::purge('clubarr');
    }

    /**
     * What every mail shows: the name or logo, the accent colour, the
     * signature and the small print. All of it is escaped where it is used.
     *
     * @return array{site: string, logo: ?string, color: string, signature: string, footer: string}
     */
    public static function look(): array
    {
        $s = app(SiteSettings::class);
        $site = (string) $s->get('site_name');

        return [
            'site' => $site,
            'logo' => Branding::logoUrl() !== null ? url(Branding::logoUrl()) : null,
            'color' => Theme::accentHex(),
            'signature' => trim((string) $s->get('mail_signature')) ?: __('Regards,')."\n".$site,
            'footer' => trim((string) $s->get('mail_footer')),
        ];
    }

    /** Plain text as HTML lines, escaped. */
    public static function lines(string $text): HtmlString
    {
        return new HtmlString(nl2br(e($text), false));
    }
}
