<?php

namespace App\Support;

/**
 * What a staff member may do in the admin area. A full admin may do all of
 * it; every other admin has a role (AdminRole) with a list of these. Routes
 * are checked by AuthorizeAdminRoute (one map for every admin route) and
 * controllers check the finer cases themselves.
 */
final class Permission
{
    public const MEMBERS_VIEW = 'members.view';

    public const MEMBERS_MANAGE = 'members.manage';

    public const MEMBERS_CREATE = 'members.create';

    public const MEMBERS_EXPORT = 'members.export';

    public const MEMBERS_GROUPS = 'members.groups';

    public const INVITATIONS = 'invitations.manage';

    public const ADMISSIONS = 'admissions.manage';

    public const SUPPORT = 'support.manage';

    public const COMMUNITY = 'community.manage';

    public const REQUESTS = 'requests.manage';

    public const STATISTICS = 'statistics.view';

    public const STATISTICS_LIVE = 'statistics.live';

    public const SERVERS = 'servers.manage';

    public const INTEGRATIONS = 'integrations.manage';

    public const SYSTEM = 'system.view';

    public const JOBS = 'jobs.manage';

    public const BACKUPS_VIEW = 'backups.view';

    public const BACKUPS_MANAGE = 'backups.manage';

    public const AUDIT = 'audit.view';

    public const AUDIT_EXPORT = 'audit.export';

    public const SETTINGS = 'settings.manage';

    public const MAIL = 'mail.manage';

    public const WEBSITE = 'website.manage';

    public const ADMINS = 'admins.manage';

    public const AUTOMATION = 'automation.manage';

    /** Phase 8: the Security Center, access policies, devices and sessions (IPs masked unless revealed). */
    public const SECURITY = 'security.manage';

    public const PLUGINS = 'plugins.manage';

    /** Commerce (architecture §7.3). Full admins only by default; never part of a built-in role. */
    public const COMMERCE_VIEW = 'commerce.view';

    public const COMMERCE_REPORTS = 'commerce.reports';

    public const COMMERCE_SENSITIVE = 'commerce.sensitive_data';

    public const COMMERCE_EXPORT = 'commerce.export';

    public const COMMERCE_LEGAL_HOLD = 'commerce.legal_hold';

    public const COMMERCE_CATALOGUE = 'commerce.catalogue';

    public const COMMERCE_SUBSCRIPTIONS = 'commerce.subscriptions';

    public const COMMERCE_REFUNDS = 'commerce.refunds';

    public const COMMERCE_MANUAL_PAYMENTS = 'commerce.manual_payments';

    public const COMMERCE_CAPACITY = 'commerce.capacity';

    public const COMMERCE_GATEWAYS = 'commerce.gateways';

    /**
     * Every permission, by group, with what it allows (shown when a role is edited).
     *
     * @return array<string, array<string, string>>
     */
    public static function groups(): array
    {
        return [
            __('Members') => [
                self::MEMBERS_VIEW => __('See members and their access'),
                self::MEMBERS_MANAGE => __('Change members (never admins)'),
                self::MEMBERS_CREATE => __('Add members by hand and link server users'),
                self::MEMBERS_EXPORT => __('Export the member list'),
                self::MEMBERS_GROUPS => __('Member groups and group changes'),
                self::INVITATIONS => __('Invitations'),
                self::ADMISSIONS => __('Applications and the waiting list'),
            ],
            __('Community') => [
                self::SUPPORT => __('Support, extension requests and wishes'),
                self::COMMUNITY => __('Club posts, movie nights, challenges and messages'),
                self::REQUESTS => __('Request queue and sending wishes to Sonarr, Radarr or Seerr'),
                self::STATISTICS => __('Statistics'),
                self::STATISTICS_LIVE => __('Live playback'),
            ],
            __('Servers') => [
                self::SERVERS => __('Media servers, server tools and maintenance'),
                self::INTEGRATIONS => __('Integrations, request settings and Discord'),
            ],
            __('System') => [
                self::SYSTEM => __('System health, checks and the job queue'),
                self::JOBS => __('Retry or remove failed jobs'),
                self::BACKUPS_VIEW => __('See and verify backups'),
                self::BACKUPS_MANAGE => __('Make, download, schedule and restore backups'),
                self::AUDIT => __('Audit log'),
                self::AUDIT_EXPORT => __('Export the audit log'),
                self::SETTINGS => __('Settings, automation, notifications and the onboarding guide'),
                self::AUTOMATION => __('Workflows: build, test, run and approve automations'),
                self::PLUGINS => __('Plugins, themes, language packs and their sources (plugin code runs with full access)'),
                self::SECURITY => __('Security Center: access policies, sharing cases, devices, sessions and sanctions'),
                self::MAIL => __('Mail settings, mail texts, the mail log and newsletters'),
                self::WEBSITE => __('Front page, pages, pictures and appearance'),
                self::ADMINS => __('Give other staff a role (never more than one\'s own)'),
            ],
            __('Commerce') => [
                self::COMMERCE_VIEW => __('See commerce overview, orders, subscriptions and documents (personal data masked)'),
                self::COMMERCE_REPORTS => __('Financial reports (totals only)'),
                self::COMMERCE_SENSITIVE => __('See unmasked billing details (every view is audited)'),
                self::COMMERCE_EXPORT => __('Export financial data'),
                self::COMMERCE_LEGAL_HOLD => __('Place or release legal holds'),
                self::COMMERCE_CATALOGUE => __('Products, prices, promotions and the storefront'),
                self::COMMERCE_SUBSCRIPTIONS => __('Change and cancel subscriptions'),
                self::COMMERCE_REFUNDS => __('Refunds, credit notes and disputes'),
                self::COMMERCE_MANUAL_PAYMENTS => __('Record manual payments'),
                self::COMMERCE_CAPACITY => __('Capacity limits'),
                self::COMMERCE_GATEWAYS => __('Payment gateways, currency, tax, seller details and turning Commerce on or off'),
            ],
        ];
    }

    /** @return list<string> */
    public static function all(): array
    {
        return array_merge(...array_map('array_keys', array_values(self::groups())));
    }
}
