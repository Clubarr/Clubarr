# Inbound integration webhooks

Initial support: Seerr, Sonarr and Radarr. All receivers are disabled by default.
These are separate from Clubarr's outgoing webhooks and REST API credentials.
Use HTTPS (or a trusted isolated network); never put a secret in the URL.
Configure a reverse-proxy body-size limit as well as the application limit of 64 KiB.
The sender needs access to Clubarr's POST endpoint.

## Setup

Full administrators can manage incoming webhooks under Admin → Integrations → Inbound webhooks. Choose environment (default), managed (new encrypted secret), or disabled (even when an environment variable is set). Switching away from managed clears its stored secret. Generate/copy a new secret before saving; the saved token is never returned. Rotation takes effect immediately for new deliveries. Latest 30 processed notifications come from the audit log; tests, duplicate/rejected/queued-but-unprocessed notifications are not a delivery history. Existing environment-only deployments are unchanged.

### Environment alternative

Generate a distinct random secret for each provider, for example
`openssl rand -hex 32`. Set the following environment variable in the Clubarr
container (Unraid Docker template) and restart the container so configuration is
reloaded:

| Provider | Environment variable | POST path |
| --- | --- | --- |
| Seerr | CLUBARR_WEBHOOK_SEERR_SECRET | /api/integrations/seerr/webhook |
| Sonarr | CLUBARR_WEBHOOK_SONARR_SECRET | /api/integrations/sonarr/webhook |
| Radarr | CLUBARR_WEBHOOK_RADARR_SECRET | /api/integrations/radarr/webhook |

Use independent URL-safe random tokens of 32–128 characters; do not reuse API keys.
Rotating the environment secret requires updating the sender and reloading Clubarr.

In Seerr, Settings → Notifications → Webhook, set the webhook URL and
Authorization Header to `Bearer YOUR_SEERR_SECRET`. Use a JSON payload
containing the notification type and request/media data for duplicate differentiation:

```json
{
  "notification_type": "{{notification_type}}",
  "{{request}}": {},
  "{{media}}": {}
}
```

Select request notifications. The supported types are MEDIA_PENDING,
MEDIA_APPROVED, MEDIA_AVAILABLE, MEDIA_FAILED, MEDIA_DECLINED,
MEDIA_AUTO_APPROVED, MEDIA_AUTO_REQUESTED and TEST_NOTIFICATION.

In Sonarr/Radarr, Settings → Connect → Webhook, select POST, the matching URL
and add a custom header Authorization = Bearer YOUR_PROVIDER_SECRET.
Leave basic auth fields empty. Enable import, grab or health notifications
as desired. Test, Grab, Download, Health and HealthRestored are accepted.
Download requires the native series.tvdbId (Sonarr) or movie.tmdbId (Radarr).
Other event types are rejected; do not enable unsupported event notifications.

Provider references:
- https://docs.seerr.dev/using-seerr/notifications/webhook/
- https://github.com/Sonarr/Sonarr/tree/develop/src/NzbDrone.Core/Notifications/Webhook
- https://github.com/Radarr/Radarr/tree/develop/src/NzbDrone.Core/Notifications/Webhook

## Behaviour

200 = test or duplicate, 202 = accepted for processing, 401 = invalid
credentials, 404 = unsupported/disabled receiver, 413 = too large, 415 =
not JSON, 422 = unsupported/invalid event, 429 = throttled, 503 = temporarily
unavailable. The 202 response is not a guarantee of completed processing.
Exact duplicate bodies per provider are suppressed for five minutes in the
shared cache. Native bearer credentials do not authenticate a timestamp or
delivery ID, so this is not indefinite replay protection. Only allowlisted
provider/event and an optional bounded numeric title ID are queued/audited.
Raw payloads, credentials and sender-supplied URLs are not stored by the receiver.

Arr import signals bring forward at most 25 matching processing/partial
requests. The existing per-request lock and minute scheduler protect against
overlap. The original stored connection still verifies availability;
a webhook does not submit requests, mark titles ready or grant access.
Normal polling remains enabled, including when a sender or worker is down.
A provider-wide hint can match multiple configured Arr instances; each
request checks its own configured endpoint.

In Automation, choose the event "An integration sent a notification".
Use Event detail to filter provider and event; title_id is supplied for
Arr imports. No user or server subject is inferred from the payload.
Existing workflow permissions, action limits and approval gates apply.
Discord's signed slash commands and outgoing webhooks are unchanged.

Live interoperability with the installed provider versions and durable replay
protection remain verification/expansion work. Do not expose the receiver
until you configure the secrets and rate/body limits on your proxy.
