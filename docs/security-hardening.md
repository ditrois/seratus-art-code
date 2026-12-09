# Private security hardening — not deployed

This branch is a local candidate. It does not change production configuration,
credentials, data, deployment workflows, scheduler cadence, backups or DNS.

## Default rights matrix

| Verified identity | Finance/calculator read | Finance write | Settings/import | User administration | Role/permission administration |
|---|---|---|---|---|---|
| No staff role | No | No | No | No | No |
| Operator | Yes | No | No | No | No |
| Admin | Yes | Yes | Yes | Operator targets only | No |
| Superadmin | Yes | Yes | Yes | Policy-controlled | Yes |

Public signup is removed. Users must verify email. Legacy DB permission grants
cannot override this server-side matrix. New accounts have no implicit role.
Admins may only assign operator; root may assign existing custom roles but these
do not implicitly gain financial rights. Built-in roles cannot be renamed/deleted.
Account deletion/demotion protects self and last-root access, including bulk and
self-service profile deletion. UI visibility is supplementary, not authorization.

Financial amounts remain signed for existing corrections/refunds; types, bounds,
dates and referenced transactions are validated. This does not change accounting
formulas. The report-state endpoint accepts only calendar-scoped laba/bagiHasil
keys and the existing `clicked` flag; import cursors are not API-editable.

The manual import is POST with CSRF, permission and throttling. Existing single
writer lock, deduplication, cursor handling and cron opt-in remain. Do not trigger
live email fetches to test this change. Toast renders text; exception messages and
business content are not sent in flash or diagnostic importer logs.

## Required before any production rollout

1. Owner review of the rights matrix, especially operator read-only access.
2. Review staff role membership and email verification readiness through an
   authorized workflow. No automatic backfill or staff verification was performed.
3. Confirm the outgoing verification-email flow or approved account onboarding.
4. Run full CI and regression tests. Separately authorize merge/deploy.
5. Do not rotate/test old secrets or recovery codes without separate approval.

## Files retained privately

Root business CSVs, SQL backup, logs, app.zip, env snapshots, recovery codes and
the legacy database tool are removed from Git's candidate index, not deleted
from the existing checkout. Ignore rules prevent accidental re-addition. Private
history is preserved and still contains sensitive information. It must never be
published or treated as sanitized. No backup purge/history rewrite was performed.
