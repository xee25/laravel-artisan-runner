<?php

declare(strict_types=1);

namespace Xee25\ArtisanRunner\Services;

use Xee25\ArtisanRunner\Enums\ArtisanRunnerCommand;
use Xee25\ArtisanRunner\Events\ArtisanRunFinished;
use Xee25\ArtisanRunner\Jobs\RunQueuedArtisanCommandJob;
use Xee25\ArtisanRunner\Repositories\Contracts\ArtisanRunnerRunRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Bus\Dispatcher as BusDispatcher;
use Illuminate\Contracts\Events\Dispatcher as EventDispatcher;
use Psr\Log\LoggerInterface;
use Throwable;

class ArtisanRunnerQueueService
{
    public function __construct(
        private readonly ArtisanRunnerRunRepositoryInterface $runs,
        private readonly ArtisanRunnerService $runner,
        private readonly BusDispatcher $bus,
        private readonly EventDispatcher $events,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function queue(ArtisanRunnerCommand $command, ?string $argument, int $userId, string $email): int
    {
        $runId = $this->runs->create([
            'user_id' => $userId,
            'email' => $email,
            'command' => $command->value,
            'status' => ArtisanRunnerRunRepositoryInterface::STATUS_QUEUED,
            'argument' => $argument,
            'completed' => false,
            'exit_code' => null,
            'host' => '',
            'duration_ms' => 0,
            'ran_at' => CarbonImmutable::now()->toDateTimeString(),
        ]);

        $this->bus->dispatch(new RunQueuedArtisanCommandJob($runId));

        return $runId;
    }

    public function runQueued(int $runId): void
    {
        if (! $this->runs->claim($runId, gethostname() ?: 'unknown')) {
            return;
        }

        $run = $this->runs->find($runId);

        if ($run === null) {
            return;
        }

        try {
            $this->runner->run(
                ArtisanRunnerCommand::from($run['command']),
                $run['argument'],
                $run['user_id'],
                null,
                $run['email'],
                $runId,
            );
        } finally {
            $this->announce($runId);
        }
    }

    // For a run whose job died outside run() (a timeout kill): close it so the page stops waiting.
    public function markFailed(int $runId, string $message): void
    {
        if ($this->runs->finish($runId, ['completed' => false, 'exit_code' => null, 'output' => $message])) {
            $this->announce($runId);
        }
    }

    // For a job that expired before a worker ran it: the claim fails if a worker already took the run.
    public function expire(int $runId): void
    {
        if ($this->runs->claim($runId, gethostname() ?: 'unknown')) {
            $this->markFailed($runId, 'The run expired before a queue worker started it.');
        }
    }

    // Any runner user may open any run: the history is a shared audit of the runner, already listed to all of them.
    /**
     * @return array{id: int, user_id: int, email: string, command: string, status: string, argument: ?string, completed: bool, exit_code: ?int, host: string, duration_ms: int, ran_at: string, output: ?string, truncated: bool}|null
     */
    public function find(int $runId): ?array
    {
        return $this->runs->find($runId);
    }

    public function announce(int $runId): void
    {
        // Reverb being down must not fail a run that already finished; the page shows it on its next load.
        try {
            $run = $this->runs->find($runId);

            if ($run !== null) {
                $this->events->dispatch(new ArtisanRunFinished($run['user_id'], $runId, $run['status']));
            }
        } catch (Throwable $exception) {
            $this->logger->warning('artisan_runner.broadcast_failed', ['run_id' => $runId, 'message' => $exception->getMessage()]);
        }
    }
}
