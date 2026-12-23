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
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Queue\TimeoutExceededException;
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
        // A reclaimed copy is refused while the first attempt still runs; that attempt closes its own step. A timeout extends the same exception, and is not one.
        $reclaimedCopy = $exception instanceof MaxAttemptsExceededException && ! $exception instanceof TimeoutExceededException;

        if ($reclaimedCopy || $exception instanceof ArtisanRunnerException) {
            return;
        }

        app(SeederRunService::class)->stepCrashed($this->runId, $this->stepId, $exception?->getMessage() ?? 'The job failed.');
    }
}
