# Phase 8 progress

- Plan: [phase-8-access-security.md](phase-8-access-security.md). Rules: `CLAUDE.md`.
- Worktree `/data/Clubarr-next/.claude/worktrees/feature+advanced-access-security`, branch `feature/advanced-access-security` from `43e599d` (v0.35.0-beta). `vendor`/`node_modules` are real copies.
- Commands: `S=/tmp/claude-99/-data/212e9e5d-39cb-4a6a-94f1-df67e9dc87f8/scratchpad; PAO_DISABLE=1 PHPRC=$S/php $S/php/php artisan test`; Pint/Larastan the same way; `npm test`; `npm run build`.

## Done
- [x] Phase 7 verified merged (PR #15) and released (v0.35.0-beta); worktree; audit; plan (D1–D11).

## In progress
- [ ] M1 session facts, devices, geo, retention.

## Remaining
M2 policies, M3 enforcer, M4 sharing detection, M5 security center backend + auth + integrations, M6 UI, docs, reviews, PR.

## Test results
| When | What | Result |
|---|---|---|

## Known problems / blockers
- None yet.

## Next step
M1: SessionData ip/deviceId/local/controlId from the drivers; migration (play_sessions columns, member_devices, geo_ranges); collector fills them; `clubarr:geo-import`; retention settings and clean-up.
