# Laravel Artisan Runner

[![tests](https://github.com/xee25/laravel-artisan-runner/actions/workflows/tests.yml/badge.svg)](https://github.com/xee25/laravel-artisan-runner/actions/workflows/tests.yml)

A guarded web page for running a fixed set of artisan commands, seeders and migrations in a Laravel application, without shell access to the server.

- **Built-in commands:** refresh caches, restart queue workers, migration status, run one pending migration or all of them, scheduled tasks, routes, broadcast channels, `about`, `config:show` for safe files, and Horizon and Spatie Permission commands when those packages are installed.
- **Seeders:** pick any number from a searchable list grouped by folder, put them in order, and run them as one background job chain. Each seeder's status, time and output are recorded, the run stops at the first failure, and you can stop a run between seeders.
- **Migrations:** pick one pending migration from a list, or run all of them.
- **App commands** (optional): any artisan command defined in your application's own code, with inputs built from its signature.
- **History:** every run is recorded with who ran it, where, how long it took and its output.

Nothing is reachable until you enable it and define who may use it.

## Requirements

- PHP 8.2 or later (Laravel 13 needs PHP 8.3 or later)
- Laravel 12 or 13
- A queue worker, for seeders, migrations and app commands
- The job batches table, for seed runs

## Installation

```bash
composer require xee25/laravel-artisan-runner
php artisan artisan-runner:install
php artisan migrate
```

`artisan-runner:install` publishes `config/artisan-runner.php` and warns you if the job batches table is missing. If it is, create it first:

```bash
php artisan make:queue-batches-table
php artisan migrate
```

Then:

1. Enable the page in the environments that should have it:

   ```dotenv
   ARTISAN_RUNNER_ENABLED=true
   ```

2. Define who may use it, in a service provider's `boot()` method:

   ```php
   use Illuminate\Support\Facades\Gate;
   use Xee25\ArtisanRunner\ArtisanRunner;

   Gate::define(ArtisanRunner::GATE, fn ($user) => $user->is_admin);
   ```

3. Run a queue worker on the runner's queue (see [Queue](#queue)).

The page is then at `/artisan-runner`.

## Access

Three layers stand between a request and a command:

| Layer | Default | Effect |
|---|---|---|
| `enabled` | `false` | While off, every runner URL answers 404 |
| `middleware` | `['web', 'auth']` | Your application's own authentication; guests go to your login page |
| Gates | not defined | The runner checks `artisanRunner` on every request; a gate that is not defined refuses everyone |

App commands need a second gate as well:

```php
Gate::define(ArtisanRunner::APP_COMMANDS_GATE, fn ($user) => $user->is_developer);
```

Use `guard` to authenticate the runner's user on a guard other than your default one.

## Queue

Seeders, migrations, app commands and `crontab -l` run in queue jobs, so a slow seeder is never cut off by a web request timeout.

```dotenv
ARTISAN_RUNNER_QUEUE_CONNECTION=redis
ARTISAN_RUNNER_QUEUE=artisan-runner
ARTISAN_RUNNER_JOB_TIMEOUT=300
```

```bash
php artisan queue:work redis --queue=artisan-runner --timeout=300
```

Give the connection a `retry_after` longer than the job timeout. A worker that reclaims a job still running is harmless: each job claims its run or seeder first, and a reclaimed copy does nothing. A job not started within `job.expire_after_minutes` is dropped, and its run is closed as not finished.

A seed run is a batch. When a seeder fails, the seeders after it never run, so the batch stays unfinished in `job_batches`; a stopped run's batch is marked cancelled. If you prune batches, include both:

```php
Schedule::command('queue:prune-batches --hours=48 --unfinished=72 --cancelled=72')->daily();
```

With Horizon, add the queue to a supervisor:

```php
'supervisor-artisan-runner' => [
    'connection' => 'redis',
    'queue' => ['artisan-runner'],
    'maxProcesses' => 1,
    'timeout' => 300,
],
```

## Live updates

By default the page polls a running run every 3 seconds. To push updates instead, set up broadcasting with Reverb or Pusher and enable it:

```dotenv
ARTISAN_RUNNER_BROADCASTING=true
```

The page then loads Laravel Echo and listens on the private channel `artisan-runner.{userId}`, authorised with the same gate.

## Configuration

Every key in `config/artisan-runner.php`:

| Key | Default | What it does |
|---|---|---|
| `enabled` | `env('ARTISAN_RUNNER_ENABLED', false)` | Turns the page on |
| `path` | `artisan-runner` | URL prefix |
| `middleware` | `['web', 'auth']` | Middleware on every runner route, before the gate |
| `guard` | `null` (default guard) | Guard whose user runs commands |
| `database.connection` | `null` (default connection) | Where the run history is stored |
| `queue.connection` | `null` (default connection) | Queue connection for background runs |
| `queue.name` | `artisan-runner` | Queue name for background runs |
| `job.timeout` | `300` | Seconds one background command, or one seeder, may run |
| `job.expire_after_minutes` | `60` | A queued job not started by then is not started at all |
| `disabled_commands` | `['horizon-terminate']` | Built-in commands not offered, by key |
| `config_show_files` | `artisan-runner`, `cache`, `cors`, `hashing`, `logging`, `queue`, `session`, `view` | Config files `config:show` may print |
| `excluded_app_commands` | `[]` | App commands never offered, by name |
| `seeders.path` | `database_path('seeders')` | Folder the seeder list is built from |
| `seeders.namespace` | `Database\Seeders\` | Namespace of that folder |
| `migrations.path` | `database_path('migrations')` | Folder the migration list and Run one migration use |
| `broadcasting.*` | off; Reverb or Pusher settings from your `.env` | Live updates |
| `back_url` | `null` | Shows a Back link in the header |
| `logout_url` | `null` | Shows a Sign out button that posts here |

To restyle the page, publish its views:

```bash
php artisan vendor:publish --tag=artisan-runner-views
```

## Security

- **Keep it off in production unless you need it.** `ARTISAN_RUNNER_ENABLED` defaults to `false`.
- **Gates refuse by default.** No gate defined means no access, even for signed-in users.
- **Only listed commands run.** The page offers a fixed list; seeder and migration names are checked against your folders before anything runs, and a script in the seeders folder is never loaded.
- **`config:show` is limited** to the files you list, and values that look like secrets are masked. Never list a file holding credentials (`database`, `mail`, `services`, `app`...).
- **App commands run with the application's full rights.** Give the app-commands gate only to people you would give shell access.
- **Runs are throttled** to six a minute per user, every run is logged, and the pages send `X-Frame-Options: DENY` and `Cache-Control: no-store`.

## Testing

```bash
composer install
composer test
```

The suite runs on SQLite in memory. CI also runs it on MySQL and PostgreSQL, across PHP 8.2 to 8.4 and Laravel 12 and 13.

## Licence

MIT. See [LICENSE](LICENSE).
