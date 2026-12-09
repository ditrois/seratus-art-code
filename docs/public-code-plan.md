# seratus-art-code — preparation only

No public repository is created or authorized by this branch. The original repo,
issues, discussions, attachments, history, Actions data and operations stay private.

`python3 tools/check_public_code.py` verifies that sensitive file types have left
the current tracked index and reports the allowlisted candidate paths. It does
not copy/export code, publish a repo, or certify a license. Unknown paths are not
silently included. Synthetic CSV fixtures are individually hash-pinned.

Original Ditrois code is MIT with separate upstream attribution/notices. Template
MIT metadata, original branding and replacement Heroicons are documented in
THIRD_PARTY_NOTICES.md. Old unDraw illustrations, Laravel brand assets and unused
welcome pages are omitted. The reviewed original favicon is hash-pinned; inline
legacy artwork and hardcoded analytics IDs are rejected by the candidate check.
Builds emit notices; analytics is opt-in/default off, production-only. Final
selected-tree/rights/artifact review and explicit publication approval are still
required. No license claim sanitizes private history or relicenses dependencies.

Future export must have a new clean history, only reviewed source and synthetic
fixtures, empty secret examples, notice files, and a secret-free test workflow.
Use GitHub standard hosted runners, PHP 8.5/SQLite memory and Node 22, tests for
PHP/JS/Vue, locked dependency audits, client/SSR builds and manifest checks. Do
not use a private runner, deployment key, external mailbox or production data.
Keep integrations disabled; pin Actions to reviewed commit SHAs. Do not copy
the original `.github` directory or production ops/runbooks as a public shortcut.

Private CI currently gates OVH deployment. The production workflow, deployment
job/guards and ops files remain unchanged. Do not disable them now or introduce another active deployment.
Making the public repo the sole code/deploy source and retiring duplicate CI is
a later, separately approved cutover with verification and rollback. Property,
email and existing backup writers must not be disturbed.

No additional local clone/worktree is needed or permitted. Reuse the existing checkout
and construct a selected new Git tree without rewriting the private history or
overwriting local work. Review the final tree, bundles, fixtures, PR text and
artifacts again before requesting publication approval.

## Inactive public CI candidate

`docs/public-ci.yml.example` is deliberately outside `.github/workflows`. It does
not run in this private repo or replace its CI/deployment. The candidate mapping
places only this reviewed template at `.github/workflows/ci.yml`, and replaces the
private README with `docs/public-code-README.md`. Do not export private workflows,
their scripts, `ops/`, internal migration evidence or ops-dependent Python tests.
Only empty `.gitignore` runtime placeholders are included, never runtime data.

The proposed workflow has one GitHub-hosted Ubuntu job, PHP 8.5/SQLite, Node 22,
Ruby for YAML policy tests, locked dependency installs without application hooks,
synthetic PHP/JS/Vue tests and client/SSR builds with license notices. It runs only
for PRs/main pushes on the named PUBLIC candidate repo, with read-only contents,
nonpersistent checkout credentials, bounded concurrency and a 15-minute timeout.
No configured project secrets, environments, deployment, SSH, OVH runner, cron,
queue workers, mailbox import, cache sharing or artifact upload is included.
GitHub's automatic ephemeral read-only checkout token is still used by checkout;
this is not a supplied project secret. Public registries are contacted to install
dependencies, not to run application integrations. No live public CI run is
claimed while the public repo and workflow are not authorized/created.

`tests/public_ci_policy_test.py` parses the workflow with Ruby's standard YAML
library, enforces reviewed immutable actions, safe inputs and the exact command
sequence, and tests that unsafe changes are rejected. It reads the inactive
template here and the mapped workflow in a future reviewed public tree. Run only
`python3 -m unittest discover -s tests -p 'public_*_test.py'` in public CI, not the
private dump-conversion or deployment-contract suites.

## Authorized temporary CI installation test

The private PR test job additionally checks a clean installation through
`.github/scripts/test_public_candidate.py`. This is the explicitly authorized
exception for a temporary CI-only source copy, not permission for new local
checkouts or publication. It runs only on same-repository pull requests, outside
the original workspace under RUNNER_TEMP, and removes its temporary directory.
Production deployment guards and the separate deployment workflow are unchanged.

The harness reads committed allowlisted blobs, maps the public README/workflow,
and copies no original Git history, env, vendor, node_modules, private operations
or data. It creates a parentless local test history without any remote. It uses
PHP 8.5/SQLite/PCOV, Node 22 and Ruby 3.4 already installed in isolated PR CI, with
an allowlisted environment and separate empty package/config caches. It runs the
exact reviewed public workflow shell stages, including locked dependency installs
without scripts/plugins, synthetic tests, client/SSR builds and notice checks.
Application integrations/analytics remain disabled. Public package downloads are
necessary; this is not a network-denied dependency-installation claim.

The report `build/coverage/public-candidate-install.json` records the exact tree,
source-to-target blob receipt, runtimes, stage exits and cleanup. No secret values
or application data are reported. Passing this check proves the selected tree
installs/tests in private isolated CI, not that the still-inactive public GitHub
workflow or its hosted-runner setup actions have executed. Merge, deployment,
public repository creation and public CI activation remain separate approvals.
