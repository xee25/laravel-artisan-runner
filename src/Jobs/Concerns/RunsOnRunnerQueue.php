<?php

declare(strict_types=1);

namespace Xee25\ArtisanRunner\Jobs\Concerns;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Queue\TimeoutExceededException;
use Throwable;

// The queue, timeout and expiry every runner job takes from config.
trait RunsOnRunnerQueue
{
    public int $tries = 1;

    public int $timeout = 300;

    public bool $failOnTimeout = true;

    protected function useRunnerQueue(): void
    {
        $this->onConnection(config('artisan-runner.queue.connection'));
        $this->onQueue((string) config('artisan-runner.queue.name', 'artisan-runner'));
        $this->timeout = max(1, (int) config('artisan-runner.job.timeout', 300));
    }

    // Read when the job is pushed, so a seeder chained behind long ones counts from its own turn, not from the run's start.
    public function retryUntil(): DateTimeInterface
    {
        return CarbonImmutable::now()->addMinutes(max(1, (int) config('artisan-runner.job.expire_after_minutes', 60)));
    }

    // A worker refuses a reclaimed copy, and an expired job, with this exception; a timeout extends it but is not either.
    protected function wasRefused(?Throwable $exception): bool
    {
        return $exception instanceof MaxAttemptsExceededException && ! $exception instanceof TimeoutExceededException;
    }
}
