<?php

declare(strict_types=1);

namespace Xee25\ArtisanRunner;

use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Bus\QueueingDispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use Xee25\ArtisanRunner\Console\InstallCommand;
use Xee25\ArtisanRunner\Repositories\ArtisanRunnerRunRepository;
use Xee25\ArtisanRunner\Repositories\ArtisanRunnerStepRepository;
use Xee25\ArtisanRunner\Repositories\Contracts\ArtisanRunnerRunRepositoryInterface;
use Xee25\ArtisanRunner\Repositories\Contracts\ArtisanRunnerStepRepositoryInterface;
use Xee25\ArtisanRunner\Services\SeederRunService;

class ArtisanRunnerServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/artisan-runner.php', 'artisan-runner');

        $this->app->bind(ArtisanRunnerRunRepositoryInterface::class, fn (Application $app) => new ArtisanRunnerRunRepository($app['db'], $app['config']->get('artisan-runner.database.connection')));
        $this->app->bind(ArtisanRunnerStepRepositoryInterface::class, fn (Application $app) => new ArtisanRunnerStepRepository($app['db'], $app['config']->get('artisan-runner.database.connection')));

        // The bus as the application binds it, so a faked or decorated bus is the one seed runs dispatch on.
        $this->app->when(SeederRunService::class)->needs(QueueingDispatcher::class)->give(fn (Application $app) => $app->make(Dispatcher::class));
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'artisan-runner');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');

        // The channel exists only where broadcasting is on, so an application without it needs no broadcast setup.
        if ($this->app['config']->get('artisan-runner.broadcasting.enabled') === true && $this->app->bound('Illuminate\Contracts\Broadcasting\Factory')) {
            require __DIR__.'/../routes/channels.php';
        }

        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__.'/../config/artisan-runner.php' => config_path('artisan-runner.php')], 'artisan-runner-config');
            $this->publishes([__DIR__.'/../resources/views' => resource_path('views/vendor/artisan-runner')], 'artisan-runner-views');
            $this->commands([InstallCommand::class]);
        }
    }
}
