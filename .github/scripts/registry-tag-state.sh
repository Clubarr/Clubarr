#!/usr/bin/env bash
# Is a version tag already published? Asks the registry directly and fails
# closed: only a confirmed "not found" (HTTP 404 with MANIFEST_UNKNOWN or
# NAME_UNKNOWN) lets the publish continue. A found tag, and every unknown
# answer (401/403 permission, 5xx, rate limit, network error, odd body),
# stops it, so a published version is never overwritten.
#
# Usage: registry-tag-state.sh ghcr.io/<owner>/<name>:<tag>
# Inputs: REGISTRY_USER, REGISTRY_TOKEN (for ghcr.io: github.actor and the
# workflow token). CURL may point at another curl for tests.
# Exit: 0 not found (safe to publish), 1 found or unknown.
set -uo pipefail

CURL="${CURL:-curl}"
ref="${1:-}"
[[ "$ref" =~ ^([a-z0-9.-]+)/([a-z0-9._/-]+):([A-Za-z0-9_][A-Za-z0-9._-]{0,127})$ ]] || { echo "registry-tag-state: invalid image reference '$ref'" >&2; exit 1; }
registry="${BASH_REMATCH[1]}"; repo="${BASH_REMATCH[2]}"; tag="${BASH_REMATCH[3]}"
body="$(mktemp)"; trap 'rm -f "$body"' EXIT

# A pull-scoped bearer token for this repository.
auth=(); [ -n "${REGISTRY_TOKEN:-}" ] && auth=(-u "${REGISTRY_USER:-token}:$REGISTRY_TOKEN")
code="$("$CURL" -sS -o "$body" -w '%{http_code}' "${auth[@]}" \
  "https://$registry/token?scope=repository:$repo:pull&service=$registry" 2>/dev/null)" || code=000
token="$(jq -r '.token // .access_token // empty' "$body" 2>/dev/null || true)"
if [ "$code" != 200 ] || [ -z "$token" ]; then
  echo "registry-tag-state: could not get a registry token (HTTP $code); refusing to publish $ref" >&2
  exit 1
fi

code="$("$CURL" -sS -o "$body" -w '%{http_code}' -H "Authorization: Bearer $token" \
  -H 'Accept: application/vnd.oci.image.index.v1+json, application/vnd.docker.distribution.manifest.list.v2+json, application/vnd.oci.image.manifest.v1+json, application/vnd.docker.distribution.manifest.v2+json' \
  "https://$registry/v2/$repo/manifests/$tag" 2>/dev/null)" || code=000

case "$code" in
  200)
    echo "registry-tag-state: $ref already exists; published versions are immutable" >&2
    exit 1 ;;
  404)
    if jq -e '[.errors[]?.code] | any(. == "MANIFEST_UNKNOWN" or . == "NAME_UNKNOWN")' "$body" >/dev/null 2>&1; then
      echo "registry-tag-state: $ref not found (confirmed); safe to publish"
      exit 0
    fi
    echo "registry-tag-state: HTTP 404 without a registry 'not found' code for $ref; refusing" >&2
    exit 1 ;;
  *)
    echo "registry-tag-state: unknown state for $ref (HTTP $code); refusing to publish" >&2
    exit 1 ;;
esac
