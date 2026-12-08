# Integration SDK (additive to SDK 1)

Trusted extension plugins can register external HTTP API connections with a
unique identity and use the same ServerHttp, health observations and optional
read resilience as Clubarr's built-in integrations. Registration does not
replace a built-in provider or add an account-provisioning media driver.

## Manifest

Add permissions and configuration fields to an existing extension manifest:

```json
{
  "permissions": ["integrations", "http"],
  "config": [
    {"name": "address", "label": "Service URL", "type": "text"},
    {"name": "token", "label": "Service API key", "type": "secret"}
  ]
}
```

Keep the rest of the required manifest fields. The address and secret are read
from the owning plugin's current encrypted configuration. Use an HTTP(S) URL
without credentials, query or fragment. Set the appropriate minimum Clubarr
version when publishing a plugin that requires this extension point.

## Provider

```php
use App\Plugins\Sdk\Extensions;
use App\Plugins\Sdk\IntegrationAdapter;

// Inside register(Extensions $x):
$x->integration(new IntegrationAdapter(
    key: 'status',
    label: 'Example service',
    urlField: 'address',
    secretField: 'token',
    probePath: '/health',
    auth: 'bearer',
    capabilities: ['status_read'],
));
```

The adapter key is local to the plugin, lowercase letters/digits/dashes.
The full ID for plugin acme/example is plugin:acme/example:status. A duplicate
key is rejected. Fixed probe paths start with a single slash; URL, traversal,
query, fragment and percent-encoded segments are refused. Choose an endpoint
that is genuinely read-only, needs the configured credentials, and returns a
2xx only on success. Auth is bearer (Authorization) or api_key (X-Api-Key).
Capabilities are declared feature metadata; never grant permissions from them.

Use the configured shared transport from a plugin's own runtime code:

```php
use App\Integrations\PluginIntegrations;

$connection = PluginIntegrations::connection('plugin:acme/example:status');
if ($connection !== null && $connection->base() !== null) {
    $data = $connection->client()->json('GET', '/status');
    // Validate the provider-specific payload before using it.
}
```

Never call network services from register(). Disabled/failed/recovery-mode
plugins are not resolved. A connection is not a serializable API result;
never send it, its headers or credentials to a browser. Use retryRead: false
for state-changing GETs; write methods are not automatically retried.

## Admin

With both integrations.manage and plugins.manage, enabled registered
adapters appear in Integration Control Center. Configure credentials on the
existing plugin settings page. The explicit test is a rate-limited POST to
Clubarr that performs the configured remote GET. Status shows observed
transport health, sampled duration and circuit state, not a guaranteed
provider-specific result. The SDK does not poll automatically. A plugin
may schedule or run its own operations through existing trusted extension
mechanisms. Disable/uninstall removes its cards; cached observations expire
normally. Recovery mode hides the connection registry.

## Boundaries

Extensions run with full application rights: this is not sandboxing. SDK
permissions prevent accidental registration, not malicious PHP. No external
plugin-defined member access grants, replacements for Plex/Jellyfin/Emby/Silo
drivers, new ServerType values, or arbitrary inbound webhooks are introduced.
Full media drivers need a separate persisted-identity migration and review of
member access, invitation, sync and policy contracts.
