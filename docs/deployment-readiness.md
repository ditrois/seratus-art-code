# Automatic deployment after successful main CI

The owner approved automatic deployment from this public code repository after
the complete **Public tests and build** workflow succeeds for a push to `main`.
The owner also explicitly removed the production environment's manual reviewer
requirement. Main-only environment access and protected-main CI remain required.

## Trusted release selection

- `deploy.yml` listens for completed runs of the named CI workflow on `main`.
  Its job additionally requires success, a push event, this exact repository,
  and matching default-main and tested commit SHAs. PR/fork, failed, skipped,
  cancelled, other-branch and unrelated workflow runs cannot deploy.
- Checkout uses that tested SHA without persisting credentials. The helper
  validates the event payload and authoritative API workflow/run/attempt, checks
  the actual checkout, and requires the latest matching main CI job and every
  step to have completed successfully.
- A superseded commit is skipped before setup/build and checked again before
  upload. The manual fallback still requires the exact current-main SHA and
  successful main CI; it cannot bypass these checks.
- No triggering-run artifact or cache is consumed. Locked dependencies are
  installed without plugins/application lifecycle hooks and assets are rebuilt.
  Build steps do not receive deployment credentials.

## One deployment source and no replay

The legacy deployment source must remain disabled: its deployment gate is false
and its deployment workflow is disabled. Do not re-enable it to troubleshoot.
The new workflow serializes manual and automatic runs with one concurrency group
and does not cancel an active release. The installed receiver retains its own
shared deployment lock; neither mechanism replaces fencing a second repository.

The helper reads the receiver receipt before upload. An existing successful
receipt is a no-op, including after a CI rerun or manual fallback. Failed,
processing, ambiguous or unreadable receipts require inspection, never a replay.
An unknown receipt permits one upload. Upload/status uncertainty never causes
automatic retry, database restore or rollback.

## Credentials and runtime boundaries

Only the final transport step reads the existing restricted SSH key and pinned
host configuration from `ovh-production`. No administrative key, production
hostname, host key or application credentials are committed to this repository.
Temporary private key files are removed on normal exits. Workflow permissions
remain contents/actions read, and test/build CI stays secret-free.

Release archives contain the allowlisted built runtime and commit manifest, not
Git, environment files, database snapshots, uploaded media or generated config.
Receiver/backups/rollback/cron and privileged helpers are installed independently
and are not changed by this workflow update. `ACTIVATION_APPROVED` remains an
independent emergency code stop.

See [the single-writer and acceptance runbook](cutover-runbook.md). Verify the
deployed SHA, public assets, normal staff access, natural import ticks and backup
readiness. Do not claim every import/long-term schedule has been tested from a
short sample. Property, email, existing data and unrelated schedules are outside
this deployment-source change.
