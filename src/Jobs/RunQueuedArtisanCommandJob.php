<?php

declare(strict_types=1);

namespace Xee25\ArtisanRunner\Jobs;

use Xee25\ArtisanRunner\Jobs\Concerns\RunsOnRunnerQueue;
use Xee25\ArtisanRunner\Services\ArtisanRunnerQueueService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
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
        $queue = app(ArtisanRunnerQueueService::class);

        // A reclaimed copy finds its run already claimed and leaves it to the first attempt; an expired job finds it never started.
        if ($this->wasRefused($exception)) {
            $queue->expire($this->runId);

            return;
        }

        $queue->markFailed($this->runId, $exception?->getMessage() ?? 'The job failed.');
    }
}
