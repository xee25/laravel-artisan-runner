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
}
