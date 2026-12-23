<?php

declare(strict_types=1);

namespace Xee25\ArtisanRunner\Jobs\Concerns;

use Carbon\CarbonImmutable;
use DateTimeInterface;

// The queue, timeout and expiry every runner job takes from config.
trait RunsOnRunnerQueue
{
    public int $tries = 1;

    public int $timeout = 300;

    public bool $failOnTimeout = true;

    private ?DateTimeInterface $expiresAt = null;

    protected function useRunnerQueue(): void
    {
        $this->onConnection(config('artisan-runner.queue.connection'));
        $this->onQueue((string) config('artisan-runner.queue.name', 'artisan-runner'));
        $this->timeout = max(1, (int) config('artisan-runner.job.timeout', 300));
        $this->expiresAt = CarbonImmutable::now()->addMinutes(max(1, (int) config('artisan-runner.job.expire_after_minutes', 60)));
    }

    public function retryUntil(): DateTimeInterface
    {
        return $this->expiresAt ?? CarbonImmutable::now()->addHour();
    }
}
