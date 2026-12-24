# Extraction plan

The Artisan Runner started inside iHub. This repository makes it a standalone Laravel package that any application can install. iHub keeps its own copy while the package is built; the package is tested on a fresh Laravel application, not on iHub.

## Decisions

| Decision | Value |
|---|---|
| Repository | `github.com/xee25/laravel-artisan-runner` |
| Composer name | `xee25/laravel-artisan-runner` |
| Namespace | `Xee25\ArtisanRunner` |
| PHP | 8.2 and later |
| Laravel | 12 and 13 (11 dropped: 35 unfixed security advisories, and Composer 2.9+ refuses to install it) |
| Licence | MIT |
| Tested on | a fresh `laravel new` application, not iHub |

## What moves from iHub

| Area | iHub files | In the package |
|---|---|---|
| Core | `app/Enums/ArtisanRunnerCommand.php`, `app/Services/ArtisanRunner/*` (7), `app/Jobs/ArtisanRunner/*` (2), `app/Events/ArtisanRunner/*` (2), `app/Exceptions/ArtisanRunnerException.php`, `app/Rules/ExistingSeederClass.php`, `app/Rules/ExistingMigrationFile.php` | `src/` |
| HTTP | `app/Http/Controllers/ArtisanRunnerController.php`, `app/Http/Requests/ArtisanRunner/*` (4), `app/Http/Resources/ArtisanRunner/*` (2), `app/Http/Middleware/ArtisanRunnerEnabled.php`, `app/Http/Middleware/ArtisanRunnerAccess.php` | `src/Http/` |
| Data | `app/Repositories/ArtisanRunner/*` (4), the four `artisan_runner_*` migrations | `src/Repositories/`, `database/migrations/` (two migrations) |
| UI | `resources/views/artisan-runner/*` (3) | `resources/views/`, publishable |
| Wiring | its routes in `routes/web.php`, its channel in `routes/channels.php`, its bindings in `AppServiceProvider`, `config/artisan_runner.php` | `routes/web.php`, `routes/channels.php`, `ArtisanRunnerServiceProvider`, `config/artisan-runner.php` |
| Tests | 18 test files | `tests/`, on Orchestra Testbench |

Stays in iHub: the shared `/tools` sign-in (`ToolsAuthenticate`, `ToolsLoginService`, the `tools` views), the permission seeders, the Horizon job explorer and the debug log viewer.

## Phase 1 — Package skeleton

- [x] `composer.json` with PSR-4 autoload, `illuminate/*` requirements and Laravel auto-discovery
- [x] `ArtisanRunnerServiceProvider`: merges and publishes the config, registers `artisan-runner:install`
- [x] Pest on Orchestra Testbench, and a GitHub Actions matrix (PHP 8.2 to 8.4, Laravel 11 and 12)

Done when `composer test` passes and the provider boots on an empty Testbench application.

## Phase 2 — Copy the code and decouple it

Copy the files, rename their namespaces, then turn each iHub coupling into configuration:

| iHub coupling | Package setting |
|---|---|
| `ToolsAuthenticate`, the `web` guard | `middleware` (default `['web', 'auth']`) and `guard` (default `web`) |
| Spatie `artisan_runner_execute` / `artisan_runner_custom` | Gates `artisanRunner.run` and `artisanRunner.appCommands`, defined by the application; everyone is refused until it does |
| The `mysql` connection in the repositories | `database.connection`, default the application's default connection |
| The `artisan_runner_job` connection and `artisan_runner` queue | `queue.connection` and `queue.name` |
| Reverb with Echo loaded from a CDN | `broadcasting`, off by default; the page polls the status endpoint instead |
| The fixed command list in the enum | `commands`, to switch each built-in command on or off, plus a way to register more |
| `config:show`'s safe files, the app-command exclusions | configuration arrays |
| The `/artisan-runner` path, `ARTISAN_RUNNER_ENABLED` | `path`, and `enabled` (default `false`) |
| The "All tools" link and the signed-in email in the header | `back_url`, and the user from the configured guard |
| Seeder and migration paths | `seeders_path`, `migrations_path` |
| A 900-second job timeout | `job.timeout`, default 300, with a `retryUntil()` deadline |
| iHub-only comments (post-deploy script, AGENTS.md) | removed; what matters moves to the README |

