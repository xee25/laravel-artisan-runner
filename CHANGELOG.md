# Changelog

All notable changes to this package are documented here. It follows [Semantic Versioning](https://semver.org).

## 1.0.1 — unreleased

### Documentation

- README: a failed seed run leaves an unfinished batch and a stopped one a cancelled batch, so prune with `--unfinished` and `--cancelled`; an expired job closes its run as not finished.

## 1.0.0 — 2026-12-23

First release, extracted from an application where the runner was first built.

### Added

- A page for running a fixed set of artisan commands: refresh caches, restart queue workers, migration status, run one pending migration or all of them, scheduled tasks, routes, broadcast channels, `about` and `config:show` for listed files, plus Horizon and Spatie Permission commands when those packages are installed.
- Seed runs: any number of seeders, in the order chosen, as one chain of jobs in a batch, with each seeder's status, time and output recorded; a run stops at the first failure and can be stopped between seeders.
- App commands: any artisan command defined in the application's own code, with inputs built from its signature, behind a second gate.
- Run history with who ran what, where, for how long, and the output of background runs.
- Access through the `artisanRunner` and `artisanRunnerAppCommands` gates; nothing is reachable until the application enables the page and defines them.
- Configurable path, middleware, guard, database connection, queue connection and name, job timeout and expiry, seeder and migration folders, `config:show` files, disabled commands, and header links.
- Live updates over Laravel Echo when broadcasting is enabled, and polling otherwise.
- `artisan-runner:install`, which publishes the configuration and warns when the job batches table is missing.

### Supported

- PHP 8.2 to 8.4, Laravel 12 and 13 (Laravel 13 needs PHP 8.3 or later).
- SQLite, MySQL and PostgreSQL for the run history.
