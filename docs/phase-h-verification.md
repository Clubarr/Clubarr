# Phase H – Verification & Release Readiness

## Journey coverage

- Contextual media payload shape (unit + feature)
- Missing data graceful handling
- Theme boundary: `npm run theme:check`
- Multi-database: existing CI

## Manual verification checklist

- [ ] Member login → MemberHome renders
- [ ] Continue Watching rail opens ContextualMedia drawer
- [ ] Mobile width shows sheet
- [ ] AdminHome trends link to analytics
- [ ] TimeRange control on MemberStats
- [ ] Theme boundary passes
- [ ] No regressions on existing V2 engines

## Rollback

All Phase A–G changes are additive. Revert the merge commits on develop if needed. No schema changes.
