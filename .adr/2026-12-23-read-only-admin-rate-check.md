# Keep the admin tax-rate grid read-only

- Date: 2026-12-23
- Status: Accepted

## Context

Opening the tax-rate grid should display differences without changing the rates used to calculate tax. Applying a suggestion is a separate admin action with its own permission and request validation.

## Decision

The grid's `ActionPredispatch` observer calls `Check::executeReadOnly()`, which produces suggestions without saving rates, even if automatic fixes are enabled in the checker. Remove the backend automatic-fix setting instead of adding another admin action. The existing Add and Fix actions already let authorized administrators apply suggestions explicitly.

## Consequences

- The setting `taxratesmanager/settings/fix_automatically_in_backend` is no longer available. Existing values are ignored.
- `Check::execute()` and `Check::checkStoredRate()` retain their signatures. Cron automatic fixes and CLI behavior are unchanged.

## Upgrade notes

Use the Add and Fix actions in the grid, or enable automatic fixes via cron if unattended changes are desired.
