#!/usr/bin/env bash
# Decides, fail-closed, which Docker channel a workflow run may publish to,
# and which image tags it may set. Nothing is published from any other ref.
#
#   stable  tag vX.Y.Z on a commit in main
#           -> X.Y.Z (immutable); X.Y, X, stable, latest only when it is the
#              newest stable release of that line / overall
#   beta    tag vX.Y.Z-beta[.N] or vX.Y.Z-rc[.N] on a commit in main or a
#           release/* branch -> the exact version (immutable); beta only when
#              it is the newest prerelease. Never stable/latest.
#   dev     a commit on develop (after green CI) -> sha-<12> (immutable);
#              dev only while that commit is still the tip of develop.
#
# Inputs (environment): EVENT, REF (refs/heads/... or refs/tags/...), SHA,
# IMAGE, REMOTE (git remote holding main/develop/release/*; default origin).
# Writes channel, version, immutable, aliases and tags to $GITHUB_OUTPUT
# (or stdout). The repository must be fetched with tags and full history.
set -euo pipefail

REMOTE="${REMOTE:-origin}"
OUT="${GITHUB_OUTPUT:-/dev/stdout}"
fail() { echo "release-channel: $*" >&2; exit 1; }

[ -n "${EVENT:-}" ] && [ -n "${REF:-}" ] && [ -n "${SHA:-}" ] && [ -n "${IMAGE:-}" ] || fail "EVENT, REF, SHA and IMAGE are required"
[[ "$SHA" =~ ^[0-9a-f]{40}$ ]] || fail "SHA must be a full commit id"
git cat-file -e "${SHA}^{commit}" 2>/dev/null || fail "commit $SHA is not in this checkout"

on_branch() { # commit is contained in remote branch $1
  git rev-parse -q --verify "refs/remotes/$REMOTE/$1" >/dev/null && git merge-base --is-ancestor "$SHA" "refs/remotes/$REMOTE/$1"
}
newest() { sort -V | tail -n 1; }

STABLE_RE='^v(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)$'
PRE_RE='^v(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)-(beta|rc)(\.(0|[1-9][0-9]*))?$'

channel=""; version=""; immutable=""; build_version=""; aliases=()

case "$REF" in
  refs/tags/*)
    tag="${REF#refs/tags/}"
    [ "$(git rev-parse "refs/tags/$tag^{commit}" 2>/dev/null)" = "$SHA" ] || fail "tag $tag does not point at $SHA"
    if [[ "$tag" =~ $STABLE_RE ]]; then
      channel=stable; version="${tag#v}"
      major="${BASH_REMATCH[1]}"; minor="${BASH_REMATCH[2]}"
      on_branch main || fail "stable tag $tag is not on $REMOTE/main"
      stables="$(git tag -l 'v*' | grep -E "$STABLE_RE" || true)"
      [ "$(printf '%s\n' "$stables" | grep -E "^v$major\.$minor\." | newest)" = "$tag" ] && aliases+=("$major.$minor")
      [ "$(printf '%s\n' "$stables" | grep -E "^v$major\." | newest)" = "$tag" ] && aliases+=("$major")
      [ "$(printf '%s\n' "$stables" | newest)" = "$tag" ] && aliases+=(stable latest)
    elif [[ "$tag" =~ $PRE_RE ]]; then
      channel=beta; version="${tag#v}"
      inrelease=0
      while read -r branch; do
        [ -n "$branch" ] && git merge-base --is-ancestor "$SHA" "$branch" && inrelease=1 && break
      done < <(git for-each-ref --format='%(refname)' "refs/remotes/$REMOTE/release/")
      on_branch main || [ "$inrelease" = 1 ] || fail "prerelease tag $tag is not on $REMOTE/main or a release/* branch"
      [ "$(git tag -l 'v*' | grep -E "$PRE_RE" | newest)" = "$tag" ] && aliases+=(beta)
    else
      fail "tag $tag is not a release version (vX.Y.Z, vX.Y.Z-beta[.N] or vX.Y.Z-rc[.N])"
    fi
    immutable="$version"; build_version="$version"
    ;;
  refs/heads/develop)
    [ "$EVENT" = workflow_run ] || [ "$EVENT" = workflow_dispatch ] || fail "dev images come only from green CI on develop (workflow_run) or a manual run on develop"
    on_branch develop || fail "commit $SHA is not on $REMOTE/develop"
    channel=dev; version="sha-${SHA:0:12}"; immutable="$version"
    # The app's version stamp must be SemVer: the source version's X.Y.Z plus -dev.<sha>.
    # The source version is the last quoted SemVer on the 'version' line (the .build-version fallback).
    base="$(git show "$SHA:config/clubarr.php" 2>/dev/null | sed -nE "/'version' =>/s/.*'([0-9]+\.[0-9]+\.[0-9]+)(-[0-9A-Za-z.]+)?'.*/\1/p" | head -n 1 || true)"
    build_version="${base:-0.0.0}-dev.${SHA:0:12}"
    [ "$(git rev-parse "refs/remotes/$REMOTE/develop")" = "$SHA" ] && aliases+=(dev)
    ;;
  *)
    fail "no image is published from $REF (only release tags and develop)"
    ;;
esac

tags="$IMAGE:$immutable"
for alias in "${aliases[@]}"; do tags+=$'\n'"$IMAGE:$alias"; done

{
  echo "channel=$channel"
  echo "version=$version"
  echo "build_version=$build_version"
  echo "immutable=$IMAGE:$immutable"
  echo "aliases=${aliases[*]}"
  echo "tags<<CLUBARR_TAGS"
  echo "$tags"
  echo "CLUBARR_TAGS"
} >> "$OUT"
