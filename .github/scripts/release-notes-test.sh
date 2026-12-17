#!/usr/bin/env bash
set -euo pipefail
script="$(cd "$(dirname "$0")/.." && pwd)/release-notes.sh"
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
export MOCK_BODY="$tmp/body" MOCK_EDITS="$tmp/edits"
mkdir -p "$tmp/bin"
cat > "$tmp/bin/gh" <<'MOCK'
#!/usr/bin/env bash
set -euo pipefail
case "$1 $2" in
  'release list') printf 'v1.1.0\nv1.0.2\n' ;;
  'release view') cat "$MOCK_BODY" ;;
  'release edit') printf '%s' "$5" > "$MOCK_BODY"; echo edit >> "$MOCK_EDITS" ;;
  *) exit 99 ;;
esac
MOCK
chmod +x "$tmp/bin/gh"
export PATH="$tmp/bin:$PATH"
cd "$tmp"
printf '# Changelog\n\n## 1.1.0\n\n- Shipped feature.\n\n## 1.0.2\n\n- Prior version.\n' > CHANGELOG.md
printf 'Manual introduction.\n\n## What\x27s Changed\r\n* Commerce experiment by @dev in https://github.com/Clubarr/Clubarr/pull/138\r\n* Other work by @dev in https://github.com/Clubarr/Clubarr/pull/139\r\n\r\n**Full Changelog**: https://github.com/Clubarr/Clubarr/compare/v1.0.2...v1.1.0\n\nManual footer.\n' > "$MOCK_BODY"
bash "$script" v1.1.0
grep -q 'Shipped feature' "$MOCK_BODY"
if grep -q 'Commerce experiment\|Other work\|What.s Changed' "$MOCK_BODY"; then echo 'Generated PR list was not removed' >&2; exit 1; fi
grep -q 'Full Changelog' "$MOCK_BODY"
grep -q 'Manual introduction' "$MOCK_BODY"
grep -q 'Manual footer' "$MOCK_BODY"
bash "$script" v1.1.0
test "$(wc -l < "$MOCK_EDITS")" = 1
# A manually authored heading/section is not a generated list.
printf '## What\x27s Changed\n\n- Manual upgrade advice.\n\n**Full Changelog**: https://github.com/Clubarr/Clubarr/compare/v1.0.2...v1.1.0\n' > "$MOCK_BODY"
bash "$script" v1.1.0
grep -q 'Manual upgrade advice' "$MOCK_BODY"
grep -q 'What.s Changed' "$MOCK_BODY"
# Older releases retain their original supplementary notes.
printf '## What\x27s Changed\n* Historic item by @dev in https://github.com/Clubarr/Clubarr/pull/1\n**Full Changelog**: https://github.com/Clubarr/Clubarr/compare/v1.0.1...v1.0.2\n' > "$MOCK_BODY"
bash "$script" v1.0.2
grep -q 'Historic item' "$MOCK_BODY"
echo 'Release notes regression checks passed.'
