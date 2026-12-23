<?php

declare(strict_types=1);

namespace Xee25\ArtisanRunner\Tests;

use Orchestra\Testbench\TestCase as Orchestra;
use Xee25\ArtisanRunner\ArtisanRunnerServiceProvider;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [ArtisanRunnerServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', $this->testDatabase());
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
        $app['config']->set('artisan-runner.seeders.path', __DIR__.'/Fixtures/Seeders');
        $app['config']->set('artisan-runner.seeders.namespace', 'Xee25\\ArtisanRunner\\Tests\\Fixtures\\Seeders\\');
        $app['config']->set('artisan-runner.migrations.path', __DIR__.'/Fixtures/migrations');
        $app['config']->set('artisan-runner.queue.connection', 'runner-connection');
        $app['config']->set('artisan-runner.queue.name', 'runner-queue');
        $app['config']->set('auth.guards.other', ['driver' => 'session', 'provider' => 'users']);
    }

    // SQLite in memory by default; CI also runs the suite on MySQL and PostgreSQL through ARTISAN_RUNNER_TEST_DB.
    private function testDatabase(): array
    {
        $server = fn (string $driver, int $port): array => [
            'driver' => $driver,
            'host' => getenv('DB_HOST') ?: '127.0.0.1',
            'port' => (int) (getenv('DB_PORT') ?: $port),
            'database' => getenv('DB_DATABASE') ?: 'artisan_runner',
            'username' => getenv('DB_USERNAME') ?: 'root',
            'password' => getenv('DB_PASSWORD') ?: '',
            'prefix' => '',
        ];

        return match (getenv('ARTISAN_RUNNER_TEST_DB') ?: 'sqlite') {
            'mysql' => $server('mysql', 3306) + ['charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci'],
            'pgsql' => $server('pgsql', 5432) + ['charset' => 'utf8', 'schema' => 'public'],
            default => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
        };
    }
}
