<p align="center">
  <img src="public/clubarr-icon.png" width="112" alt="Clubarr logo">
</p>

<h1 align="center">Clubarr</h1>

<p align="center"><strong>Your media servers. Your members. One control center.</strong></p>

<p align="center">
  A self-hosted platform for managing media access, invitations, members, requests and automation across Plex, Jellyfin, Emby and Silo.
</p>

<p align="center">
  <a href="https://github.com/Clubarr/Clubarr/releases"><img alt="Latest release" src="https://img.shields.io/github/v/release/Clubarr/Clubarr?include_prereleases&label=release"></a>
  <a href="https://github.com/Clubarr/Clubarr/actions/workflows/tests.yml"><img alt="CI" src="https://github.com/Clubarr/Clubarr/actions/workflows/tests.yml/badge.svg?branch=main"></a>
  <a href="https://github.com/Clubarr/Clubarr/pkgs/container/clubarr"><img alt="Docker architectures: amd64 and arm64" src="https://img.shields.io/badge/Docker-amd64%20%7C%20arm64-2496ED?logo=docker&logoColor=white"></a>
  <a href="LICENSE"><img alt="License: AGPL-3.0-or-later" src="https://img.shields.io/badge/license-AGPL--3.0--or--later-blue"></a>
</p>

<p align="center">
  <a href="#quick-start">Quick start</a> ·
  <a href="#features">Features</a> ·
  <a href="#screenshots">Screenshots</a> ·
  <a href="#integrations">Integrations</a> ·
  <a href="#documentation">Documentation</a> ·
  <a href="https://github.com/Clubarr/Clubarr/releases">Releases</a>
</p>

> [!NOTE]
> The 1.0 line remains the recommended stable release (`:latest`). Clubarr 1.1 introduces the Unified Member Experience, Theme Engine V3, Theme Studio and Plugin SDK 2 capabilities. The 1.1 beta is for testing in a separate instance. Back up your configuration before every update.

## What is Clubarr?

Clubarr brings the administration of a private media community into one application. Invite members, manage their access across multiple servers, let them discover and request content, automate recurring tasks and monitor the health of your services.

Members get their own portal; administrators get a dedicated control center at `/admin`. Clubarr complements your existing media servers and request providers. It does not host, download or stream media itself.

- **Self-hosted:** one Docker container, with SQLite by default.
- **Multi-server:** manage different media server types together.
- **Member-first:** a unified responsive landing page, sign-in, registration and member portal, with light and dark themes.
- **Extensible:** workflow automation, scoped API keys, plugins, themes and language packs.

## Features

| Area | What Clubarr offers |
| --- | --- |
| **Admin Control Center** | Dashboard, prioritized attention list, system health, jobs and queues, backup management, audit log and granular staff permissions. |
| **Invitation Engine V2** | Invitation control center, guided builder, reusable templates, library and access presets, link delivery, approval and redemption tracking. |
| **Media Server Engine V2** | Server dashboards, connection wizard, member account management, library manager, connection health and live activity where supported. |
| **Request Engine V2** | Discover, review-first request builder, individual request manager, download observations, quota policies, import evidence, retries and recovery. |
| **Member management** | Access expiry, renewal, suspension, existing-user linking and import, groups, server capacity and waiting lists. |
| **Member portal** | Personal dashboard, server access, getting-started guides, watch history, requests, wishes, support tickets and notification preferences. |
| **Automation** | Visual workflows with triggers, conditions, actions, schedules, delays, dry runs, approvals, retries and execution history. |
| **Analytics & monitoring** | Playback and member insights, request statistics, server health, live activity, alerts and scheduled reports, subject to provider capabilities. |
| **Security** | Two-factor authentication, OpenID Connect, staff roles, device and session management, access policies and account-sharing risk monitoring. |
| **Customization** | Theme Engine V3, Theme Studio, Cinema and Nordic themes, configurable visual effects, language packs and plugin marketplace. |
| **Community & communications** | Member applications, community wishes and voting, club posts, movie nights, challenges, email newsletters and Discord integration. |

### Request Engine V2

The complete eight-phase request overhaul brings the member and admin workflows together:

