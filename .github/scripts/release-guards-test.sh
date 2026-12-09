#!/usr/bin/env bash
# Regression tests for require-green-ci.sh and registry-tag-state.sh, offline.
set -euo pipefail

DIR="$(cd "$(dirname "$0")" && pwd)"
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
pass=0; failed=0
check() { # name want(ok|fail) command...
  local name="$1" want="$2"; shift 2
  if "$@" >/dev/null 2>&1; then got=ok; else got=fail; fi
  if [ "$got" = "$want" ]; then pass=$((pass + 1)); else failed=$((failed + 1)); echo "FAIL $name: want $want got $got"; fi
}

# --- require-green-ci.sh -------------------------------------------------
JOBS=("Tests (PHP 8.3)" "Tests (PHP 8.4)" "Static analysis (Larastan)" "Tests on PostgreSQL 17 (optional database)" "Tests on MariaDB 11 (optional database)" "Docker image (build, update, stop, restart)")
runs() { # file, then extra "id|name|status|conclusion[|app]" rows; all six jobs succeed at ids 100..105 first
  local file="$1"; shift
  { echo '{"check_runs":['
    local i=100 first=1
    for j in "${JOBS[@]}"; do [ $first = 1 ] || echo ','; first=0; printf '{"id":%d,"name":"%s","status":"completed","conclusion":"success","app":{"slug":"github-actions"}}' $i "$j"; i=$((i + 1)); done
    for row in "$@"; do IFS='|' read -r id name status concl app <<< "$row"
      printf ',{"id":%s,"name":"%s","status":"%s","conclusion":%s,"app":{"slug":"%s"}}' "$id" "$name" "$status" "$( [ "$concl" = null ] && echo null || echo "\"$concl\"")" "${app:-github-actions}"; done
    echo ']}'; } > "$file"
}
green() { CHECK_RUNS_FILE="$1" bash "$DIR/require-green-ci.sh"; }

runs "$WORK/a.json";                                                        check "all six green"                 ok   green "$WORK/a.json"
runs "$WORK/b.json" "200|Tests (PHP 8.4)|in_progress|null";                 check "rerun in progress hides nothing" fail green "$WORK/b.json"
runs "$WORK/c.json" "200|Tests (PHP 8.4)|queued|null";                      check "queued rerun fails closed"     fail green "$WORK/c.json"
runs "$WORK/d.json" "200|Docker image (build, update, stop, restart)|completed|failure"; check "latest attempt failed" fail green "$WORK/d.json"
runs "$WORK/e.json" "50|Tests (PHP 8.3)|completed|failure";                 check "older failure, newer success"  ok   green "$WORK/e.json"
runs "$WORK/f.json" "200|Tests (PHP 8.3)|completed|cancelled";              check "latest cancelled"              fail green "$WORK/f.json"
runs "$WORK/g.json" "300|Tests (PHP 8.3)|completed|failure|other-app";      check "other apps are ignored"        ok   green "$WORK/g.json"
echo '{"check_runs":[]}' > "$WORK/h.json";                                  check "no runs at all"                fail green "$WORK/h.json"

# --- registry-tag-state.sh -----------------------------------------------
cat > "$WORK/fake-curl" <<'EOF'
#!/usr/bin/env bash
# Fake curl: token URL -> TOKEN_STATUS/TOKEN_BODY, manifest URL -> MANIFEST_STATUS/MANIFEST_BODY.
out=""; url=""
while [ $# -gt 0 ]; do case "$1" in -o) out="$2"; shift 2 ;; -w|-u|-H) shift 2 ;; -*) shift ;; *) url="$1"; shift ;; esac; done
if [[ "$url" == *"/token?"* ]]; then status="${TOKEN_STATUS:-200}"; body="${TOKEN_BODY:-{\"token\":\"t\"}}"
else status="${MANIFEST_STATUS:-404}"; body="${MANIFEST_BODY:-}"; fi
[ "$status" = 000 ] && exit 7
printf '%s' "$body" > "$out"; printf '%s' "$status"
EOF
chmod +x "$WORK/fake-curl"
tagstate() { env CURL="$WORK/fake-curl" "$@" bash "$DIR/registry-tag-state.sh" ghcr.io/clubarr/clubarr:1.2.3; }

check "confirmed not found (manifest)"  ok   tagstate MANIFEST_STATUS=404 MANIFEST_BODY='{"errors":[{"code":"MANIFEST_UNKNOWN"}]}'
check "confirmed not found (new repo)"  ok   tagstate MANIFEST_STATUS=404 MANIFEST_BODY='{"errors":[{"code":"NAME_UNKNOWN"}]}'
check "tag exists"                      fail tagstate MANIFEST_STATUS=200 MANIFEST_BODY='{}'
check "permission denied"               fail tagstate MANIFEST_STATUS=403 MANIFEST_BODY='{"errors":[{"code":"DENIED"}]}'
check "unauthorized"                    fail tagstate MANIFEST_STATUS=401
check "server error"                    fail tagstate MANIFEST_STATUS=500
check "rate limited"                    fail tagstate MANIFEST_STATUS=429
check "network failure"                 fail tagstate MANIFEST_STATUS=000
check "404 without registry code"       fail tagstate MANIFEST_STATUS=404 MANIFEST_BODY='<html>not found</html>'
check "token refused"                   fail tagstate TOKEN_STATUS=401 TOKEN_BODY='{}'
check "token network failure"           fail tagstate TOKEN_STATUS=000
check "invalid reference"               fail env CURL="$WORK/fake-curl" bash "$DIR/registry-tag-state.sh" 'not a ref'

echo "release-guards: $pass passed, $failed failed"
[ "$failed" = 0 ]
