# Security

What Clubarr does to protect your servers and members. Found a problem?
See [SECURITY.md](../SECURITY.md).

## Accounts and sign-in

- **No open registration.** Accounts are only made by redeeming an
  invitation (or by an admin).
- **Admins must use two-factor sign-in** (an authenticator app, with recovery
  codes) unless you turn that off (at setup, or Settings → Security; it is
  logged). Members can turn it on in their profile.
- Passwords: at least 10 characters with letters and digits (admins 12),
  stored with bcrypt. Sign-in, invitation lookups, sign-ups, password changes
  and Plex sign-in are rate limited per IP.
- **Failed sign-ins are logged** (who and the IP, never what was typed). After
  10 failed sign-ins for one email, that account is locked for 15 minutes,
  even with the right password; any email typed counts the same, so the lock
  says nothing about which accounts exist. Admins can get an alert.
- **A sign-in from a new device is mailed** to the person (Settings →
  Security; needs mail). A device is a random cookie, stored as a hash; the
  first device ever (joining) is not mailed.
- On their profile, people see the browsers they are signed in on and can
  **sign out everywhere else** (with their password). A new email is only
  used once the link mailed to it is opened, and the old address gets a
  notice with a link to stop the change (when mail is on).
- Sessions are encrypted, HTTP-only cookies, `SameSite=Lax`, `Secure` with
  `SESSION_SECURE_COOKIE=true`. A disabled member is refused on every page.
- Members can't reach /admin. Every member action checks that the server user
  is the member's own; IDs from the browser are never trusted.

## Invitations

- Codes are 20 random characters (about 99 bits). They are looked up by a
  hash, and kept **encrypted** (with the key in `/config/app.key`) so admins
  can see and copy them again in the list, like in Wizarr. A leaked database
  alone gives no working links; with the key too, the open ones work, so keep
  backups and `/config` safe. "New link" replaces a code.
- Using an invitation takes a use under a database lock, so two people can't
  take the last one. On failure, Clubarr attempts to remove newly created
  remote users and returns the reserved use. Remote operations are not a
  distributed database transaction: a timeout, failed deletion, a changed
  existing linked account or an outstanding setup link can require manual
  review. Known incomplete cleanup is recorded with server ID and a safe
  reason category in the invitation audit/detail page. Do not retry blindly
  or delete an existing account to compensate; withdraw the affected link if
  needed until review is complete. A warning is historical, not a live check.
- Application approval, renewal and decline lock the pending application
  row; the approval and link insert commit together. Delivery occurs after
  the decision; retry delivery of the existing valid link, not approval.

## Personal links (Import users)

- Random, stored only as a hash (unlike invitation codes), shown once, used
  once (under a row lock), valid 30 days, and refused once the server user
  is linked to someone. Lookups are rate limited.

## Media servers

- API keys, the mail password, two-factor secrets and Silo links are
  **encrypted in the database** with the key in `/config/app.key`, and are
  never sent back to the browser.
- Calls to servers: http(s) only, no credentials in the address, short
  timeouts, **no redirects** (so a server can't send Clubarr's key on to
  another host), tokens only in headers, and errors without keys.
- **Server administrators are never changed**: before disabling, deleting or
  setting a password, Clubarr reads the user and refuses an administrator.
- Plex: the member's Plex token is used once, while signing up, kept only in
  the encrypted session, and never stored. A member who types their Plex
  email instead gets a normal Plex invitation, which they must accept
  themselves; Clubarr never sees their Plex account.
- **Sign in with Plex** on the server form keeps the token plex.tv gives
  in the encrypted session until the server is saved; it is never put in
  the form, so it never reaches the browser.
- **Find Plex** (admins only): with a token, it asks plex.tv (the only place
  the token goes) for the account's servers, then tries each address. Without
  one, it asks the addresses of one private network (the one Clubarr is
  opened on, e.g. 192.168.1.x) on ports 32400 and 32401. Either way an
  address only gets a plain request for Plex's `/identity`, public networks
  are never scanned, and only the server's ID and version are read.

## Invitations

- A link mailed to someone is also kept for the one reminder, encrypted, and
  removed after it, or when the invitation is used or ends.
- The QR code is made in the browser; the link is never sent to another
  service to draw it.
- Members inviting friends choose only who and the words: servers,
  libraries, how long and limits come from the admin's template. Their
  monthly number is checked under a lock, and the action is rate limited.
