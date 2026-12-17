# Configuration

Clubarr is set up in the browser (Admin → Settings). The container only needs
a few environment variables:

| Variable | What |
|---|---|
| `APP_URL` | The address people open Clubarr on, e.g. `https://club.example.com`. Invitation links and mails use it. |
| `TRUSTED_PROXIES` | Behind a reverse proxy: its IP or network (`172.18.0.0/16`), so Clubarr sees the real visitor IP (for rate limits and the log) and https. `*` trusts everyone; only use it when Clubarr is not reachable except through the proxy. |
| `SESSION_SECURE_COOKIE` | `true` when Clubarr is only reached over https. Recommended. |
| `TZ` | Time zone, e.g. `Europe/Copenhagen`. |
| `PUID` / `PGID` | The user and group Clubarr runs as and owns `/config` with (Unraid: 99/100). |
| `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Optional MariaDB (`mariadb`), MySQL (`mysql`) or PostgreSQL (`pgsql`) instead of the built-in SQLite. Every test runs on PostgreSQL 17 and MariaDB 11 in CI. |
| `DB_JOURNAL_MODE` | SQLite: `wal` (default) lets pages, the queue and the scheduler read while one of them writes. `delete` is the old mode, e.g. for a database on a network share where WAL causes trouble. |
| `DB_BUSY_TIMEOUT` | SQLite: milliseconds a write waits for another one to finish (default 15000). |
| `DB_QUEUE_RETRY_AFTER` | Seconds before a job whose worker stopped is tried again (default 1860, longer than the longest job). |
| `CLUBARR_SKIP_UPDATE_BACKUP` | `1` skips the copy of the database made before an update migrates it (see Updates). |
| `CLUBARR_PLUGINS_PATH` | Where installed plugins, themes and language packs live (Docker: `/config/plugins`). |
| `CLUBARR_SAFE_MODE` | `1` starts Clubarr without running any plugin code (recovery mode); language packs still load. |
| `CLUBARR_PLUGIN_KEYS` | Comma-separated base64 ed25519 publisher keys whose signed plugins count as verified (more can be added under Plugins → Marketplace). |

## /config

| File | What |
|---|---|
| `clubarr.sqlite` | The database (with SQLite). |
| `app.key` | The encryption key. API keys, the mail password and two-factor secrets are encrypted with it. **Without it they can't be read**, so back it up with the database. |
| `setup-token` | Exists only until the first admin is made. |
| `backups/` | Optional scheduled copies of the database (the newest 7 by default), and one made before each update that changes the database. `CLUBARR_BACKUP_PATH` puts them elsewhere. |
| `geo/` | Optional: an IP-to-country CSV you put here for local geolocation (`php artisan clubarr:geo-import /config/geo/<file>.csv`); off until turned on under Settings → Security. |
| `plugins/` | Installed plugins, themes and language packs (their settings are in the database, encrypted). Kept across container updates. `plugins/.safe-mode` turns on recovery mode. |
| `clubarr.sqlite-wal`, `clubarr.sqlite-shm` | SQLite's write-ahead log, next to the database while Clubarr runs. Back them up with it (or stop the container first); the backups Clubarr makes itself don't need them. |

Back up the whole folder and keep the backup private. Protect the original encryption key and any externally supplied `APP_KEY` separately. For an existing nonempty SQLite database, startup refuses to generate a replacement key if `/config/app.key` is missing or empty and no `APP_KEY` was supplied. Restore the original key before starting. This does not verify that a supplied key matches the database. External databases require their own backup/key-management procedure.

## Backups

Admin → System → Backups.

- **Automatic**: off by default. Choose a frequency under Schedule and save to enable it. Daily backups default to 03:41, and the newest 7 are kept in `/config/backups` unless configured otherwise. Existing explicitly saved schedules are preserved. **Back up now** makes a manual copy. Pre-migration and pre-restore safety copies are unaffected.
- **Download a backup**: the database and the encryption key in one file,
  locked with a password you choose (it is not saved anywhere). With it you
  can move Clubarr to a new machine: install it, make the first admin, then
  **Restore from a file**.
- **Restoring** replaces everything. The current database is copied to
  `/config/backups` first, and everyone signs in again. A backup from another
  installation has its secrets moved to this one's key; nothing to restart.
- With MySQL/MariaDB or PostgreSQL, back up the database with its own tools
  (and keep `app.key`).

The Docker image accepts encrypted backup file uploads up to 32 MiB on the backup preview and restore routes (34 MiB total request including form overhead). Other nginx routes retain the 4 MiB body limit. A reverse proxy may impose a lower limit. Very large or highly compressed databases may also exceed PHP's processing memory; use a stopped, consistent config/database backup and the documented recovery procedure instead. Preview does not restore anything. Never restore production credentials into a connected test environment.

## Updates

Pull the new image and recreate the container (on Unraid: Check for updates,
then Apply). At start, before the database is changed:

1. When the update has migrations to run, Clubarr copies the database to
   `/config/backups/clubarr-before-update-<old version>-<time>.sqlite`. If
   that copy can't be made (a full disk, wrong permissions), the container
   stops with a message in the log instead of migrating.
2. The migrations run.
3. The health check (`/up`, which also reads the database) turns healthy.

### Rollback

Before every update, record the exact running versioned image tag or digest and make a stopped, consistent copy of the entire config directory, including the original key and installed plugin files. For an external database, make a consistent native database backup and verify recovery. Code-only updates do not make an automatic pre-migration copy.

If an upgrade fails, stop the new container and preserve its config and logs separately. Restore the pre-update config and any external database backup to a separate staging location first; use the previous pinned image with matching data. Do not start an old image against a newer migrated production database. After confirming the staged rollback, switch back to the restored data and pinned image. Never delete or regenerate the original key to fix startup. Changes after the selected backup are lost; provider-side changes are not undone.


## Stopping

On `docker stop`, Clubarr stops taking requests, finishes the ones it has,
and lets the queue worker finish its job. Give it 30 seconds: the Unraid
template sets `--stop-timeout=30`, and the Compose example
`stop_grace_period: 30s` (Docker's default is 10 s). A message or newsletter
to every member that is still sending when the container stops is not
resumed; the members already sent to keep it, the rest don't get it.

## Notifications

Admin → System → Notifications: tick what you want to hear about (a new
member, a media server that stops answering and comes back, someone on the
waiting list, a stream stopped for the limit, an account locked after
failed sign-ins, a new Clubarr version), and where:

- **Discord**: a webhook URL (the channel → Edit channel → Integrations →
  Webhooks → New webhook → Copy webhook URL).
- **ntfy**: the topic's address (e.g. `https://ntfy.sh/a-long-random-name`)
  and, for your own ntfy, an access token.
