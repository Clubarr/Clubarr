<?php

namespace App\Services;

use App\Integrations\IntegrationProvider;
use App\Models\Setting;
use App\Services\Health\IntegrationHealth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Throwable;

/**
 * The site's settings (name, mail, ...), kept in the database. The keys in
 * SECRET are stored encrypted. Read through a short cache.
 */
class SiteSettings
{
    public const SECRET = ['mail_password', 'imap_password', 'push_private_key', 'tracearr_api_key', 'seerr_api_key', 'discord_client_secret', 'discord_bot_token', 'alerts_webhook_url', 'oidc_client_secret', 'tautulli_api_key', 'sonarr_api_key', 'radarr_api_key',
        'alerts_ntfy_url', 'alerts_ntfy_token', 'alerts_telegram_token', 'alerts_gotify_token', 'alerts_hook_url', 'alerts_hook_secret',
        'inbound_seerr_secret', 'inbound_sonarr_secret', 'inbound_radarr_secret'];

    public const DEFAULTS = [
        'site_name' => 'Clubarr',
        // Commerce (1.1): '' never configured (off), '1' on, '0' turned off. Storefront open '1'/'0'. One ISO 4217 shop currency.
        'commerce_enabled' => '',
        'commerce_storefront_open' => '0',
        'commerce_currency' => '',
        'commerce_cancel_reasons' => '',
        'commerce_document_retention_years' => '5', // F9: issued documents are kept at least this long (C6) // R11: one label per line; empty uses the built-in list
        'commerce_legal_terms_page' => '',
        'commerce_legal_refund_page' => '',
        'commerce_legal_privacy_page' => '',
        // Accent colour (#rrggbb; empty = violet).
        'brand_color' => '',
        'locale' => 'en',
        // The look: foyer | streaming | midnight | classic (see Theme).
        'theme' => 'foyer',
        // Animations in the themes and the burst on an invitation ('1') or none ('0').
        'animations' => '1',
        // Members get "new episodes of your shows" ('1', each can turn it off) or not ('0').
        'episode_alerts' => '1',
        // A public status page at /status ('1') or not.
        'status_page' => '0',
        'mail_enabled' => '0',
        'mail_host' => '',
        'mail_port' => '587',
        'mail_encryption' => 'tls',
        'mail_username' => '',
        'mail_password' => '',
        'mail_from_address' => '',
        'mail_from_name' => '',
        // Under every mail instead of "Regards, <name>" (plain text), and the small line at the bottom.
        'mail_signature' => '',
        'mail_footer' => '',
        // Answers to ticket mails are read from this mailbox ('1') or not ('0').
        'imap_enabled' => '0',
        'imap_host' => '',
        'imap_port' => '993',
        'imap_encryption' => 'ssl',
        'imap_username' => '',
        'imap_password' => '',
        'imap_folder' => 'INBOX',
        // Full admins get last month's numbers by mail on the 1st ('1') or not ('0').
        'monthly_report' => '1',
        // Members may turn on push notifications on their devices ('1') or not ('0'). The keys are made on first use.
        'push_enabled' => '1',
        'push_public_key' => '',
        'push_private_key' => '',
        // Behind sign-in (and, with bg_everywhere, invitations and applying): theme | image | posters | gradient.
        'bg_mode' => 'theme',
        'bg_image' => '',
        'bg_from' => '',
        'bg_to' => '',
        'bg_everywhere' => '0',
        // A font of Theme::FONTS instead of the theme's ('' = the theme's).
        'font' => '',
        // The app icon (a site image key; '' = Clubarr's) and the admin's own CSS for every page.
        'app_icon' => '',
        'custom_css' => '',
        // The front page's blocks (JSON, see Landing); '' = made from the old settings.
        'landing_blocks' => '',
        // Members may write posts in the club ('1') or not ('0').
        'club_posts' => '1',
        // Members may wish for titles and vote ('1') or not ('0').
        'wishes_enabled' => '1',
        // Sent mails are kept (encrypted) this many days in the mail log. 0: no log.
        'mail_log_days' => '30',
        'help_text' => '',
        // The public front page (see Landing).
        'landing_enabled' => '0',
        'landing_opens_at' => '',
        'apply_opens_at' => '',
        'landing_text' => '',
        'landing_posters' => '0',
        'landing_status' => '1',
        // Admins must use two-factor sign-in ('1') or may ('0').
        'admin_2fa_required' => '1',
        // Mail on a sign-in from a new device ('1') or not ('0').
        'login_alerts' => '1',
        // Tracearr: what plays, devices, stream limits, posters.
        'tracearr_url' => '',
        'tracearr_api_key' => '',
        'tracearr_events_enabled' => '0',
        // Tautulli (Plex), used when Tracearr is not set up.
        'tautulli_url' => '',
        'tautulli_api_key' => '',
        // Sonarr and Radarr: "coming soon" for members.
        'sonarr_url' => '',
        'sonarr_api_key' => '',
        'radarr_url' => '',
        'radarr_api_key' => '',
        'request_expiry_days' => '3',
        'request_provider' => 'auto',
        'request_movie_server' => '',
        'request_tv_server' => '',
        // Overseerr/Jellyseerr: requests.
        'seerr_url' => '',
        'seerr_api_key' => '',
        // Inbound integration webhooks: environment | managed | disabled.
        'inbound_seerr_mode' => 'environment', 'inbound_seerr_secret' => '',
        'inbound_sonarr_mode' => 'environment', 'inbound_sonarr_secret' => '',
        'inbound_radarr_mode' => 'environment', 'inbound_radarr_secret' => '',
        // Discord: members link their account and get a role.
        'discord_client_id' => '',
        'discord_client_secret' => '',
        'discord_bot_token' => '',
        'discord_guild_id' => '',
        'discord_role_id' => '',
        // Waiting list: the invitation its invitations copy ('' = off).
        'waitlist_template_id' => '',
        'waitlist_auto_invite' => '1',
        // Alerts to the admins' Discord channel: the webhook (secret) and the events, comma separated.
        'alerts_webhook_url' => '',
        'alerts_events' => null,
        'alerts_event_channels' => null,
        'alerts_repeat_minutes' => '0',
        // Remove old data after these days (0: keep); see Retention.
        'retention_log_days' => '365',
        // Phase 5 automation and Phase 6 statistics.
        'automation_concurrency' => '4', 'automation_sweep_limit' => '10',
        'analytics_interval' => '60', 'retention_activity_days' => '365', 'retention_samples_days' => '30', 'retention_daily_days' => '1095',
        'retention_alerts_days' => '180', 'alert_rules' => null, 'alerts_min_severity' => 'warning',
        'report_schedule' => 'off', 'report_recipients' => null,
        'languages_enabled' => null, 'locale_new_members' => '', 'plugin_trusted_keys' => '', 'plugin_registries' => '', 'theme_plugin' => '',
        'theme_admin_plugin' => 'inherit', 'theme_member_plugin' => 'inherit', 'theme_public_plugin' => 'inherit',
        'theme_motion' => '1', 'theme_motion_intensity' => 'balanced', 'theme_glow' => '1', 'theme_glass' => '1', 'theme_posters' => '1',
        'dashboard_widgets' => null,
        // Phase 8: security (geolocation off; sanctions off until the admin turns them on).
        'security_geo' => '0', 'security_ip_retention_days' => '30', 'security_device_retention_days' => '180', 'security_event_retention_days' => '365',
        'security_auto_sanctions' => '0', 'security_sharing' => null, 'security_mask_ips' => '1',
        'retention_invitations_days' => '90',
        'retention_requests_days' => '180',
        // The member mails' words (see MailTexts); empty: Clubarr's own.
        'mail_text_welcome_subject' => '',
        'mail_text_welcome_body' => '',
        'mail_text_ending_soon_subject' => '',
        'mail_text_ending_soon_body' => '',
        'mail_text_ended_subject' => '',
        'mail_text_ended_body' => '',
        'mail_text_request_ready_subject' => '',
        'mail_text_request_ready_body' => '',
        // More places for admin alerts (see AlertChannels).
        'alerts_ntfy_url' => '',
        'alerts_ntfy_token' => '',
        'alerts_telegram_token' => '',
        'alerts_telegram_chat' => '',
        'alerts_gotify_url' => '',
        'alerts_gotify_token' => '',
        'alerts_hook_url' => '',
        'alerts_hook_secret' => '',
        // Invitations: the welcome text on the invitation page, a reminder
        // mail after this many days when unused (0 = off), and members
        // inviting friends (invitations a month; 0 = off) from a template.
        'invite_welcome' => '',
        'invite_reminder_days' => '3',
        'portal_home_discovery' => '1',
        'portal_statistics' => '1',
        'portal_library_link' => '1',
        'portal_community_wishes' => '1',
        'portal_community_events' => '1',
        'portal_community_news' => '1',
        'member_invites_per_month' => '0',
        'member_invite_template_id' => '',
        // Members' invitations wait for an admin ('1') or work at once ('0').
        'member_invites_approval' => '0',
        // Automation: pause members who watched nothing for this many days (0 = off);
        // delete server users this many days after access ended (0 = off).
        'inactive_days' => '0',
        'inactivity_scope' => 'membership',
        'inactivity_mode' => 'automatic',
        'inactivity_warning_days' => '7',
        'inactivity_signal' => 'any',
        'waitlist_per_server' => '0',
        'waitlist_hold_hours' => '48',
        'waitlist_return_mode' => 'queue',
        'cleanup_days' => '0',
        // Public "apply to join" page ('1' on), and the template an approved application's invitation copies.
        'apply_enabled' => '0',
        'apply_template_id' => '',
        'apply_questions' => '',
        // What applicants choose from: JSON [{label, description, template_id}].
        'apply_packages' => '',
        // Members may link a Jellyfin/Emby user they already have ('1') or not ('0').
        'link_existing' => '1',
        // Extra users a member may make for their family (0: off).
        'extra_users_max' => '0',
        // Days a member may pause their own access (0: off).
        'self_pause_days' => '0',
        // Servers members may move to themselves (comma-separated IDs; empty: off).
        'switch_servers' => '',
        // Discord's public key for /commands (interactions).
        'discord_public_key' => '',
        // Single sign-on (OpenID Connect): on ('1'), the provider, the client, the button, and whether members may use it too.
        'oidc_enabled' => '0',
        'oidc_issuer' => '',
        'oidc_client_id' => '',
        'oidc_client_secret' => '',
        'oidc_label' => '',
        'oidc_members' => '0',
        // Ask GitHub once a day for a newer Clubarr ('1') or not ('0').
        'update_check' => '1',
        // Scheduled backups (Backups): off | 6h | 12h | daily | weekly, the time of day (daily, weekly), how many to keep,
        // and a second folder (a mounted share) that gets a copy of each, with the same number kept.
        'backup_schedule' => 'daily',
        'backup_time' => '03:41',
        'backup_keep' => '7',
        'backup_mirror_path' => '',
    ];