- Posters on an invitation page come from that invitation's servers and
  libraries only, and only the ones that page listed for that visitor.
- Greetings and welcome texts are plain text everywhere (page and mail).

## Single sign-on and members' own actions

- SSO is OpenID Connect's code flow with PKCE and a one-time state (10
  minutes), as a confidential client; the provider must be on https and its
  discovery document must name the same issuer. Who signed in comes from
  the provider's userinfo endpoint over https with the access token.
- Only existing accounts sign in: by the provider's subject once linked,
  else by an email the provider marks as verified. SSO never makes
  accounts. Members only when turned on; disabled accounts never.
- An admin, or anyone using Clubarr's own two-factor sign-in, is never
  linked on the provider's word alone: they sign in with their password
  (and code) once, in the same browser within 15 minutes, and that links
  it. Otherwise whoever controls the email at the provider would get in
  without Clubarr's second factor.
- An SSO sign-in skips Clubarr's own two-factor step for that session (the
  provider should require it). The client secret is stored encrypted.
- Deleting one's own account needs the current password; their users on
  the servers are deleted first, and if that fails nothing is deleted.
- /apply answers the same whether an email is known, has a hidden bot trap
  and a rate limit, and gives nothing until an admin approves.
- Problem reports and requests only reach the member's own servers and are
  shown only to them; texts are plain (escaped) everywhere.

## Backups, alerts and branding

- A downloaded backup is encrypted with AES-256-GCM, its key made from the
  admin's password with PBKDF2-SHA256 (600,000 rounds). The password is never
  stored; a wrong one changes nothing. Restoring checks the file is an intact
  Clubarr database first, keeps a copy of the current one, signs everyone
  out, and moves the backup's secrets to this installation's key.
- The admin alert webhook is stored encrypted and must be a
  `https://discord.com/api/webhooks/…` address; nothing else is called.
  Alerts never mention anyone (`allowed_mentions` is empty).
- Messages to members are plain text: shown and mailed as written, never as
  HTML.
- Posters from the media servers go through Clubarr, only to members of that
  server; the members' page never waits for a media server (the lists are
  fetched in the background).
- A logo is only PNG, JPEG or WebP (no SVG, which can carry scripts), checked
  as a picture, at most 300 KB.
- The update check only reads GitHub's public list of releases, and can be
  turned off.

## Tracearr, Seerr and Discord

- Their keys and tokens are encrypted like the media server keys, and calls
  go through the same client (no redirects, short timeouts, safe errors).
- A member only ever sees and stops their own streams; the stream ID they
  send is checked against their own.
- Requests are made as the member's own Seerr user, within their weekly
  limit, and only when they have access.
- Posters and TMDB pictures are served by Clubarr (only listed posters, and
  TMDB file names checked), so members' browsers don't contact other hosts.
- Discord linking uses a one-time state in the session against forged
  callbacks, asks only for "identify", and uses the token once; an account
  linked to someone else is refused.
- The waiting list page says the same whether an email is on the list or
  not, is rate limited, and ignores bots (a hidden field).

## First start

Until the first admin exists, every page leads to /setup, which needs the
one-time **setup token** from the container's log. A fresh Clubarr on the
internet can't be claimed by someone else. After setup, /setup is gone.

## Web

- Headers on every answer: `Content-Security-Policy` (only this site, no
  framing, no plugins), `X-Frame-Options: DENY`, `X-Content-Type-Options`,
  `Referrer-Policy: same-origin`, `Permissions-Policy`, and HSTS over https.
  The policy allows inline scripts for the app bootstrap.
- CSRF protection on every form. No requests to outside services from the
  browser (avatars are made locally).
- The container: nginx, the queue and the scheduler run as an unprivileged
  user; only `public/index.php` can be run; hidden files are never served;
  `/config` files are readable only by Clubarr.

## Audit log

Admin → Log keeps who did what: setup, servers, invitations (made, redeemed,
withdrawn, new link), members (changed, disabled, removed), passwords changed,
settings saved. Never passwords or keys.

## API and admin alerts

- API keys are random (`clb_` and 40 characters), shown once and **stored
  only as a hash**. A key reads; making invitations needs a key allowed to,
  and only from a template the admin made. Calls are rate limited per key
  and per IP. Codes, passwords, keys and notes are never in an answer.
