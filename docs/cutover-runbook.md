# Deployment-source handover

The owner has separately authorized cutover. This document and the read-only
preflight do not themselves activate deployment, retire the current source,
change staff accounts, configure email, or modify the server. Before the approved
activation PR merges, both public deployment code locks must remain false until
the legacy-source fence and drain are verified. After activation, the literal
false condition is removed and `ACTIVATION_APPROVED` is true; the workflow still
requires manual dispatch and protected-environment approval.
No production credentials, account lists, addresses or server identities belong
in this public repository. Keep operational evidence in the private repository.

## Repository and deployment approvals

- Protect `main`, including administrators: a pull request, successful
  `tests-build` from the GitHub Actions app, up-to-date branch, resolved
  conversations, no force push or branch deletion. Per the owner's permanent
  policy, approving reviews, code-owner approval and last-push approval are not
  mandatory. Keep the PR requirement; do not remove the whole review-rule object.
- `.github/CODEOWNERS` nominates reviewers after it is merged into `main`;
  it does not make their approval mandatory under this policy.
- `ovh-production` permits exactly the **branch** `main`, not tags or wildcards.
  Require the owner's explicit manual approval and prohibit admin bypass.
  The owner separately approved a single-operator policy: self-review prevention
  is disabled, so the same owner may request and approve the run. Do not remove
  the required reviewer or use another identity. Other policy changes still
  require explicit approval.
- Keep test/build CI secret-free. Do not copy administrative SSH keys or legacy
  repository tokens into the public repository. A future restricted receiver key
  belongs only to the protected production environment, after separate approval.
- Repository administrators can still edit settings: review any later setting
  changes. No setting here is a guarantee against a malicious repository admin.

## Staff acceptance before rollout

| Role | Verified login and financial read | Financial writes/import/settings | User administration | Roles/permissions |
| --- | --- | --- | --- | --- |
| superadmin | Yes | Yes | Yes, with last-superadmin/self safeguards | Yes |
| admin | Yes | Yes | Operator accounts only | No |
| operator | Yes | No | No | No |

Synthetic HTTP login and authorization tests cover the candidate, not real staff
passwords or browser acceptance. Preserve the current application key, database,
user IDs, password hashes and roles; do not reseed or reset them during cutover.
Every staff member must confirm their normal login and needed screens, without
sharing their password with automation. Record acceptance privately.

Unverified accounts cannot enter finance screens. A changed email requires
verification again. When the live mailer is `array`/`log`, do not promise email
verification or password-reset delivery. Never bypass verification, mark users
verified in bulk, or put reset links in logs/issues. First approve an actual
mail-delivery or administrator-assisted recovery procedure, then validate it
with the affected person. Do not change SMTP/firewall or passwords in this PR.

## Single-writer handover (future approved maintenance window only)

1. Approve the exact code, functional changes, staff access, artifact and recovery
   plan. Verify an independently decryptable fresh offsite backup and retained
   rollback release. Resolve pending review/protection failures without bypass.
2. Leave the new workflow/helper locked. Fence the old automatic source using
   its deployment gate. Do not disable unrelated CI, imports, backups or cron.
3. Let every already accepted legacy run finish. A gate change does not cancel
   queued/in-progress work. Inspect all pages/statuses on GitHub and the receiver
   deployment states plus shared lock. Unknown, interrupted or busy means STOP.
4. Run the following locally with existing read permission:

   ```sh
   python3 tools/check_cutover_readiness.py --legacy-repository OWNER/REPO --approver OWNER_LOGIN
   ```

   Only GET calls
   are made. It fails closed when evidence is absent. Do not give CI extra access
   just to run this check. A passing snapshot is not a mutex or activation permit.
5. Recheck the fence and idle receiver immediately before the authorized switch.
   Concurrency groups are repository-local; the receiver lock serializes work
   but does not prevent alternating releases from two enabled sources. Keep the
   old source fenced throughout new-source acceptance and any release rollback.
6. Only a separate approved activation PR may remove the two code locks. Verify
   approvals, current main CI and the exact SHA again. Submit the artifact once.
   If upload/status is ambiguous, inspect status: never replay or restore blindly.
7. Verify release SHA, login/assets, cron/imports, deduplication and next automatic
   backup. Do not declare every weekly/monthly path tested from a short sample.
8. A release rollback stays on the selected single source; database restore needs
   separate approval and reconciliation. To return to the old source, fence and
   drain the new one first. Never re-enable both to troubleshoot.

Until this window is authorized, the legacy source remains active and no fence,
secret installation, dispatch, server deployment, or private-PR merge is allowed.
