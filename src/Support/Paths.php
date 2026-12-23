<?php

declare(strict_types=1);

namespace Xee25\ArtisanRunner\Support;

// Where the application keeps its seeders and migrations, as configured.
final class Paths
{
    public static function seeders(): string
    {
        return rtrim((string) (config('artisan-runner.seeders.path') ?? database_path('seeders')), '/\\');
    }

    public static function seederNamespace(): string
    {
        return rtrim((string) config('artisan-runner.seeders.namespace', 'Database\\Seeders\\'), '\\').'\\';
    }

    public static function migrations(): string
    {
        return rtrim((string) (config('artisan-runner.migrations.path') ?? database_path('migrations')), '/\\');
    }
}
