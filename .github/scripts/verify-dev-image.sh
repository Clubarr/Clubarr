#!/usr/bin/env bash
# Read-only verification after the existing green-CI Docker publisher finishes.
# Usage: bash .github/scripts/verify-dev-image.sh <40-character develop commit SHA>
# Requires Docker Buildx and jq; use an anonymous registry session to verify public access.
set -euo pipefail
sha="${1:-}"
[[ "$sha" =~ ^[0-9a-f]{40}$ ]] || { echo "Expected a full lowercase develop commit SHA" >&2; exit 2; }
image=ghcr.io/clubarr/clubarr
immutable="sha-${sha:0:12}"
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT
docker buildx imagetools inspect --raw "$image:$immutable" > "$work/immutable.json"
docker buildx imagetools inspect --raw "$image:dev" > "$work/dev.json"
cmp -s "$work/immutable.json" "$work/dev.json" || { echo "dev does not match $immutable" >&2; exit 1; }
for arch in amd64 arm64; do
    digest="$(jq -er --arg arch "$arch" '[.manifests[] | select(.platform.os == "linux" and .platform.architecture == $arch) | .digest] | if length == 1 then .[0] else error("Expected exactly one platform manifest") end' "$work/dev.json")"
    docker buildx imagetools inspect --format '{{json .Image}}' "$image@$digest" > "$work/$arch.json"
    jq -er --arg suffix "-dev.${sha:0:12}" '.config.Labels["org.opencontainers.image.version"] | select(type == "string" and endswith($suffix))' "$work/$arch.json" >/dev/null
    printf 'Verified linux/%s %s\n' "$arch" "$digest"
done
printf 'Verified dev equals %s, both version labels match commit %s\n' "$immutable" "$sha"
