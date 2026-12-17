## Summary

<!-- Explain user-visible changes, scope and motivation. -->

## Verification

<!-- List tests run, evidence and any limitations. -->

## Release readiness (required for release promotion PRs)

<!-- For other PRs, leave this section unchecked. For releases, complete every item or explain N/A in the PR body. -->

- [ ] Version and scope: compare against the previous **published stable** (or prior prerelease for a beta/RC); confirm the SemVer and exact candidate commit.
- [ ] README: review features, supported integrations and limitations, quick start, image references, links, screenshots and badges; update stale information or state why unchanged.
- [ ] Changelog: add the exact version section, summarize public changes, fixes and security updates, and document upgrade requirements. Omit internal experiments that never shipped.
- [ ] Documentation: check configuration/env defaults, API and plugin compatibility, upgrade/backup/rollback instructions, roadmap and known limitations; update affected guides.
- [ ] Deployment: check Docker Compose, Unraid templates (including the separate template repository when relevant), persistent paths, architectures and version/channel metadata.
- [ ] Verification: all six required checks pass on the release candidate, including dependency audits and upgrade/restart smoke tests. Record any manual/provider/browser checks or limitations.
- [ ] Publication plan: after merge, verify all six push checks on the exact release commit, create a new immutable version tag on the correct branch, and verify the image and GitHub release notes after publishing.

See [release readiness](docs/development.md#release-readiness) for the full process.