Done when a search of `src/` finds no `App\`, `Spatie`, `ToolsAuthenticate` or hard-coded connection name, and every iHub behaviour can be reproduced through configuration.

Status:

- [x] 31 files copied from iHub's `ihub-tools` branch (`a6486e25b3`) and renamed into `Xee25\ArtisanRunner`
- [x] Gates `artisanRunner` and `artisanRunnerAppCommands` replace the Spatie permissions; no gate defined means no access
- [x] Guard, database connection, queue connection and name, job timeout and expiry (`retryUntil()`), seeder and migration paths, `config:show` files, disabled commands, broadcasting and header links come from `config/artisan-runner.php`
- [x] Horizon and Spatie Permission commands are offered only when those packages are installed; iHub's own `redis:cache-clear` is dropped from Refresh caches
- [x] With broadcasting off (the default) the page polls the run it shows every 3 s and loads no Echo or Pusher script
- [x] iHub's four migrations folded into two, with the same table and column names
- [x] The coupling search finds no iHub reference in `src`, `resources`, `routes`, `database` or `config`
- [x] Smoke tests: disabled → 404, no gate or refused → 403, allowed → page; app commands only with the second gate; a quick run recorded; a seed run batched on the configured queue; an unknown seeder refused

## Phase 3 — Tests

- [x] Port the 18 test files to Testbench (with SQLite in memory), against fixture seeders and migrations in `tests/Fixtures` instead of iHub's folders
- [x] iHub's Spatie permission checks rewritten as gates (`grantRunner()` in `tests/Pest.php` keeps the old permission names readable)
- [x] Refused when no gate is defined, or when the gate refuses
- [x] Polls when broadcasting is off; loads Echo only when it is on; the channel is registered only when it is on
- [x] Uses the configured guard, database connection, queue connection and name, timeout and expiry, seeder and migration paths, `config:show` files and disabled commands
- [x] Horizon and Spatie Permission commands appear only with those packages installed
- [x] `artisan-runner:install` publishes the config and warns when the job batches table is missing
- [x] Migrations and the suite on MySQL and PostgreSQL: CI job `databases`, green on both

Result: 348 tests, 1,129 assertions, 99.7% line coverage of `src/`, passing locally on Laravel 12 and 13 (PHP 8.4, SQLite). The CI matrix covers PHP 8.2 to 8.4 on Laravel 12 and PHP 8.3 to 8.4 on Laravel 13.

## Phase 4 — Documentation and first release

- [x] README: installation, every configuration key, defining the gates, a queue worker or Horizon supervisor whose `retry_after` exceeds the job timeout, optional broadcasting, and a security section
- [x] CHANGELOG for 1.0.0, MIT licence, `homepage` and `support` links in `composer.json`
- [x] Laravel 13 support; Laravel 11 dropped
- [x] Found while writing the README: an expired job left its run on Queued, and a seeder's expiry was counted from the start of the run rather than its own turn. Both fixed, with tests
- [ ] CI green on the full matrix after the push
- [ ] Tag `v1.0.0`
- [ ] Submit to Packagist, so `composer require` works without a `repositories` entry

## Phase 5 — Test on a fresh Laravel application

1. `laravel new runner-sandbox`
2. Require the package, first from a `path` repository pointing at this folder, then from the GitHub `vcs` repository
3. `php artisan artisan-runner:install`, then `php artisan migrate`
4. Define the gates, set `ARTISAN_RUNNER_ENABLED=true`, start a queue worker
5. From the page: run a quick command, run two seeders in order, stop a seed run, run one pending migration

Done when every step above works from the README alone.

Result (23 December 2026): passed on a fresh Laravel 13.49.0 app (PHP 8.4, SQLite, `database` queue), with `v1.0.0` installed from the GitHub `vcs` repository:

- [x] `artisan-runner:install` published the config, the batch table already existed (Laravel's default `jobs` migration), both migrations ran, and Composer's audit found no advisories
- [x] A guest went through the application's own `/login` and came back to the runner
- [x] Run one migration: the only pending migration ran in the background, and the list then showed none pending
- [x] Seeders in a chosen order (a nested `Reports\` seeder first): both ran, each with its own section and time
- [x] A failing seeder mid-chain: the seeder before it succeeded, the one after was skipped and wrote nothing, the run shows Did not finish
- [x] Stop during a 20-second seeder: that seeder finished, the next was skipped, the run shows Did not finish with "Stopped before the remaining seeders ran."
- [x] `about` ran in the request; an app command (`demo:greet Sandbox --shout`) ran in the background with fields built from its signature
- [x] Polling (broadcasting off) refreshed each background run on its own; the history listed every run with its outcome
- [x] The database matched the page: a row from each seeder that succeeded, none from those that failed or were skipped, no jobs left on the queue

## Risks

- **Table compatibility:** keep iHub's table and column names, so iHub can adopt the package later without moving data.
- **`job_batches`:** seed runs need the application's batch table; the install command checks for it.
- **Security:** the page runs commands that change data. Off by default, refused until a gate allows, and never enabled in production by default.
- **Drift:** until iHub adopts the package, a fix to one copy must be made to the other.
