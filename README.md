# Laravel Artisan Runner

A guarded web page for running allowlisted artisan commands, seeders and migrations in a Laravel application, with background runs, per-seeder progress and a shared run history.

> **Work in progress.** The package is being extracted from an application; see [docs/EXTRACTION_PLAN.md](docs/EXTRACTION_PLAN.md) for what is done and what is next. It is not ready to install yet.

## Requirements

- PHP 8.2 or later
- Laravel 11 or 12

## Installation

```bash
composer require xee25/laravel-artisan-runner
php artisan artisan-runner:install
```

The page is off until you set `ARTISAN_RUNNER_ENABLED=true`.

## Testing

```bash
composer install
composer test
```
