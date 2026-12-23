# Changelog

## Unreleased

- Package skeleton: service provider, configuration, `artisan-runner:install`, test suite.
- The runner itself, extracted from iHub: page, background runs, seed runs as chained batches with per-seeder steps, run history.
- Access through the `artisanRunner` and `artisanRunnerAppCommands` gates; nothing is reachable until the application defines them.
- Configurable guard, database connection, queue, job timeout and expiry, seeder and migration paths; optional broadcasting with a polling fallback.
- `artisan-runner:install` warns when the job batches table is missing.
- Test suite: 342 tests on Testbench with fixture seeders and migrations; CI on MySQL and PostgreSQL as well as SQLite.
