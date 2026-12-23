<?php

declare(strict_types=1);

namespace Xee25\ArtisanRunner\Jobs;

use Xee25\ArtisanRunner\Exceptions\ArtisanRunnerException;
use Xee25\ArtisanRunner\Jobs\Concerns\RunsOnRunnerQueue;
use Xee25\ArtisanRunner\Services\SeederRunService;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

// One seeder of a run, chained in its batch. A copy reclaimed by a worker's retry_after finds its step claimed and does nothing.
class RunSeederStepJob implements ShouldQueue
{
    use Batchable;
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use RunsOnRunnerQueue;

    public function __construct(public readonly int $runId, public readonly int $stepId, public readonly string $seeder)
    {
        $this->useRunnerQueue();
    }

    public function handle(SeederRunService $seeders): void
    {
        if ($this->batch()?->cancelled()) {
            return;
        }

        // Failing, not throwing, keeps the chain from queueing the next seeder.
        if (! $seeders->runStep($this->runId, $this->stepId)) {
            $this->fail(ArtisanRunnerException::seederFailed($this->seeder));
        }
    }

    public function failed(?Throwable $exception): void
    {
        // A seeder failure is already recorded by runStep.
        if ($exception instanceof ArtisanRunnerException) {
            return;
        }

        $seeders = app(SeederRunService::class);

        // A reclaimed copy finds its step already claimed and leaves it to the first attempt; an expired job finds it never started.
        if ($this->wasRefused($exception)) {
            $seeders->expireStep($this->runId, $this->stepId);

            return;
        }

        $seeders->stepCrashed($this->runId, $this->stepId, $exception?->getMessage() ?? 'The job failed.');
    }
}