1. **Discover** films and series through the configured catalogue, popular titles and available artwork.
2. **Build and review** a request, choose missing episodes for direct series requests, and see the cost and remaining quota before confirming.
3. **Manage** requests through the administrative control center, filtered history and individual request details.
4. **Observe** Arr downloads on demand and distinguish queue evidence, import and authorized playback confirmation.
5. **Apply policies** using existing member permissions, groups, individual overrides and rolling weekly quotas.
6. **Recover safely** with existing request locks, submission references, bounded retries and validated webhook hints.

Direct Radarr/Sonarr requests charge one unit per film or selected missing episode; Seerr requests charge one unit per title. Seerr retains control of its external approval workflow. Missing download evidence does not mean a download has finished, and Sonarr queue evidence is series-wide rather than episode-specific.


## What's new in 1.1

### Unified Member Experience

A consistent public landing page, sign-in, registration and member dashboard share the same portal design and components. Responsive navigation, accessible controls, button styles and light/dark presentation have been improved across the application.

### Theme Engine V3 & Theme Studio

The shared engine owns visual presentation across admin, member and public pages, server-rendered views and emails. Version 3 themes can select validated palette, typography, spacing, radius, button, card, navigation, icon, chart and layout presets and individual tokens. Existing V1/V2 themes remain supported; the bundled Cinema and Nordic themes have been updated for V3. Installed plugins are not silently replaced by an image update.

In **Admin → System → Plugins → Theme Studio**, create or copy a V3 draft, customize light and dark appearance, inspect sample components and charts, and check flat-colour text contrast at selected preview widths. Save the shared draft, import a V3 manifest or export an unsigned data-only theme ZIP. Saving, importing or exporting does not install or activate a theme. The preview is illustrative, not a complete authenticated page preview. Recovery mode disables themes and custom CSS.

[Theme architecture and preview limits](docs/theme-boundary.md)

### Plugin SDK 2

The SDK adds protected lifecycle handling, permission-checked admin and member pages and actions, signed non-executable assets, durable webhook processing and controlled effect dispatch and recovery. SDK 1 remains supported. PHP extensions are trusted application code, not sandboxed.

### Standalone Clubarr

The experimental Commerce runtime has been retired. Clubarr manages members, media access and community features independently; no Paywarr installation is required. Existing Commerce development databases must pass the retirement preflight described below before upgrading.

## Screenshots

A selection of real interface screenshots from the project's development audits. These illustrate existing features from earlier audits; they are not updated Theme Engine V3 screenshots.

### Analytics and live activity

<p align="center">
  <img src="docs/audit/screenshots/analytics-overview.png" width="48%" alt="Clubarr analytics overview">
  <img src="docs/audit/screenshots/live-activity.png" width="48%" alt="Clubarr live playback activity">
</p>

### Security and extensions

<p align="center">
  <img src="docs/audit/screenshots/security-center.png" width="48%" alt="Clubarr Security Center">
  <img src="docs/audit/screenshots/marketplace.png" width="48%" alt="Clubarr Plugin Marketplace in dark mode">
</p>

### Member experience on mobile

<p align="center">
  <img src="docs/audit/screenshots/member-devices-mobile.png" width="280" alt="Member device and session management on a phone">
</p>

## Integrations

### Media servers

| Server | Member access | Playback monitoring |
| --- | --- | --- |
| **Plex** | Plex account sharing and library access | Live activity; history via Tracearr or Tautulli |
| **Jellyfin** | User creation, existing-user linking, library access and password management | Live sessions and playback history |
| **Emby** | User creation, existing-user linking, library access and password management | Live sessions and playback history |
| **Silo** | Provider-specific invitation links and account management | Native live sessions on compatible versions; playback history (including older servers) |

Capabilities depend on the provider, account permissions and configuration. Plex sharing uses Plex's non-public sharing API and may need updates when Plex changes it.

[Media server setup and capability details](docs/media-servers.md)

### Connected services

