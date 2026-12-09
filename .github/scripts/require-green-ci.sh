#!/usr/bin/env bash
# Fails unless every required CI job succeeded on exactly this commit.
# Inputs: GH_TOKEN, REPO (owner/name), SHA. Uses the latest run of each job.
set -euo pipefail

REQUIRED=(
  "Tests (PHP 8.3)"
  "Tests (PHP 8.4)"
  "Static analysis (Larastan)"
  "Tests on PostgreSQL 17 (optional database)"
  "Tests on MariaDB 11 (optional database)"
  "Docker image (build, update, stop, restart)"
)

runs="$(gh api --paginate "repos/$REPO/commits/$SHA/check-runs?per_page=100" --jq '.check_runs[] | [.name, .conclusion // "pending", .completed_at // ""] | @tsv')"
missing=0
for job in "${REQUIRED[@]}"; do
  latest="$(printf '%s\n' "$runs" | awk -F'\t' -v n="$job" '$1 == n' | sort -t$'\t' -k3 | tail -n 1 | cut -f2)"
  if [ "$latest" != success ]; then
    echo "require-green-ci: '$job' is '${latest:-missing}' on $SHA" >&2
    missing=1
  fi
done
[ "$missing" = 0 ] || exit 1
echo "All required CI jobs passed on $SHA."
