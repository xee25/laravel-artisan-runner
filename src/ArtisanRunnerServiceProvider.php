<?php

declare(strict_types=1);

namespace Xee25\ArtisanRunner;

use Illuminate\Support\ServiceProvider;
use Xee25\ArtisanRunner\Console\InstallCommand;

class ArtisanRunnerServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/artisan-runner.php', 'artisan-runner');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__.'/../config/artisan-runner.php' => config_path('artisan-runner.php')], 'artisan-runner-config');
            $this->commands([InstallCommand::class]);
        }
    }
}