    private ?array $values = null;

    public function get(string $key, ?string $default = null): ?string
    {
        $value = $this->all()[$key] ?? null;

        return $value === null || $value === '' ? ($default ?? (self::DEFAULTS[$key] ?? null)) : $value;
    }

    /** @param array<string, string|null> $values */
    public function set(array $values): void
    {
        $before = [];
        foreach (array_keys(IntegrationProvider::globalApiOptions()) as $provider) {
            if (array_key_exists($provider.'_url', $values) || array_key_exists($provider.'_api_key', $values)) {
                $before[$provider.'_url'] = $this->get($provider.'_url');
            }
        }
        $discord = ['discord_client_id', 'discord_client_secret', 'discord_bot_token'];
        if (array_intersect($discord, array_keys($values)) !== []) {
            foreach ($discord as $key) {
                $before[$key] = $this->get($key);
            }
        }
        foreach ($values as $key => $value) {
            if (! array_key_exists($key, self::DEFAULTS) && ! str_starts_with($key, 'internal_')) {
                continue; // only known settings
            }
            $value = $value === null ? null : (string) $value;
            Setting::updateOrCreate(['key' => $key], ['value' => $value !== null && $value !== '' && in_array($key, self::SECRET, true) ? Crypt::encryptString($value) : $value]);
        }
        $this->forget();
        if ($before !== []) {
            IntegrationHealth::settingsChanged($before);
        }
    }

