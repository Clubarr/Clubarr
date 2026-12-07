# Plugin registries

A registry is one JSON file on a public https address, for example a file in a
GitHub repository served from `raw.githubusercontent.com`. There is no
central Clubarr service and no registry is added by default: an admin adds the
addresses they trust under **Plugins → Marketplace → Sources**.

## Format (version 1)

```json
{
  "format": "clubarr-registry",
  "version": 1,
  "name": "Acme plugins",
  "plugins": [
    {
      "id": "acme/hello",
      "name": "Hello",
      "type": "extension",
      "description": "Says hello on the dashboard.",
      "author": "Acme",
      "categories": ["widgets"],
      "homepage": "https://example.com/hello",
      "repository": "https://github.com/acme/hello",
      "versions": [
        {
          "version": "1.1.0",
          "clubarr": ">=0.35",
          "url": "https://github.com/acme/hello/releases/download/v1.1.0/hello-1.1.0.zip",
          "sha256": "<sha256 of the zip, hex>",
          "signature": "<base64 ed25519 signature of the sha256 hex string>",
          "changelog": "Adds a greeting setting."
        }
      ]
    }
  ]
}
```

- `type` is `extension`, `theme` or `language`. `categories` come from
  `integrations, automation, analytics, monitoring, notifications, requests,
  reports, widgets, themes, languages, other`; unknown ones are dropped.
- Clubarr leaves out any entry or version that is malformed, that is not on
  https, or that has no valid `sha256`. It never invents entries.
- The newest version compatible with the running Clubarr is offered; the
  others are shown as version history.

## Checks Clubarr makes

- Addresses must be https on a public host: local names, private and
  reserved IP ranges, and addresses with credentials are refused, also after
  a redirect. The index may be at most 2 MB and is cached for an hour
  (**Check again** clears it).
- A download must match the index's `sha256`, or nothing is installed. It
  then goes through the same package checks as an upload (see README.md).
- **Verified** means the `signature` is valid for a publisher key the admin
  trusts (Sources → Trusted publisher keys, or `CLUBARR_PLUGIN_KEYS`).
  Plugins shipped with Clubarr are verified. Anything else needs the admin to
  confirm they trust it before installing.
- Clubarr checks the sources for updates once a day and tells the admins (the
  audit log and the "new version" alert). It never installs or updates on
  its own.

Verified means "published by someone you trust", not "safe": a plugin with
PHP code runs with Clubarr's full access. Only install plugins you trust.

## Signing a release

```sh
# once: make a key pair (keep the secret key offline)
php -r '$k = sodium_crypto_sign_keypair(); echo "public: ", base64_encode(sodium_crypto_sign_publickey($k)), "\nsecret: ", base64_encode(sodium_crypto_sign_secretkey($k)), "\n";'
# per release
SHA=$(sha256sum hello-1.1.0.zip | cut -d' ' -f1)
php -r 'echo base64_encode(sodium_crypto_sign_detached($argv[1], base64_decode($argv[2]))), "\n";' "$SHA" "$SECRET_KEY"
```

## Known limit

The host's address is checked before Clubarr connects; a DNS answer that
changes between the check and the connection (DNS rebinding) is not caught.
Only add registries you trust.
