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
        $app['config']->set('database.connections.testing', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
    }
}
