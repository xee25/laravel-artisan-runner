<?php

declare(strict_types=1);

namespace Xee25\ArtisanRunner\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Throwable;

class InstallCommand extends Command
{
    protected $signature = 'artisan-runner:install {--force : Overwrite files already published}';

    protected $description = 'Publish the Artisan Runner configuration and check what it needs';

    public function handle(): int
    {
        $this->call('vendor:publish', ['--tag' => 'artisan-runner-config', '--force' => (bool) $this->option('force')]);

        if (! $this->hasBatchTable()) {
            $this->components->warn('Seed runs need the job batches table: run php artisan make:queue-batches-table, then php artisan migrate.');
        }

        $this->components->info('Next: php artisan migrate, set ARTISAN_RUNNER_ENABLED=true, and define the artisanRunner gate.');

        return self::SUCCESS;
    }

    private function hasBatchTable(): bool
    {
        try {
            return Schema::connection(config('queue.batching.database'))->hasTable((string) config('queue.batching.table', 'job_batches'));
        } catch (Throwable) {
            return false;
        }
    }
}