- **Telegram**: a bot token from @BotFather and the chat's ID.
- **Gotify**: its address and an application token.
- **Webhook**: any address; Clubarr posts JSON `{"site", "text", "time"}`.
  With a secret, `X-Clubarr-Signature: sha256=<HMAC-SHA256 of the body>`.

**Send a test message** tries every channel that is set up.

## Mail texts

Admin → Mail → Mail texts: the subject and words of the welcome mail and
the "access ends soon" and "access has ended" mails. `{name}`, `{site}`
and `{date}` are filled in; an empty field uses Clubarr's own text.

## API

Admin → System → API keys. See [api.md](api.md).

## Front page, pages and pictures

Admin → Site:
- **Front page**: off by default (the address goes to sign-in). On, visitors
  see the blocks you put in order: the top (title, text, sign-in/apply/
  waiting-list buttons, a background picture, posters or two colours), text
  (Markdown), a picture, posters, server status, questions and answers,
  buttons with your own links (https:// or a path such as /p/rules), and links
  to your pages. Posters are only shown when "Posters may be shown to
  visitors" is on. Signed-in members always go to their page.
- **Pages**: your own pages at `/p/<address>`, in Markdown, published or not,
  and in the menu at the top of the front page if you like.
- **Pictures**: PNG, JPEG or WebP up to 2 MB. They are public (like the
  logo); each has an address you can use in pages: `![text](/site-images/…)`.
- **Look**: theme, accent colour, font, animations, logo, app icon (square,
  at least 192 px; cut to the middle), the background of the sign-in page
  (the theme's, a picture, posters or two colours; also on invitations,
  applying and the waiting list if you like), and **own CSS** added last to
  every page.

## Planned maintenance

Servers → Maintenance → Plan maintenance: a server (or all), from and to,
and a note. "Tell the members now" sends a mail and a Discord message and
shows a banner until it ends. While it lasts, "server down" alerts for it
are not sent.

## Moderators

Members → (an admin) → Admin role: Moderator. Moderators handle members,
invitations, requests, applications, problems and messages. They don't see
settings, servers, groups, API keys or the log, can't change admins, and
can't export members.

## Wizard

Servers → Wizard. Steps are "before joining" (they show as pages on the
invitation, between Welcome and the account) or "after joining" (on Get
started, and under Help as guides), for one server or all. **Add ready-made
steps** adds "What is it?", "Get the app" and "Tips" for a server's type.
The text is Markdown; a step can have a button with a link. **Bundles** are
sets of steps of their own: choose one on an invitation (or template), and
it replaces the standard steps for those who use it.

## Member directory

Full administrators see all accounts by default, with their own account first. Use **Members only** or **Administrators only** to narrow the list.

## Users that already exist

- **Members → Add member**: optionally choose a server and an existing user when you create the member. You can set an access end date, stream limit and request quota in the same form.
- **On an existing member** (Media server access → Link an existing server user): link their existing access on another server. Linking keeps their server password and library permissions as they are.
- **Members themselves** (their page, "I already have a user on a server",
  and on an invitation): Jellyfin and Emby, with that user's name and
  password, which only the server checks. Turn it off under Settings →
  Invitations.
- **Import users** on a server still brings in many at once.

## Members' own choices

Settings → Members: extra users for their family (Jellyfin/Emby, with the
member's libraries; paused and removed with the member, streams count as
the member's), pausing their access for up to the days set (the time is
added to their end date; it ends by itself), and the servers members may
move to (not Plex).

## Movie nights and challenges

Members → Movie nights: a title, a time and who it is for. Members see a card,
press "I'm coming", and get a reminder (mail and Discord) up to two hours
before. Members → Challenges: what counts (films, episodes or hours), a goal
and dates; members see their progress, and **Results** shows who is furthest.
Counted from Tracearr, Tautulli, Jellyfin/Emby or Silo.

## Discord commands

Integrations → Discord: copy the application's **public key**, set its
"Interactions endpoint URL" to `<APP_URL>/api/discord/interactions` (Clubarr
must be reachable on https), and press **Register commands**. Members who
linked Discord get /access, /stats and /password; anyone on your server gets
/status. Answers are only shown to the one who asks.

## Checks and status

Admin → System → **Checks** lists what may be wrong or waiting, worst first.
Settings → Members → "A public status page at /status" shows the servers,
their uptime (checked every five minutes, kept 90 days) and planned
maintenance, without anything about members.

## When a link fails

- An invitation that ended or was used up shows **Ask for a new link**. The
  request is under Applications as "New link"; **Send a new link** mails a
  new invitation like the old one (servers, libraries, limits).
- A Silo user that was never finished: **Get a new link** on the member's
  page, at once.
- The password for watching is changed on the member's page ("New
  password"); the sign-in page says so.

## Messages to members

Admin → Messages → New message: a title and text, to all members or one
server's members, by mail, as a Discord message (members who linked Discord)
and/or as a banner on their page until a date.

## Look

Site → Look → **Theme**: Foyer (Clubarr's own: graphite, a warm amber
light, a membership card on the members' page and invitations as a ticket;
the default for new sites), Streaming (dark, posters, glass cards; the
default before 0.15, and kept by sites that never chose), Midnight (navy
cards) or Classic (light or dark, as before 0.11). Lists in the
admin are tables in every theme.
The accent colour, font, logo (PNG, JPEG or WebP, at most 300 KB) and app
icon are used in every theme; without an accent colour each theme has its
own. With the theme's own background, Streaming shows posters behind sign-in
only when "Posters may be shown to visitors" is on (Site → Front page).

Settings → General: **Tell me when a new Clubarr is out** checks GitHub's
public list of releases once a day and shows a notice on the dashboard.

## Reverse proxy

Point the proxy at port 8080 and set `APP_URL`, `TRUSTED_PROXIES` and
`SESSION_SECURE_COOKIE=true`. Clubarr sends its own security headers; the
proxy should not add a conflicting `Content-Security-Policy`.

## Tracearr, Tautulli, Sonarr, Radarr, Seerr and Discord

Open **Admin → Integrations** to configure or test the API connections. The same page links to Discord settings.

- **Tautulli** (Plex): its address and API key. Used for what members watch
  when Tracearr is not set up.
- **Sonarr and Radarr**: their addresses and API keys. Gives "Coming soon"
  on the members' page.

- **Tracearr**: its address and a public API key (Tracearr → Settings →
  Data & API, starts with `trr_pub_`). Gives My devices, stream limits,
  numbers and posters.
- **Overseerr / Jellyseerr**: its address and API key (Seerr → Settings →
  General). Members request as their own Seerr user, so it must be connected
  to the same Jellyfin/Emby or Plex. If Seerr has "CSRF Protection" on, turn
  it off (Settings → Network), or API calls are refused.
- **Discord**: an application at discord.com/developers with a bot. Add the
  redirect shown under Settings (`<APP_URL>/discord/callback`) under OAuth2,
  invite the bot to your server with **Manage Roles**, and put the bot's
  role above the members' role. Enter the application ID, client secret,
  bot token, your server's ID and the role's ID (Discord → Settings →
  Advanced → Developer Mode, then right-click → Copy ID).

## Member limit and waiting list

Set **Members at most** on a server. Under Settings → Waiting list choose
the invitation the waiting list copies (its servers, libraries and limits).
Share `<APP_URL>/waitlist`. In **Management → System → Automation** you can
use a shared queue or let visitors select separate server queues. Members who
choose several servers keep each position independently. Existing entries
keep their original queue. When automatic invitations are enabled, Clubarr
checks for places every 10 minutes and reserves each offer for 24, 48, or
72 hours. Disabled servers and servers with a reported outage are skipped.
Failed email delivery releases the place and appears under **Needs attention**
and **Admissions → Waiting list**, where an admin can retry it.

Members paused for inactivity can use **Request access again** on the
sign-in page or My access. Choose regular queue order, priority for returning
members, or an admin review. The one-time link in the email restores the
existing account on the selected server. Admins can manually invite a new
applicant even when capacity has been reached.

## Mail

Admin → Mail → Mail settings: an SMTP server (STARTTLS on 587 or TLS on 465),
the user name and password, and a from address. **Send a test mail to me**
checks it. Without mail, Clubarr works, but members don't get welcome mails,
password links or reminders.

- **How mails look**: your logo (or name) and accent colour on top; a
  signature (instead of "Regards, <name>") and a line of small print.
- **Mail log** (Mail → Mail log, full admins): every mail sent. The words are
  kept encrypted for the days set (30; 0 keeps no log) and can be read and
  sent again, except for mails with private links (invitations, waiting-list
  invitations, password links, an applicant's ticket link), whose words are
  never kept.
- **Monthly report**: on the 1st, full admins get last month's numbers.
- **Newsletters** (Mail → Newsletters): to members who asked for it (a tick
  box when joining, off by default, or My page → Settings). "Send now", or a
  time to send it. "Add what is new" lists each member's own new titles of
  the last month. Every newsletter has a link to leave it and the
  `List-Unsubscribe` headers for one-click unsubscribe.
- **Answers by mail (IMAP)**: give the mailbox of the from address (IMAP over
  TLS, 993, or STARTTLS, 143). Every 5 minutes Clubarr reads its unread mails
  and marks them read, so use a mailbox only for Clubarr. An answer is taken
  only when the subject has the ticket's tag (`[#12-ab12cd34]`) and it comes
  from the ticket's own address; automatic replies are skipped, and the quoted
  mail below the answer is cut off.

## Tickets

Members write to you under Help; people who applied get a ticket for their
application with a private link in the mail (no account needed). Admin →
Members → Tickets: answer, set the category, priority and who handles it,
close or open again. The menu shows how many wait for an answer. Closed
tickets are removed with old requests (Settings → Automation).

## The club

Members → Club (members see it as "Club"): what happens, members' posts and
comments, and emoji reactions (only counts are shown). Members with access
write; paused or ended members only read. After 3 reports a post is hidden
until you decide under Admin → Members → Club posts (keep, hide, delete).
Settings → Members turns posts off; the club then only shows what happens.

## Wishes, "In the club" and phone notifications

Settings → Members:
- **Wishes**: members wish for titles and vote. Admin → Members → Wishes,
  most votes first; "Added" or "Not this time" tells everyone who voted.
- **"In the club"** on members' page: wishes, your messages, planned
  maintenance on their servers, and how many new titles and members this week.
  Nothing about who watched what, and no other member's name.
- **Notifications on the phone**: members turn them on per device on My page
  → Settings (the browser asks first; needs https). They then get the same
  messages as by Discord (answers, wishes, requests) as notifications. On an
  iPhone, Clubarr must be added to the home screen first.

## Invitations

Admin → Settings → Invitations: the welcome text on every invitation page,
the reminder (days; 0 = off), and members inviting friends (a number a
month and the template their invitations copy). Templates are made under
Invitations → New → "Save as a template instead". With "I approve each
invitation first", a member's invitation works (and is mailed) only after you
approve it under Invitations. **Many at once** on the
invitations list mails a personal single-use link to each email.

**How far** on the invitations list, and **Who got how far** on each
invitation: opened the link, made an account (or added it to one they had),
and per server active or waiting (a Plex share to accept, a Silo user to
finish on Silo's page). People stuck for 2 days show under "Needs you";
**Remind those waiting** messages them (mail, Discord, phone; once a day at
most), and **Check with the servers** looks again at once (Clubarr also does
every hour). Opened links nobody joined with are forgotten after 90 days.

Use **Manage setup** on a pending server in the invitation progress to open
that server card under the member. **Check this server** verifies only that
account. Jellyfin and Emby can report actual library permissions for comparison
with Clubarr's saved selection. For a pending Plex share, an admin can email
the member a setup reminder. An expired or missing Silo link can be replaced
from the same card. The member gets the new link from **My access**.

Opening an invitation link while signed in adds it to that account. An admin
is asked first (**Sign out and join as someone new**, or **Add it to my own
account**), so to try a link yourself, sign out, or use a private window.

## Automation

Use **Management → System → Automation** to choose whole-membership pauses
or separate pauses for each server. A server rule can override the number
of inactive days, warning days and activity signal. Choose media and portal
activity, playback history only, or Clubarr logins and visits. Plex playback
needs a matching online server in Tracearr. When a linked account cannot be
verified, the decision waits for data.

**Preview** shows pending decisions and their reasons. **Preview only** sends
no warnings and pauses no accounts. **Approve pauses here** sends warnings
on schedule and requires an administrator to approve a pause. Group and
member exceptions protect access, and an administrator can give a member or
one server account extra time. Successfully paused server accounts release
their seats for the waiting list.

The separate expiry setting removes media accounts a set number of days
after access ends. Both checks run daily at 05:13. Set either to 0 to turn
it off. Servers are synced every 15 minutes.

**Old data** is removed every night after the days set (0 keeps it): the
log (365), invitations that ended or were used up (90; never templates),
and decided requests, closed reports and old waiting-list entries (180).

## Media server clean-up

Media servers → **Clean up** (shown when a server has users no member has):
choose which of them to delete on the server. Server administrators are
never listed; to keep someone, use **Import users** instead.

## Groups

Admin → Members → Groups: e.g. "Family" with rules for everyone in it
(access never ends, streams at once, requests a week, may request). In
several groups, a member gets the most generous. An invitation can put new
members in a group.

## Sign-in security

After 10 failed sign-ins, an account is locked for 15 minutes. Settings →
Security → "Mail people when their account is signed in to from a new
device". People see where they are signed in on their profile and can
sign out everywhere else.

## Applications

Enable the public `/apply` page under **Settings → Invitations**. Applicants
can select one, several, or all active media servers. Optional packages
limit the choices to the servers in the selected invitation template.
Add your own questions in Settings, up to five. Review the selection in
**Admin → Admissions** and approve it with a template that includes every
requested server. The resulting invitation includes the selected servers.

## Single sign-on

Settings → Security → Single sign-on. In your provider (Authentik,
Authelia, Keycloak, ...) make an OpenID Connect client (confidential, code
flow) with the redirect URI shown, scopes `openid email profile`, and
copy the issuer URL, client ID and secret into Clubarr. People sign in to
their existing account by a verified email; SSO never makes accounts. Turn
on "Members may use it too" to offer it to members. Require two-factor at
the provider: an SSO sign-in skips Clubarr's own.

## Plex playback in Management

When Tautulli is the active viewing source, **Management → Watching now** shows the playback mode, reported buffering, codecs, stream bitrate and hardware flags available for each Plex session. Tracearr takes precedence when both sources are configured.

## Direct member requests

Open **Admin → Request settings**, choose a media server, and add Radarr for
films or Sonarr for series. Load the quality profiles and root folders from
the service, select the ones that belong to that media server, and save.
An address already entered under **Integrations** can reuse its saved API key.

Under **Shared request source**, choose the Radarr and Sonarr connections
for your shared library, or select Seerr for both films and series. In
Automatic mode, Clubarr uses configured Radarr or Sonarr connections first,
and Seerr when neither is configured.

Enable **Allow requests** on an invitation or member. Members with active
media access use the same request pipeline and see links to libraries where
they can play titles. Their weekly quota covers all requests. A direct film request uses one
request. A direct series request uses one request per aired episode still
missing among the episodes selected. Clubarr reads Sonarr's public series metadata
when a show has not yet been added to Sonarr. The member sees how many requests
will be used before confirming.

Set the request deadline under **Request settings**. Clubarr checks Radarr and
Sonarr on a schedule and returns the quota used for content still missing at
the deadline. A return only affects the current quota if the original request
is still within the weekly quota window. Changing the deadline applies to
new direct requests.

## Repository and container image migration

See [the migration guide](repository-migration.md) before switching from the legacy image. Preserve the existing `/config` mount, encryption key, database and container settings.
