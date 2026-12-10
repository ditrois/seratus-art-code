# Single-source deployment and acceptance

The owner authorized cutover and then automatic deployment after successful
push/main CI. The legacy deployment source must remain disabled. Only this
public code repository may initiate normal releases; preserve the private
repository's history and do not merge its old hardening PR as a shortcut.
No production credentials, account lists, addresses or server identities belong
in public code. Keep operational evidence private.

## Repository and environment policy

- Protect `main`, including administrators: PR and successful up-to-date
  `tests-build` from the GitHub Actions app, resolved conversations, no force
  push or deletion. The owner's existing policy does not require human/codeowner
  PR approvals, but the PR and real CI requirements remain mandatory.
- CODEOWNERS nominates reviewers; it is not a substitute for CI or main protection.
- `ovh-production` permits exactly the **branch** `main`, not tags/wildcards.
  The owner explicitly authorized releases without a required human environment
  reviewer. Do not change other environment policies or enable admin bypass.
- Only successful origin-repository push/main CI may auto-deploy. Preserve
  workflow identity, run/attempt and current-SHA checks in the release helper.
- Keep tests/build secret-free. Only transport reads the existing restricted
  receiver key from the environment; never substitute an administrative key.
- Repository administrators can edit settings. Review later policy changes;
  these settings are not a guarantee against a malicious administrator.

## Release and recovery procedure

1. Keep both old-source fences in place: deployment gate false and old deploy
   workflow disabled. A gate change does not cancel accepted work. Inspect all
   GitHub active-run statuses/pages and receiver states/locks when changing the
   deployment source. Unknown/interrupted/busy means stop and inspect.
2. A push/main CI success starts `deploy.yml`; there is no manual approval gate.
   Superseded/invalid triggers cannot upload. Before a change window, verify a
   fresh independently recoverable offsite backup and retained rollback release.
   The existing receiver also backs up before changing the live release.
3. A manual fallback may request the exact current-main SHA:

   ```sh
   gh workflow run deploy.yml --ref main -f commit_sha=FULL_MAIN_SHA
   ```

   It has the same CI/context/receipt checks. A successful existing receipt skips
   upload. Do not use reruns to replay a failed or uncertain deployment.
4. The workflow concurrency group coordinates this repository only. Preserve
   the receiver lock and the old-source fence. Never enable two sources to
   troubleshoot. A release rollback stays on the selected source; returning to
   the old source requires fencing/draining the new one first and owner approval.
5. Inspect saved status after upload uncertainty. Never blindly resubmit, restore
   a database or reset a journal. A database restore requires separate approval
   and reconciliation. An emergency code stop can disable transport independently.
6. Verify live SHA, login/assets, migration state, natural imports/deduplication
   and backup readiness. Short samples do not prove all long-term or positive
   import branches. Preserve Property, email and unrelated cron/data settings.

The local read-only readiness check is:

```sh
python3 tools/check_cutover_readiness.py --legacy-repository OWNER/REPO --approver OWNER_LOGIN
```

It checks protected main, CODEOWNERS, the owner-approved automatic environment
policy, deployment gates and complete active-run inventories. It makes GET calls
only and does not authorize a release or act as a cross-repository mutex. Do not
give public CI private-repository credentials just to run this operator check.

After the private repository becomes docs-only, its old workflow files may be
removed. The operator check accepts a readable repository-wide Actions-disabled
policy without requiring a deleted workflow filename to resolve. If Actions is
enabled, the exact legacy deployment workflow must still appear as manually
disabled in a complete inventory. Missing/forbidden/unavailable API evidence is
never proof of retirement. The deployment gate must remain false and accepted
runs must still be drained. Do not disable Actions in this public repository.

## Staff acceptance and email boundaries

| Role | Verified login and financial read | Financial writes/import/settings | User administration | Roles/permissions |
| --- | --- | --- | --- | --- |
| superadmin | Yes | Yes | Yes, with last-superadmin/self safeguards | Yes |
| admin | Yes | Yes | Operator accounts only | No |
| operator | Yes | No | No | No |

Synthetic tests cover these boundaries, not real staff passwords or browser
acceptance. Preserve application key, database, IDs, password hashes and roles.
Each staff member confirms normal login and needed screens without sharing their
password with automation; record acceptance privately.

Unverified users cannot enter finance screens; changed emails require verification
again. With an `array`/`log` mailer, do not promise verification/reset delivery.
Do not bypass verification, bulk-verify users or expose reset links. SMTP,
mail hosting, firewall, passwords and recovery/onboarding changes require their
own approval and are not part of the automatic-deployment change.