    /** Reads the settings again on next use (a long-running queue worker between jobs). */
    public function refresh(): void
    {
        $this->values = null;
    }

    public function forget(): void
    {
        $this->values = null;
        Cache::forget('clubarr:settings');
    }

    /** @return array<string, string|null> */
    public function all(): array
    {
        if ($this->values !== null) {
            return $this->values;
        }
        try {
            // Pictures ("blob_" keys) are read on their own (Branding), not with every setting.
            $raw = Cache::remember('clubarr:settings', 60, fn () => Setting::where('key', 'not like', 'blob%')->pluck('value', 'key')->all());
        } catch (Throwable) {
            return []; // before the database exists
        }
        foreach (self::SECRET as $key) {
            if (! empty($raw[$key])) {
                try {
                    $raw[$key] = Crypt::decryptString($raw[$key]);
                } catch (Throwable) {
                    $raw[$key] = null; // made with another APP_KEY
                }
            }
        }

        return $this->values = $raw;
    }

    /** This installation's ID towards plex.tv, made once. */
    public function plexClientId(): string
    {
        $id = $this->get('internal_plex_client_id');
        if ($id === null) {
            $id = 'clubarr-'.Str::uuid();
            $this->set(['internal_plex_client_id' => $id]);
        }

        return $id;
    }
}
