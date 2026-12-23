<?php

declare(strict_types=1);

namespace Xee25\ArtisanRunner\Services;

use Illuminate\Database\Migrations\Migrator;
use Xee25\ArtisanRunner\Support\Paths;
use Psr\Log\LoggerInterface;
use Throwable;

// Migration files directly under database/migrations, named as migrate:status prints them; the subfolders are not offered.
class MigrationCatalog
{
    public const PATTERN = '/^\d{4}_\d{2}_\d{2}_\d{6}_[A-Za-z0-9_]+$/';

    public function __construct(private readonly Migrator $migrator, private readonly LoggerInterface $logger)
    {
    }

    /**
     * The files not yet run, in the order migrate would run them; every file when the migrations table cannot be read.
     *
     * @return array{migrations: list<string>, pending_only: bool}
     */
    public function pending(): array
    {
        $files = array_values(array_filter(
            array_map(fn (string $path): string => basename($path, '.php'), glob(Paths::migrations().'/*.php') ?: []),
            fn (string $name): bool => preg_match(self::PATTERN, $name) === 1,
        ));
        sort($files, SORT_STRING);

        try {
            $ran = array_flip($this->migrator->getRepository()->getRan());
        } catch (Throwable $exception) {
            $this->logger->error('artisan_runner.migrations_unavailable', ['message' => $exception->getMessage()]);

            return ['migrations' => $files, 'pending_only' => false];
        }

        return ['migrations' => array_values(array_filter($files, fn (string $name): bool => ! isset($ran[$name]))), 'pending_only' => true];
    }
}