- Admin alerts (Discord, ntfy, Telegram, Gotify, a webhook): addresses and
  tokens are stored encrypted, read when sending (never put in the queue),
  calls never follow redirects, and a failure names only the channel. A
  webhook can be signed (HMAC-SHA256 of the body in X-Clubarr-Signature).
- Mail texts written by the admin are plain text; names filled in are
  escaped like everything else in the mails.

## Staff roles, front page and exports

- The front page is off by default. It shows only what you turn on; posters
  have no titles and are served only to the visitor they were listed for.
  Your text is plain text.
- Staff roles: a full admin (no role) may do everything. Every other role
  is a list of permissions (`App\Support\Permission`), checked on the
  server for every admin route (`AuthorizeAdminRoute`; a route without an
  entry is for full admins only) and again in controllers for finer actions.
  Moderators keep exactly what they had: no settings, servers, groups, API
  keys or log, never admins, no member export.
- Only full admins make roles and API keys. Someone allowed to give roles
  gives only roles within their own permissions and never touches a full
  admin. Disabled staff lose every permission.
- Job errors shown in Jobs & queues are cleaned: keys, tokens, emails and
  paths are replaced. Backup verify and restore preview open copies
  read-only and change nothing.
- The member and audit log CSV exports need their own permission and are
  logged. A cell starting with = + - or @ gets a ' first, so a spreadsheet
  never runs it.
- A member's invitation waiting for approval keeps its code and the
  friend's email encrypted, and only until it is decided.

## Linking users, family and Discord commands

- Linking a user someone already has: Jellyfin/Emby check the name and
  password themselves (Clubarr signs in as an app, without its key, and ends
  that session at once); the password is never kept or logged. A server
  administrator, or a user someone here already has, can never be linked.
  Members can try 5 times an hour. A user linked on an invitation is never
  deleted if joining fails.
- Family users are made with the member's libraries and follow the member.
- Discord commands: every request must carry Discord's Ed25519 signature
  (checked with the public key, at most 5 minutes old); anything else is
  refused. Answers are only shown to the one who asks, carry no mentions,
  and say nothing about other members.
- Wizard texts are Markdown from an admin: HTML is shown as text and unsafe
  links are removed; buttons only link to http(s).

## Tickets, mail and push

- Applicants follow their ticket through a private link: a 40-character
  random key, of which only a SHA-256 hash is kept; a new one is made with
  each answer. Looking up links is limited per IP.
- Answers by mail need the ticket's tag in the subject (the ticket number and
  an HMAC of it with the app key, which only Clubarr's own mails carry) and
  must come from the ticket's own address. The IMAP connection is always
  encrypted with the certificate checked, and the password never appears in
  errors or logs. Mail From addresses can be forged by someone who also has
  the tag, so a ticket answer is never trusted as more than a message.