| Integration | Purpose |
| --- | --- |
| **Radarr** | Film catalogue and direct movie requests, queue and import checks |
| **Sonarr** | Series catalogue, missing-episode requests, queue and import checks |
| **Seerr (Overseerr / Jellyseerr)** | External movie and series requests as the member's linked user |
| **Tracearr / Tautulli** | Playback statistics and monitoring; features depend on the configured source |
| **Discord** | Account linking, member roles, alerts and commands |
| **OpenID Connect** | Single sign-on with compatible identity providers such as Authentik, Authelia or Keycloak |
| **SMTP / IMAP** | Welcome mail, reminders, newsletters and ticket replies |
| **ntfy / Telegram / Gotify / webhooks** | Administrative notifications and integrations |

The Integration Control Center centralizes connection tests, health observations and diagnostics. Authenticated inbound notifications from Seerr, Sonarr and Radarr can trigger workflows or bring forward verified local checks.

[Configuration guide](docs/configuration.md) · [Inbound webhooks](docs/inbound-webhooks.md) · [Integration SDK](docs/plugins/integration-sdk.md)

## Quick start

### Docker Compose

Clubarr ships as a single image for **Linux AMD64 and ARM64**. No separate database, queue or Redis container is required for the default installation.

Create a `docker-compose.yml` file:

```yaml
services:
  clubarr:
    image: ghcr.io/clubarr/clubarr:latest
    container_name: clubarr
    restart: unless-stopped
    stop_grace_period: 30s
    ports:
      - "8080:8080"
    environment:
      APP_URL: "http://localhost:8080"
      TZ: "Europe/Copenhagen"
      PUID: "1000"
      PGID: "1000"
    volumes:
      - ./clubarr-config:/config
```

Set `APP_URL` to the real address that members will use (a LAN address or your HTTPS domain), and adjust the user/group IDs for your host.

```bash
docker compose up -d
docker compose logs clubarr
```

1. Open Clubarr in your browser on port **8080**.
2. Enter the one-time setup token from the container log and create your first administrator.
3. Open `/admin`, add your first media server and test its connection.
4. Configure mail and optional integrations, then create an invitation.

The complete [Compose example](docker-compose.example.yml) includes reverse proxy settings.

### Unraid

Use the [Unraid Docker template](unraid/clubarr.xml) or configure a container manually:

| Setting | Value |
| --- | --- |
| Repository | `ghcr.io/clubarr/clubarr:latest` |
| Network | Bridge |
| Web UI container port | `8080/tcp` |
| Host config path | `/mnt/user/appdata/clubarr` |
| Container config path | `/config` |
| PUID / PGID | `99` / `100` |
| Extra parameters | `--stop-timeout=30` |
| Privileged | No |

Set `APP_URL` to your public or LAN address. Keep the setup token private and back up the entire config directory.

### Configuration, updates and backups

- **Database:** SQLite is built in; PostgreSQL, MariaDB and MySQL are optional. CI covers PostgreSQL 17 and MariaDB 11.
- **Reverse proxy:** use HTTPS for public access, configure `TRUSTED_PROXIES` for the actual proxy and set `SESSION_SECURE_COOKIE=true` when using HTTPS only.
- **Persistence:** keep `/config`, including the database and encryption key, across updates.
- **Updates:** back up first, then pull and recreate the container:

```bash
docker compose pull
docker compose up -d
```

SQLite installations receive a pre-migration backup by default. Back up external databases using their own tools. Use a separate config directory when installing Clubarr alongside the earlier, unrelated Clubarr project; its database cannot be reused.

The `:latest` tag tracks the newest stable release. To pin a release, use its version tag (for example `:1.0.0`, or `:1` for the newest 1.x). `:beta` carries betas and release candidates, and `:dev` the development branch; neither is meant for production.

`:stable` and `:latest` always point to the same verified release.

**Existing beta installations** (`ghcr.io/lolles1911/clubarr-next`): change only the image reference. Keep the existing container name, the host directory mounted at `/config` (for example `/mnt/user/appdata/clubarr-next`), the database and the encryption key; do not initialize a new config directory or adopt the new default paths. [Migration guide](docs/repository-migration.md).

