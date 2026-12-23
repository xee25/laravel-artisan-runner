<?php

declare(strict_types=1);

namespace Xee25\ArtisanRunner\Jobs;

use Xee25\ArtisanRunner\Jobs\Concerns\RunsOnRunnerQueue;
use Xee25\ArtisanRunner\Services\ArtisanRunnerQueueService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\MaxAttemptsExceededException;
use Throwable;

// A worker whose retry_after is shorter than the run reclaims the job; $tries = 1 and the run claim make that copy a no-op.
class RunQueuedArtisanCommandJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use RunsOnRunnerQueue;

    public function __construct(public readonly int $runId)
    {
        $this->useRunnerQueue();
    }

    public function handle(ArtisanRunnerQueueService $queue): void
    {
        $queue->runQueued($this->runId);
    }

    public function failed(?Throwable $exception): void
    {
        // The first attempt is still running when a reclaimed copy is refused; it finishes the run itself.
        if ($exception instanceof MaxAttemptsExceededException) {
            return;
        }

        app(ArtisanRunnerQueueService::class)->markFailed($this->runId, $exception?->getMessage() ?? 'The job failed.');
    }
}
