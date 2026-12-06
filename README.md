<p align="center"><img src="public/clubarr-icon.png" width="96" alt=""></p>

# Clubarr Next

Clubarr Next is a fresh-install edition of Clubarr. Members start on the
member dashboard, and admins start at `/admin`. The app uses Laravel with Inertia
and Vue for the member area, setup, account security and administration. It builds on the original Clubarr integrations.

**Invitations, accounts and a member page for your Plex, Jellyfin, Emby and
Silo servers.** Self-hosted, one Docker container. *Beta.*

- **Invitations**: a link per person or group, valid until a date, for a
  number of uses, with the servers and libraries you choose, and access for a
  number of days (or until you remove it). A welcome page in steps with
  your greeting and posters, a proper mail, QR code and share button,
  Discord message, templates, many at once, reminders, and members
  inviting friends within a monthly number.
- **Members get their own account** (email and password, optional
  two-factor sign-in; required for admins unless you turn it off) and a page with their servers, user names, how to open
  them, when access ends, and a new password for watching.
- **Every server the way it works**: Jellyfin and Emby users are made for
  them; Plex is shared with their own Plex account (sign in with Plex, or
  just type the Plex email);
  Silo users are made on Silo's own page.
- **Admin**: media servers, invitations, members (pause, end, remove),
  importing users who already exist on a server, mail, and a log of
  everything.
- **Automatic**: access that ends pauses the users on the servers, with a
  mail a few days before.
- **Tracearr**: members see what plays on their users (and stop it), their
  devices, hours watched and posters; a limit on streams at the same time.
- **Requests** use a shared Radarr connection for films and Sonarr for series, or Seerr for both. Direct requests count missing episodes individually and return quota for unavailable titles at the deadline.
- **Discord**: members link their account and get a role while they have
  access.
- **Member limit per server** and a **waiting list** that invites the next
  in line by itself.
- **A member area worth coming back to**: membership and days left at a
  glance, a button per server, what is new on their libraries, a guide to
  get started on their device, requests with popular titles and where each
  stands, and a profile where they choose language and which notifications
  come by mail, push or Discord. Light and dark, phone first, in English
  and Danish.
- **Messages** to all members or one server's: by mail, Discord and a banner
  on their page.
- **Alerts for you** in a Discord channel (new member, server down, waiting
  list, stream limit, new version), each on or off.
- **Backups**: every night in `/config/backups`, and a password-locked file
  to download; restore from either.
- **Your look**: your logo and accent colour.
- **Members help themselves**: ask for more time, report a problem, a
  weekly mail of what is new, delete their account.
- **Automatic**: servers kept in step, inactive members paused, server users
  removed after access ends, applications to join, Seerr users at once.
- **Single sign-on** with OpenID Connect (Authentik, Authelia, Keycloak).
- English, and Danish for most of it.

## Install

```yaml
services:
  clubarr:
    image: ghcr.io/lolles1911/clubarr-next:beta
    container_name: clubarr-next
    restart: unless-stopped
    ports: ["8080:8080"]
    environment:
      APP_URL: "https://club.example.com"   # the address people open
      TZ: "Europe/Copenhagen"
    volumes:
      - ./clubarr-next-config:/config
```

Start it, then read the **setup token** in the log
(`docker logs clubarr-next`) and open Clubarr in your browser. On **Unraid**, use
[the template](unraid/clubarr.xml).

Then add a server under **Admin → Media servers**, set up mail, and create
an invitation. An invitation can include multiple servers, with a choice of
libraries for each. Configure Sonarr or Radarr under **Admin → Request settings** to grant Requests on an invitation with a weekly limit. Seerr can also be used.

Use a new config directory when starting Clubarr Next alongside Clubarr.

To install from a source checkout, build the image from the repository root
with `docker build -t ghcr.io/lolles1911/clubarr-next:beta .`. Then use the
Compose example above.

## Documentation

- [Configuration](docs/configuration.md): addresses, reverse proxy, mail, backups
- [Media servers](docs/media-servers.md): what each server needs
- [Security](docs/security.md): how Clubarr protects your servers and members
- [Development](docs/development.md): structure, tests, adding a server type
- [Roadmap](docs/ROADMAP.md) and the [foundation audit](docs/audit/foundation-audit.md)

## License

[AGPL-3.0-or-later](LICENSE). Clubarr's API calls for Jellyfin, Emby and Plex
follow those used by [Wizarr](https://github.com/wizarrrr/wizarr) (MIT).
