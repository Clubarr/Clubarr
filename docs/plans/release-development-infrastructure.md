# Release & Development Infrastructure V1

Status: owner-approved direction, documentation only. Implement and verify before the first stable 1.0 release. This is not a claim that the branches, protections, workflows or tags already exist. Keep existing beta release gates until the transition has been explicitly completed.

## Objective

Keep Clubarr production stable while running independent development and release-candidate installations. New Commerce & Membership 1.1 experiments must not land on stable main. Stable users must never receive prereleases through normal updates.

## Target branch model

| Branch | Purpose | Allowed changes |
| --- | --- | --- |
| main | Protected stable history | Approved release promotions and verified stable hotfixes only |
| develop | Permanent integration branch | Reviewed feature/fix PRs with green CI |
| release/<major>.<minor> | Release stabilization | Bug fixes, docs and RC preparation; no unrelated features |
| feature/<name>, fix/<name> | Short-lived work | Branch from intended target; explicit PR back to that target |
| hotfix/<name> | Production bug fix | Branch from main; approved PR to main; forward-port to active release/develop |

Before 1.0, main is still the stabilization line under the existing beta process. Create develop from a verified common baseline at transition; avoid diverging accidentally from pending fixes. Cut release/1.1 from develop when scope is frozen, not from an unverified feature branch. Selectively backport fixes where necessary and resolve conflicts explicitly. Never merge an entire unstable development branch into main as a hotfix.

Protect main, develop and active release branches with required checks, PR-based changes, no force-push/deletion and owner-controlled promotion. Review current GitHub ruleset/permissions support before enforcing; if unavailable, record the blocker rather than claiming protection. Verify the exact candidate and final target commit, including merge queue/merge commit as appropriate. Do not merge or publish without owner approval under existing agent policy. Keep all six CI jobs: PHP 8.3, PHP 8.4, Larastan, PostgreSQL, MariaDB and Docker.

## Target Docker channels and versioning

Image: ghcr.io/lolles1911/clubarr-next.

| Channel | Moving alias | Immutable example | Source |
| --- | --- | --- | --- |
| Stable | :stable and :latest | :1.0.0 | Owner-approved stable SemVer tag on verified main |
| Beta/RC | :beta | :1.1.0-beta.1 or :1.1.0-rc.1 | Owner-approved prerelease tag on verified release branch (initial 1.0 transition may use stabilization main) |
| Dev | :dev | :1.1.0-dev.1 or :sha-<commit> | Verified develop build |

Examples are proposed future tags, not current available images. Dev builds may publish automatically after all exact-commit CI checks pass, once owner approves the infrastructure policy; feature branches may use isolated SHA preview images if explicitly configured, never shared stable/beta/dev aliases. No release from arbitrary refs. Version/build identifiers must be unique and traceable to full source SHA; use an immutable digest for reproducibility. Never move an existing published version tag. Stable SemVer tags must not set beta/dev aliases; beta/RC tags must never set stable/latest or stable major/minor aliases. Manual dispatch must obey the same source/channel rules and cannot bypass tests or overwrite stable aliases. Define deliberate alias updates, concurrency/race protection and failure/rollback policy; prevent older builds overwriting a newer channel. Prefer publishing immutable candidate images, verifying smoke and architecture, then promoting aliases to the verified digest. Record AMD64/ARM64 manifests, app version and source SHA. Owner approves stable and prerelease publication separately; dev automation does not imply stable approval.

## Current implementation findings

Verified at main 4613693: .github/workflows/docker.yml triggers on v* tag pushes or manual dispatch. The raw beta alias is enabled for every v* tag (including a future stable tag); raw dev is enabled for every workflow_dispatch. There is no explicit stable/latest isolation policy in that workflow; docker metadata default flavor also needs review. The Tests workflow push branches list is main, wip/** and feature/**, plus pull requests; develop and release/** pushes need explicit coverage. docs/development.md currently directs prerelease tags to main. Existing Docker smoke, ARM64 emulated runtime checks, manifest checks and .build-version mechanism must be preserved. Inspect version normalization, update checker and GitHub release-note generation before changing channel semantics. Verify actual registry state, current GitHub rules and update behavior during implementation; do not infer them from workflow files.

## Unraid and environment separation

Example production container Clubarr: image :stable (or pinned verified version/digest), /mnt/user/appdata/clubarr mapped to /config, port 8080, production domain. Example development container Clubarr-Dev: image :dev (or pinned preview), /mnt/user/appdata/clubarr-dev mapped to /config, port 8081, separate test domain. Optional Clubarr-Beta uses a third independent path/port and :beta. Ports are illustrative and must be checked against existing bindings; verify actual container port and Unraid template settings before installation.

Never share appdata, DB instance/schema credentials, APP_KEY, volumes, cookies/session identity, external callback URLs or writable production integrations between environments. Use independent secrets and synthetic or sanitized data. If a realistic upgrade drill needs a production backup, restore to a disposable environment with matching original key only for that isolated drill, block external side effects before starting, then safely dispose of the copy. Dev uses test media accounts/servers, sandbox Stripe/PayPal only, separate mail sink and webhook destinations; disable or isolate scheduled jobs, automations, invitations, account provisioning and remote enforcement. Do not expose dev publicly by default. No dev automatic migration against production DB. Production backup before update and tested pinned-image rollback with compatible backup. Validate separate reverse proxy routes and secure cookies.

## Implementation phases

1. Branch governance and transition inventory: establish baseline, pending PRs, branch/ruleset protection and owner approval; agree promotion/backport flow.
2. CI and release gating: develop/release/hotfix coverage, exact-head/final target CI, ref/tag SemVer validation, authorization and race guards; keep existing six jobs and release smoke.
3. Channel-safe Docker publishing: separate dev/beta/stable behavior, automatic verified develop builds, immutable image references, channel alias promotion, AMD64/ARM64 manifests and fail-closed checks.
4. App version/update channels: accurate version, channel, build number/commit metadata, stable-only default for stable users, optional beta/dev opt-in, no silent cross-channel downgrade or automatic deployment; test precedence for prerelease and stable versions.
5. Separate Unraid templates and operational docs: independent config paths/ports, test secrets, safe isolation of provider actions, upgrade/rollback and troubleshooting.
6. Verification and handoff: branch protection and promotion drills, negative publishing tests (wrong ref/tag, failing CI, old build, manual dispatch), image platform/version checks, channel-aware update tests, isolated production/dev boot/upgrade/restore and owner sign-off. Update CLAUDE.md and roadmap with evidence and actual transition status.

## Acceptance

- Stable and dev installations can run simultaneously without shared mutable data or external side effects.
- A feature PR targets develop; no experiment reaches main or stable aliases.
- A beta/RC cannot overwrite stable/latest, and dev cannot overwrite beta/stable.
- Verified stable hotfix releases can proceed independently from next-version development; fixes are forward-ported without leaking unfinished features.
- Existing beta installations remain usable during migration, with explicit instructions before changing tags; no forced upgrade/downgrade.
- Correct version/channel/commit and both architectures are proven for published images; stable release still requires all existing production readiness gates.
- No live commerce changes or payments in this infrastructure project. Plan only in this PR; implementation requires separate scope and tests.
