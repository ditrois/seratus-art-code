# Seratus Art

Laravel/Inertia bookkeeping application. This code-only distribution contains
synthetic test data, not business records, credentials or production operations.
It is not a production deployment package or a copy of the original private history.

## Local development

PHP 8.5, Composer 2, Node 22 and SQLite are required (PHP 8.4 is also supported).
Use an existing checkout; never import production credentials or business data.

1. `mkdir -p bootstrap/cache storage/framework/cache/data storage/framework/sessions storage/framework/testing storage/framework/views storage/logs`
2. `composer install --no-scripts --no-plugins`
3. `npm ci --ignore-scripts`
4. Copy `.env.example` to `.env` only if `.env` does not already exist. Keep
   integrations, analytics and SSR disabled, `MAIL_MAILER=array` and SQLite.
5. Select a new, empty local SQLite file, then run `php artisan key:generate` and
   `php artisan migrate` locally. Never run `migrate:fresh` on an existing database.
6. `npm run build`, then `php artisan serve --host=127.0.0.1`.

No public registration is offered. An authorized administrator provisions accounts.
Example seeders refuse production/staging and use undisclosed random passwords;
they are not a production provisioning mechanism.

## Tests and builds

`composer test:coverage`, `npm run test:coverage`, `npm run test:ui`, `npm run build`.
PHPUnit uses synthetic SQLite memory data and disables integrations. Never start
a scheduler, queue worker or mailbox import as part of CI.

Public workflow policy tests require Ruby (YAML standard library) and Python 3:
`python3 -m unittest discover -s tests -p 'public_*_test.py'`.
The automatic CI workflow runs tests/build on GitHub-hosted Ubuntu, with read-only checkout
and no project secrets, SSH, deployment, production data or artifact uploads.
Dependency installation contacts public package registries; application integrations
are disabled. The built-in ephemeral read-only checkout token is not a configured
project secret and is not persisted in Git configuration.

## Security and licensing

See [application safeguards](docs/security-hardening.md), [MIT](LICENSE) for
original Ditrois contributions and [third-party notices](THIRD_PARTY_NOTICES.md).
Dependencies retain their own licenses; builds emit their notices. Analytics and
remote fonts are off by default. This repository does not configure a live site.

## Code and private issue tracker

Canonical code repository: [ditrois/seratus-art](https://github.com/ditrois/seratus-art).
Internal issues, records and operational documentation remain in
[ditrois/seratus-art-private](https://github.com/ditrois/seratus-art-private),
visible only to authorized staff. These links are the coordinated rename targets;
repository IDs, issue numbers and histories are preserved. No submodule is used.

## Deployment

The [deployment workflow](.github/workflows/deploy.yml) releases only current
main after matching successful public CI. Immutable repository identity guards
allow the coordinated rename without authorizing the private issue repository.
The private repository's Actions remain disabled. See the
[deployment safeguards](docs/deployment-readiness.md).
