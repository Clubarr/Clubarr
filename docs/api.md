# REST API

Other programs (Home Assistant, a script, a dashboard) can read Clubarr's
status, members and invitations, and make invitations from a template.

## Keys

Admin → System → **API keys** (full admins only) → New key. The key (`clb_…`) is shown once;
only a hash of it is stored. Revoke a key to stop it at once.

### Scopes

A key can be limited to scopes. A key without scopes (every key made before
0.35) works as before: it reads status, members and invitations, and makes
invitations when "May make invitations" is on.

| Scope | Allows |
|---|---|
| `status:read` | `GET /status`, `GET /health` |
| `members:read` | `GET /members` |
| `invitations:read` | `GET /invitations` |
| `invitations:write` | `POST /invitations` |
| `webhooks:manage` | `GET/POST/DELETE /webhooks` |
| `metrics:read` | The Prometheus plugin's `/plugins/clubarr/prometheus/metrics` |

Plugins can add endpoints with scopes of their own; they are listed when
you make a key and in the OpenAPI document.

Send the key in a header with every call:

```
Authorization: Bearer clb_…
```

Limits: 60 calls a minute per key unless the key has its own limit
(1–6000), 120 per IP, and 100 new invitations or webhooks an hour per key.
Over the limit, the answer is `429`.

`GET /api/v1/openapi.json` (no key needed; it holds no data) describes every
endpoint, including those enabled plugins add, with the scope each needs.

## Endpoints

All answers are JSON. Times are ISO 8601.

| Call | What |
|---|---|
| `GET /api/v1/status` | Version, number of members (total, with access, paused), the servers (online or not), open invitations. |
| `GET /api/v1/members?page=1` | Members, 100 per page: name, email, paused, when access ends, last seen, groups, server users. |
| `GET /api/v1/invitations` | Templates and open invitations: label, uses, servers, when it ends. Never the codes. |
| `POST /api/v1/invitations` | Makes an invitation from a template (the key must be allowed to). |
| `GET /api/v1/webhooks` | Webhook endpoints made through the API (never their secrets; the ones added on the page are not shown). |
| `POST /api/v1/webhooks` | Adds one: `{"name", "url", "events": [...]}`; the answer has its `secret`, once. Through the API the address must be public https. |
| `DELETE /api/v1/webhooks/{id}` | Removes one made through the API. |
| `/api/v1/plugins/<vendor>/<name>/<path>` | Endpoints enabled plugins add. |

### Make an invitation

```
POST /api/v1/invitations
{"template_id": 3, "label": "For Sam", "max_uses": 1, "expires_in_days": 7, "email": "sam@example.com"}
```

Only `template_id` is needed: servers, libraries, how long and limits come
from the template. Defaults: 1 use, ends in 7 days. With `email`, Clubarr
mails the link too. Templates with missing selected libraries, disabled or
no assigned servers return 422 before creating a link. The answer has the link, once:

```
201 {"id": 12, "link": "https://clubarr.example.com/join/…", "expires_at": "…", "sent": [...]}
```

## Errors

`401` no or wrong key, `403` the key may not do that, `422` something in
the request is wrong (the answer says what), `429` too many calls.

## Webhooks

Admin → System → **Webhooks** (full admins only). Choose the events (the
same ones workflows start from, or all), and Clubarr POSTs JSON to your
address when they happen:

```
POST <your address>
Content-Type: application/json
X-Clubarr-Event: member.access_ended
X-Clubarr-Delivery: 5f0c…            (the same on every retry)
X-Clubarr-Timestamp: 1767600000
X-Clubarr-Signature: sha256=<hex>

{"id": "5f0c…", "event": "member.access_ended", "occurred_at": "…", "clubarr": "0.35.0-beta",
 "subject": {"type": "User", "id": 12}, "data": {…}}
```

Check the signature before trusting a delivery: HMAC-SHA256 with the
endpoint's secret over `<X-Clubarr-Timestamp>.<raw body>`, and refuse old
timestamps (e.g. over 5 minutes) to stop replays.

```python
import hmac, hashlib, time
def valid(secret, headers, body):
    ts = headers["X-Clubarr-Timestamp"]
    good = "sha256=" + hmac.new(secret.encode(), f"{ts}.".encode() + body, hashlib.sha256).hexdigest()
    return abs(time.time() - int(ts)) < 300 and hmac.compare_digest(good, headers["X-Clubarr-Signature"])
```

Answer with any 2xx. Anything else, or no answer in 10 seconds, is tried
again after 1 minute, 5 minutes, 30 minutes, 2 hours and 12 hours, then the
delivery is marked failed. Redirects are not followed. The page shows the
last 100 deliveries (kept 30 days), with Retry and a test button.
Addresses on your own network work for endpoints added on the page (e.g.
Home Assistant); through the API only public https addresses are accepted.

A webhook gets the audit entry's details (`data`), which can include a
member's name or email for member events: subscribe to `*` only for
receivers you trust with that.

The workflow step **Send to a webhook** posts `workflow.webhook` with the
workflow, the member and the event that started the run.
