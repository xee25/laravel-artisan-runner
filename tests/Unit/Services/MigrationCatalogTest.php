<?php

declare(strict_types=1);

use Xee25\ArtisanRunner\Services\MigrationCatalog;
use Illuminate\Database\Migrations\MigrationRepositoryInterface;
use Illuminate\Database\Migrations\Migrator;
use Psr\Log\LoggerInterface;

afterEach(fn () => Mockery::close());

/** Every migration file directly under database/migrations that migrate-one accepts, sorted as migrate runs them. */
$files = (function (): array {
    $names = array_values(array_filter(
        array_map(fn (string $path): string => basename($path, '.php'), glob(dirname(__DIR__, 2).'/Fixtures/migrations/*.php')),
        fn (string $name): bool => preg_match(MigrationCatalog::PATTERN, $name) === 1,
    ));
    sort($names, SORT_STRING);

    return $names;
})();

$catalog = function (MigrationRepositoryInterface|Throwable $repository, ?LoggerInterface $logger = null): MigrationCatalog {
    $migrator = Mockery::mock(Migrator::class);
    $repository instanceof Throwable
        ? $migrator->shouldReceive('getRepository')->andThrow($repository)
        : $migrator->shouldReceive('getRepository')->andReturn($repository);

    return new MigrationCatalog($migrator, $logger ?? Mockery::spy(LoggerInterface::class));
};

it('lists only the files not yet run, in the order migrate runs them', function () use ($files, $catalog) {
    $repository = Mockery::mock(MigrationRepositoryInterface::class);
    $repository->shouldReceive('getRan')->once()->andReturn(array_slice($files, 0, -2));

    expect($catalog($repository)->pending())->toBe(['migrations' => array_slice($files, -2), 'pending_only' => true]);
});

it('lists nothing once every file has run', function () use ($files, $catalog) {
    $repository = Mockery::mock(MigrationRepositoryInterface::class);
    $repository->shouldReceive('getRan')->once()->andReturn($files);

    expect($catalog($repository)->pending())->toBe(['migrations' => [], 'pending_only' => true]);
});

it('leaves out the subfolders, so only files migrate-one can run are offered', function () use ($catalog) {
    $repository = Mockery::mock(MigrationRepositoryInterface::class);
    $repository->shouldReceive('getRan')->once()->andReturn([]);

    $offered = $catalog($repository)->pending()['migrations'];

    expect($offered)->not->toBeEmpty()
        ->and($offered)->each->toMatch(MigrationCatalog::PATTERN)
        ->and(array_filter($offered, fn (string $name) => is_file(dirname(__DIR__, 2).'/Fixtures/migrations/'.$name.'.php')))->toHaveCount(count($offered));
});

it('lists every file, and logs why, when the migrations table cannot be read', function () use ($files, $catalog) {
    $logger = Mockery::spy(LoggerInterface::class);

    expect($catalog(new RuntimeException('no migrations table'), $logger)->pending())->toBe(['migrations' => $files, 'pending_only' => false]);
    $logger->shouldHaveReceived('error')->with('artisan_runner.migrations_unavailable', ['message' => 'no migrations table']);
});
