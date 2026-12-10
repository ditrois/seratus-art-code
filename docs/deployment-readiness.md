# Approved manual deployment handover

The owner has authorized a single-source cutover. This activation change may be
merged only after a fresh independently recoverable backup, the legacy-source
fence and complete drain have been verified. It removes the workflow's literal
false condition and sets `ACTIVATION_APPROVED = True`. It does not trigger a run.

Deployment remains **manual only**: matching current main, successful matching
push/main CI, protected main, and `ovh-production` approval. PRs and pushes cannot
deploy. The owner separately approved requesting and manually approving their
own deployment: only self-review prevention is disabled, not the required
reviewer, main-only policy or ban on administrator bypass.

The earlier preparation description below records the pre-activation stage. Its
two disabled code locks and lock-specific preflight apply **before this PR is
merged**, not as claims about an activated main. Use the single-writer runbook
for the handover and inspect actual configuration for post-cutover acceptance.

## Historical pre-activation preparation

This PR prepares a manual workflow in the public application-code repository.
It does not authorize activation, move credentials, change the existing
production pipeline, merge the private hardening PR, or contact OVH. Repository
and environment protection may be configured separately without enabling this
workflow. See [the handover and staff-acceptance runbook](cutover-runbook.md).

## Locks and boundaries

- `.github/workflows/deploy.yml` has only `workflow_dispatch` and a literal
  `&& false` code lock on its sole job's repository/manual/main condition.
  PRs/pushes cannot deploy, and configuration cannot remove that final false.
- `tools/seratus_release.py` additionally sets `ACTIVATION_APPROVED = False` and
  rejects transport before reading credentials, making files or calling SSH/API.
  Inputs, variables and secrets cannot remove these two code locks.
- Test/build CI remains unchanged and secret-free, using GitHub-hosted Ubuntu.
  Deployment preparation also targets hosted Ubuntu, not a privileged PR runner.
- Future deployment credentials are referenced only by the transport step in
  `ovh-production`. No real key, hostname, host key or configuration is committed.
  Merely referencing an environment does not mean its protection has been set up.

## Prepared checks, not a completed cutover

After separate activation approval, only a manual run from matching current main
would qualify. The helper rechecks main and the latest matching push CI run,
rejecting missing/pending/failed/fork/PR results and skipped test steps. It checks
again immediately before submission. Checkout credentials are not persisted and
the workflow token has only contents/actions read permission.

The release builder uses the existing receiver's runtime allowlist, SHA manifest,
archive size limits and required files. No Git/env/database snapshot, uploaded
media mount, generated bootstrap cache or node_modules is part of the artifact.
Library notices remain in vendor and the generated public build notices. Build
steps use locked dependencies without application lifecycle hooks/plugins; no
deployment credential is passed to dependency install or asset build commands.

The prepared transport uses the existing restricted `seratus-deploy` receiver
protocol, pinned SSH host identity and private temporary key files. Upload is
submitted once; ambiguous upload/status/timeouts never trigger automatic replay,
database restore or rollback. Temporary key files are cleaned on normal exits.
Server receiver/backups/rollback/cron and installed privileged helpers are not
changed by this PR. Unit tests use synthetic files and mocked GitHub responses;
there is no live SSH/deployment test or production readiness claim.

## Required before any first deployment

1. Obtain explicit cutover and functional-rollout approval. Review staff roles,
   operator read-only access, email verification/onboarding and database readiness.
2. Review/remove both code locks in a separate PR and update their tests openly;
   do not weaken them through configuration. Review the exact SHA/artifact first.
3. Configure `ovh-production` for main-only deployments with required approval,
   protected main/required CI, and reviewed workflow changes. Do not run untrusted
   PR code under `pull_request_target` or with deployment credentials.
4. Separately authorize protected host/known-host variables and the restricted
   SSH key; do not rotate/copy credentials silently or use an administrative key.
5. Fence the old deployment source, let accepted work drain, and confirm idle
   receiver state before enabling the new source. GitHub concurrency groups are
   scoped per repository and are NOT a cross-repository deployment lock. Keep the
   existing receiver serialization and never enable both sources together.
6. Verify a fresh independent backup, rollback readiness, public/origin health,
   assets and natural cron/import behavior without duplicates. Preserve Property,
   email and the existing data/backup schedules; do not recreate retired staging.
7. Only after successful approved cutover, retire old deployment/CI and clean the
   private repo's active branch to issues/docs. Preserve its private history and
   audit evidence; do not merge the old hardening PR as a shortcut.

Until those approvals/checks, keep both locks false and production unchanged.
