#!/usr/bin/env bash
# Self-test for release-channel.sh: a throwaway repository with main,
# develop and release/* branches and tags, every allowed and refused case.
set -euo pipefail

SCRIPT="$(cd "$(dirname "$0")" && pwd)/release-channel.sh"
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT
cd "$WORK"
git init -q -b main origin-src && cd origin-src
git config user.email t@example.com && git config user.name t
commit() { git commit -q --allow-empty -m "$1"; git rev-parse HEAD; }

M1=$(commit m1); git tag v1.0.0
M2=$(commit m2); git tag v1.1.0-beta.1
git checkout -q -b release/1.1; R1=$(commit r1); git tag v1.1.0-rc.1
git checkout -q main; M3=$(commit m3); git tag v1.0.1; git tag v0.9.9
git checkout -q -b develop; D1=$(commit d1); D2=$(commit d2)
git checkout -q -b feature/x; F1=$(commit f1); git tag v9.9.9-beta.1
git checkout -q main
cd .. && git clone -q --mirror origin-src remote.git && git clone -q remote.git checkout && cd checkout
git fetch -q --tags origin 'refs/heads/*:refs/remotes/origin/*'

pass=0; failed=0
expect() { # name expected-tags env...
  local name="$1" want="$2"; shift 2
  local out; out="$(mktemp)"
  if env GITHUB_OUTPUT="$out" IMAGE=img "$@" bash "$SCRIPT" 2>/dev/null; then
    got="$(sed -n '/^tags<<CLUBARR_TAGS$/,/^CLUBARR_TAGS$/p' "$out" | sed '1d;$d' | tr '\n' ' ' | sed 's/ $//')"
  else
    got="REFUSED"
  fi
  if [ "$got" = "$want" ]; then pass=$((pass + 1)); else failed=$((failed + 1)); echo "FAIL $name: want '$want' got '$got'"; fi
}

expect "stable newest overall"        "img:1.0.1 img:1.0 img:1 img:stable img:latest" EVENT=push REF=refs/tags/v1.0.1 SHA="$M3"
expect "older stable: no aliases"     "img:1.0.0"                                     EVENT=push REF=refs/tags/v1.0.0 SHA="$M1"
expect "older line hotfix"            "img:0.9.9 img:0.9 img:0"                        EVENT=push REF=refs/tags/v0.9.9 SHA="$M3"
expect "beta on main, not newest"     "img:1.1.0-beta.1"                              EVENT=push REF=refs/tags/v1.1.0-beta.1 SHA="$M2"
expect "rc on release branch"         "img:1.1.0-rc.1"                                EVENT=push REF=refs/tags/v1.1.0-rc.1 SHA="$R1"
expect "beta tag on a feature branch" "REFUSED"                                       EVENT=push REF=refs/tags/v9.9.9-beta.1 SHA="$F1"
expect "tag not pointing at sha"      "REFUSED"                                       EVENT=push REF=refs/tags/v1.0.1 SHA="$M1"
expect "dev tip after green CI"       "img:sha-${D2:0:12} img:dev"                    EVENT=workflow_run REF=refs/heads/develop SHA="$D2"
expect "dev older commit: no alias"   "img:sha-${D1:0:12}"                            EVENT=workflow_run REF=refs/heads/develop SHA="$D1"
expect "dev on plain push refused"    "REFUSED"                                       EVENT=push REF=refs/heads/develop SHA="$D2"
expect "develop ref, foreign commit"  "REFUSED"                                       EVENT=workflow_run REF=refs/heads/develop SHA="$F1"
expect "main branch push refused"     "REFUSED"                                       EVENT=push REF=refs/heads/main SHA="$M3"
expect "feature branch refused"       "REFUSED"                                       EVENT=workflow_dispatch REF=refs/heads/feature/x SHA="$F1"
expect "not semver tag refused"       "REFUSED"                                       EVENT=push REF=refs/tags/latest SHA="$M3"

# Legacy prerelease names (v0.52.0-beta) stay in the beta channel.
git tag v0.52.0-beta "$M3"
expect "legacy beta name"             "img:0.52.0-beta"                               EVENT=push REF=refs/tags/v0.52.0-beta SHA="$M3"

# A dev image still stamps the app with a SemVer version (X.Y.Z-dev.<sha>).
git checkout -q -B dev-local origin/develop
mkdir -p config && # The real config line: a build-file lookup with the source version as fallback.
printf "<?php return [\n    'version' => is_file(__DIR__.'/../.build-version') ? trim((string) file_get_contents(__DIR__.'/../.build-version')) : '1.2.0-beta',\n];\n" > config/clubarr.php
git -c user.email=t@example.com -c user.name=t add config && git -c user.email=t@example.com -c user.name=t commit -q -m cfg
git push -q origin HEAD:develop && git fetch -q origin 'refs/heads/*:refs/remotes/origin/*'
D3=$(git rev-parse HEAD); out="$(mktemp)"
GITHUB_OUTPUT="$out" IMAGE=img EVENT=workflow_run REF=refs/heads/develop SHA="$D3" bash "$SCRIPT"
if grep -qx "build_version=1.2.0-dev.${D3:0:12}" "$out"; then pass=$((pass + 1)); else failed=$((failed + 1)); echo "FAIL dev build version: $(grep build_version "$out")"; fi

echo "release-channel: $pass passed, $failed failed"
[ "$failed" = 0 ]
