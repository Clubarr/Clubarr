#!/usr/bin/env bash
# Fails unless every required CI job's LATEST attempt on exactly this commit
# completed successfully. A rerun or a still-running/queued attempt is the
# latest attempt (highest check-run id), so an older success can never hide
# it: pending, in-progress, failed, cancelled or missing all fail closed.
#
# Inputs: GH_TOKEN, REPO (owner/name), SHA. For tests, CHECK_RUNS_FILE may
# hold the check-runs JSON (the API's {"check_runs": [...]}) instead.
set -euo pipefail

REQUIRED=(
  "Tests (PHP 8.3)"
  "Tests (PHP 8.4)"
  "Static analysis (Larastan)"
  "Tests on PostgreSQL 17 (optional database)"
  "Tests on MariaDB 11 (optional database)"
  "Docker image (build, update, stop, restart)"
)

# id, name, status, conclusion (GitHub Actions check runs only), one per line.
FILTER='.check_runs[] | select(.app.slug == "github-actions") | [(.id | tostring), .name, .status, (.conclusion // "none")] | @tsv'
if [ -n "${CHECK_RUNS_FILE:-}" ]; then
  runs="$(jq -r "$FILTER" "$CHECK_RUNS_FILE")"
else
  [ -n "${REPO:-}" ] && [[ "${SHA:-}" =~ ^[0-9a-f]{40}$ ]] || { echo "require-green-ci: REPO and a full SHA are required" >&2; exit 1; }
  runs="$(gh api --paginate "repos/$REPO/commits/$SHA/check-runs?per_page=100&filter=all" --jq "$FILTER")"
fi

bad=0
for job in "${REQUIRED[@]}"; do
  latest="$(printf '%s\n' "$runs" | awk -F'\t' -v n="$job" '$2 == n' | sort -t$'\t' -k1,1n | tail -n 1)"
  status="$(printf '%s' "$latest" | cut -f3)"
  conclusion="$(printf '%s' "$latest" | cut -f4)"
  if [ "$status" != completed ] || [ "$conclusion" != success ]; then
    echo "require-green-ci: '$job' latest attempt is ${status:-missing}/${conclusion:-none} on ${SHA:-this commit}" >&2
    bad=1
  fi
done
[ "$bad" = 0 ] || exit 1
echo "All required CI jobs' latest attempts passed on ${SHA:-this commit}."