See the [configuration guide](docs/configuration.md) for environment variables, backup and restore, and safe rollback instructions. Before a production upgrade, follow [Updates](docs/configuration.md#updates) and [Rollback](docs/configuration.md#rollback). Find available image versions in [GitHub Releases](https://github.com/Clubarr/Clubarr/releases) and [GitHub Container Registry](https://github.com/Clubarr/Clubarr/pkgs/container/clubarr).

## Plugins & themes

Extend Clubarr through its built-in Plugin Manager:

- **Extensions:** workflow actions, widgets, event hooks, API endpoints and integration adapters.
- **Themes:** V3 shared visual design tokens and appearance options for admin, member and public surfaces; legacy engine versions remain supported.
- **Language packs:** additional translations beyond the built-in English and Danish experience.

Plugins are stored in `/config/plugins`. The manager supports package validation, signatures, trust confirmation, updates and recovery mode. PHP extensions are trusted code with application-level access, not sandboxed; only install extensions from authors you trust.

[Plugin SDK](docs/plugins/README.md) · [Marketplace registries](docs/plugins/registry.md)

## Architecture & development

| Layer | Technology |
| --- | --- |
| Backend | Laravel 13, PHP 8.3+ (PHP 8.4 in Docker) |
| Frontend | Inertia 3, Vue 3, Vite |
| Database | SQLite by default; optional PostgreSQL, MariaDB or MySQL |
| Background work | Laravel queue and scheduler |
| Deployment | Single Docker image, AMD64 and ARM64 |
| API | Scoped REST API keys and signed outgoing webhooks |

CI runs PHP 8.3/8.4 tests, Pint, Larastan, frontend tests and build, dependency audits, PostgreSQL and MariaDB compatibility, Docker upgrade/restart smoke tests and Theme Engine boundary checks. Chromium, Firefox and Linux WebKit run responsive layout and mounted Vue fixtures; these do not replace testing authenticated pages, actual Safari or real providers.

Read the [development guide](docs/development.md) before contributing, and use [CLAUDE.md](CLAUDE.md) for shared development conventions and current handoff.

## Documentation

| Guide | Description |
| --- | --- |
| [Configuration](docs/configuration.md) | Environment variables, reverse proxy, mail, backups and updates |
| [Media servers](docs/media-servers.md) | Provider setup, member access and capabilities |
| [REST API](docs/api.md) | API authentication and endpoints |
| [Inbound webhooks](docs/inbound-webhooks.md) | Secure provider notifications |
| [Plugins & SDK](docs/plugins/README.md) | Extensions, themes and translations |
| [Theme Engine V3](docs/theme-boundary.md) | Shared presentation, tokens, Studio and review requirements |
| [Security](docs/security.md) | Authentication, permissions and privacy |
| [Development](docs/development.md) | Architecture, coding conventions and tests |
| [Roadmap](docs/ROADMAP.md) | Development progress and production release goals |
| [Changelog](CHANGELOG.md) | Features, improvements and fixes |

## Support & contributing

GitHub is Clubarr's only official support platform.

- **Bugs and feature requests:** [GitHub Issues](https://github.com/Clubarr/Clubarr/issues/new/choose). The forms ask for your Clubarr version, installation, database and affected provider.
- **Questions and setup help:** [GitHub Discussions](https://github.com/Clubarr/Clubarr/discussions).

Remove API keys, passwords and private member data from logs and screenshots.

For vulnerabilities, follow the private reporting process in [SECURITY.md](SECURITY.md).

## Upgrading from a Commerce development build

Clubarr is a standalone member and media administration application. The experimental Commerce payment runtime was retired before the 1.1 stable release; no Paywarr installation is required.

Before upgrading a development database that used Commerce, keep the previous image and a verified backup (including the encryption key). On that image, use the read-only `php artisan clubarr:commerce-retirement-check --json` command to inspect legacy data. The upgrade refuses to remove financial records, configured Commerce settings, retired plugin records, pending or failed legacy jobs, or linked access grants/invitations. Do not manually delete records to bypass the check. Keep the previous image/database available for recovery and reconcile or archive those records separately. Older backups with legacy financial data must be restored in the compatible previous version, not into the new standalone version. Existing ordinary members, invitations, access dates, nonfinancial grants and generic plugin SDK data are retained.

## License

Clubarr is licensed under [AGPL-3.0-or-later](LICENSE). Clubarr provides native integrations with Plex, Jellyfin, Emby and Silo. See [Third-party notices](THIRD_PARTY_NOTICES.md) for attribution and license information.

---

<p align="center"><strong>Clubarr</strong> · Built for self-hosted media communities.</p>