- The mail log keeps the words of a mail encrypted, and never for mails with
  private links (invitations, password links, a guest's ticket link). Only
  full admins see it; sending again is rate-limited and logged.
- Admin mail texts, signatures and newsletters are plain text: escaped, and
  mails are shown in the admin in a sandboxed frame without scripts.
- Leaving the newsletter is a signed link; opening it only asks, and the
  button (or a mail program's one-click POST) unsubscribes.
- Push: browsers may only register endpoints of the real push services
  (Google, Mozilla, Microsoft, Apple) over https, so Clubarr can't be made to
  post elsewhere. A push carries no words and no data; the device fetches its
  messages from Clubarr with the member's own sign-in, each once. The VAPID
  private key is made on first use and stored encrypted.
- "In the club" shows counts, wishes and your messages: never another
  member's name or what anyone watched.

## The club and the site's own look

- Club posts and comments are plain text, escaped, and show the writer's
  name (they choose to write). Reactions show only counts. Posting,
  commenting, reacting, voting and reporting are rate-limited; one report per
  member per post; 3 reports hide a post until an admin decides.
- Pictures are only PNG, JPEG or WebP (never SVG), at most 2 MB, and are
  drawn again with GD, so nothing hidden in the file is kept. They are served
  with their own type, `nosniff` and a CSP that allows nothing.
- Front page text and pages are Markdown: HTML is shown as text and unsafe
  links (javascript:, data:) are removed. Button and picture links must be
  https:// or a path on the site.
- Own CSS can only be changed by full admins. Any `<` is removed, so it can't
  leave its `<style>` tag; the pages' CSP still blocks scripts and pictures
  or fonts from other sites.
- Posters on the front page and behind sign-in never have titles, and only
  those the page listed can be loaded by the visitor.

## Invitation progress

- Opening a link is counted once per visitor's session, and at most 30
  unjoined openings are kept per invitation (bots and reloads add no more);
  they are removed after 90 days. Nothing about the visitor is kept, only the
  time.
- A signed-in admin is never given an invitation's access without choosing
  it; the choice is kept in the session and checked again on joining.


## Access policies, sharing detection and the Security Center (Phase 8)

### What Clubarr collects for this, and for how long

| Data | From | Kept |
|---|---|---|
| IP address of each playback, and whether it was on the server's own network | Jellyfin/Emby `RemoteEndPoint`, Plex `Player.address`/`local` | Cleared after 30 days (Settings → Security → IP retention) |
| Device id, name, client, platform of each playback | the media server | With the play (Phase 6 retention) |
| Media devices per member (first/last seen, plays, last address, trusted, blocked) | the collector | Unused devices deleted after 180 days; trusted/blocked kept; their last address cleared with the IP retention |
| Country of a playback | **only** when the admin turned on local geolocation | Cleared with the IP |
| Security events and enforcement history | Clubarr | Resolved/dismissed events and old actions deleted after 365 days |
| Signed-in browser sessions (IP, user agent) | Laravel's database sessions | Until they expire or are ended |

`clubarr:security-cleanup` runs daily. Members download everything Clubarr
keeps about them (Security → Download my data); admins with
`security.manage` can export or forget a member's security data, and
removing a member deletes all of it.

### Geolocation

Off by default and fully local. To use it, download a free IP-to-country
file (DB-IP "IP to Country Lite" CSV, CC BY 4.0, or IP2Location LITE DB1)
into `/config/geo/`, run
`php artisan clubarr:geo-import /config/geo/<file>.csv` in the container's
console, then turn it on under Settings → Security. Clubarr never sends a
member's IP address anywhere. Country-level only: VPNs, mobile carriers and
satellite links make IP geolocation imprecise, and the detection treats it
so (impossible travel needs two countries over 1,000 km apart and a speed
above 900 km/h).

### What can be enforced, per server

| | Jellyfin / Emby | Plex | Silo |
|---|---|---|---|
| Stop one stream | Yes (`/Sessions/{id}/Playing/Stop`) | Yes with Plex Pass (`/status/sessions/terminate`) | No (no sessions API) |
| Message on the screen | Yes | No | No |
| Transcode / Direct Stream / bitrate | The server refuses it (user policy, opt-in "apply") | Watched; stream stopped | Not seen |
| Suspend / revoke | Yes (server user disabled) | Yes (share removed/disabled) | Yes |

Rules a server can't act on are marked "monitored only"; Clubarr never
claims to enforce them.

### Safeguards against wrong sanctions

- New policies only watch (monitor mode); dry-run records what would happen.
- A violation must last the grace period; a policy acts at most once per
  cooldown; each repeat in 30 days climbs one step of its ladder.
- Suspend and revoke need the global "automatic sanctions" switch, the
  policy's own "allow sanctions", and by default an admin's approval.
- A policy's allowed times are in the club's time zone (the container's
  `TZ`; Unraid sets it), shown in the editor.
- At most one automatic suspension per member a day; more than five
  members at once are all held for review.
- Admins and exempt members are never covered; a member someone disabled
  by hand is never "reactivated" by a suspension ending.
- Sharing detection is a suspicion: it needs the threshold **and** two
  signals, explains each signal, and never sanctions anyone by itself.
- IP addresses are masked in the Security Center unless an admin reveals
  them, which is audited. Every action is in the audit log.

### Sign-in and sessions

Existing protections stay (lock after 10 failed passwords for 15 minutes,
throttles, two-factor for admins, single sign-on, API key scopes). New:
a lock becomes a security event; admins can end a member's sign-ins or
sign them out everywhere (also done on every suspension or revocation);
members see their signed-in browsers and can sign out the others.

## Media server reconciliation

Library and user sync share a per-server cache lock with a bounded 15-minute
lease. A held library catalogue does not remove stored rows: empty replies
cannot erase the catalogue, and a nonempty missing set must be observed again
at least 60 seconds later. Existing account and invitation selections are not
rewritten. Sync failures and held/partial results are shown separately from
successful refresh timestamps. Remote reads and unrelated member/admin actions
are not part of one transaction; the guard reduces accidental removals but is
not a guarantee that every provider response is complete or that concurrent
remote changes cannot occur.
