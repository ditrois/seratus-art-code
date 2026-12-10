# Import scheduler health

The existing `artisan schedule:run` entry point, minute cadence, three import
commands, overlap mutexes and global import lock are unchanged. No additional
scheduler, mailbox retry, credential, or systemd change is required.

For foreground Tokopedia, Shopee and Etsy jobs, the application adapts Laravel's
boolean scheduler callback to the integer `TaskResult` expected by its console
renderer. Check the final task label and process status, not a generic systemd
"finished" message:

- `DONE`: the import command exited zero.
- `FAIL`: a nonzero exit or an exception before an exit code was available.
- `SKIPPED`: the scheduling overlap mutex prevented this invocation. This is
  neither an import success nor an error.

Any failed import makes the whole scheduler invocation exit 1 **after** allowing
the other due markets to run. Laravel's event dispatch, failure callbacks and
mutex release still run. The next natural minute starts with a fresh failure
status. Other commands and background events retain framework behavior.

The application also emits `Seratus scheduled import failed.` with only market
and exit code (possibly null). Mailbox diagnostics contain operation, duration
and exception class. Do not publish exception bodies, credentials or message
content. An SDK `AuthFailedException` can wrap a connection/read failure; it is
not by itself evidence that a password must be changed.

This change does not repair an external IMAP outage or retry a failed batch.
Existing cursor rules and invoice deduplication remain in place. Inspect later
natural invocations and application errors; a zero exit alone does not prove a
new order existed or was imported. Do not create synthetic production orders,
trigger manual imports, or change mailbox credentials for verification.

Regression tests execute synthetic scheduled events and mocked import commands
only. They cover success, nonzero exits, pre-exit exceptions, overlap skips,
remaining-market execution, next-tick recovery and unchanged cursors/data on
mailbox failures. They make no external mailbox requests.
