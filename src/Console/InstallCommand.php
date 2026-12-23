<?php

declare(strict_types=1);

namespace Xee25\ArtisanRunner\Console;

use Illuminate\Console\Command;

class InstallCommand extends Command
{
    protected $signature = 'artisan-runner:install {--force : Overwrite files already published}';

    protected $description = 'Publish the Artisan Runner configuration';

    public function handle(): int
    {
        $this->call('vendor:publish', ['--tag' => 'artisan-runner-config', '--force' => (bool) $this->option('force')]);

        $this->components->info('Artisan Runner installed. Set ARTISAN_RUNNER_ENABLED=true and define its gates to open the page.');

        return self::SUCCESS;
    }
}
