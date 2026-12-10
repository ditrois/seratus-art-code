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

## IMAP import efficiency and diagnostics

The mailbox adapter keeps its successfully resolved INBOX Folder for its own
connection instead of enumerating all mailbox folders for every search/message.
Each operation still creates a fresh query, keeps messages unread and does not
fetch/write flags. Search constraints and UID results are not cached across calls.
Overlapping Shopee search results fetch each UID once; invoice deduplication,
per-message transactions, the import lock and cursor-update rules are unchanged.

Operations taking at least five seconds emit only a stage and duration. Failures
emit stage, duration and exception class, never a search string, UID, mailbox
address, host, credential, message content or exception object/message. Successful
fast operations do not add logs; diagnostic logging failures do not mask the
operation's result or original error. Existing framework exception handling is
not replaced by this diagnostic layer.

The 30-second IMAP timeout is per network operation, not a whole-import deadline.
This change reduces avoidable requests and adds evidence for slow stages; it
does not increase the systemd limit, add automatic retries, prove an external
mail-server incident resolved, or authorize any live import/deployment.

## Files retained privately

Root business CSVs, SQL backup, logs, app.zip, env snapshots, recovery codes and
the legacy database tool are removed from Git's candidate index, not deleted
from the existing checkout. Ignore rules prevent accidental re-addition. Private
history is preserved and still contains sensitive information. It must never be
published or treated as sanitized. No backup purge/history rewrite was performed.
