<?php

declare(strict_types=1);

namespace Xee25\ArtisanRunner\Services;

use Xee25\ArtisanRunner\Enums\ArtisanRunnerCommand;
use Xee25\ArtisanRunner\Events\ArtisanRunStepFinished;
use Xee25\ArtisanRunner\Jobs\RunSeederStepJob;
use Xee25\ArtisanRunner\Repositories\Contracts\ArtisanRunnerRunRepositoryInterface as Runs;
use Xee25\ArtisanRunner\Repositories\Contracts\ArtisanRunnerStepRepositoryInterface as Steps;
use Carbon\CarbonImmutable;
use Illuminate\Bus\BatchRepository;
use Illuminate\Contracts\Bus\QueueingDispatcher;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Events\Dispatcher as EventDispatcher;
use Illuminate\Support\Str;
use Psr\Log\LoggerInterface;
use Throwable;

// One run row, one step row per seeder, one chained job per step; the failing or last step closes the run.
class SeederRunService
{
    public function __construct(
        private readonly Runs $runs,
        private readonly Steps $steps,
        private readonly QueueingDispatcher $bus,
        private readonly BatchRepository $batches,
        private readonly ConsoleKernel $artisan,
        private readonly ArtisanRunnerQueueService $queue,
        private readonly EventDispatcher $events,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** @param list<string> $seeders in run order */
    public function queue(array $seeders, int $userId, string $email): int
    {
        $runId = $this->runs->create([
            'user_id' => $userId,
            'email' => $email,
            'command' => ArtisanRunnerCommand::Seed->value,
            'status' => Runs::STATUS_QUEUED,
            // The history shows only how many; the run's own page lists them from its steps.
            'argument' => count($seeders).' '.Str::plural('seeder', count($seeders)),
            'completed' => false,
            'exit_code' => null,
            'host' => '',
            'duration_ms' => 0,
            'ran_at' => CarbonImmutable::now()->toDateTimeString(),
        ]);

        $jobs = array_map(fn (int $stepId, string $seeder) => new RunSeederStepJob($runId, $stepId, $seeder), $this->steps->createForRun($runId, $seeders), $seeders);

        // allowFailures: a reclaimed copy's refusal counts as a failure and must not cancel the run; a real failure stops the chain itself.
        try {
            $batch = $this->bus->batch([$jobs])
                ->name('artisan-runner #'.$runId)
                ->allowFailures()
                ->onConnection((string) (config('artisan-runner.queue.connection') ?? config('queue.default')))
                ->onQueue((string) config('artisan-runner.queue.name', 'artisan-runner'))
                ->dispatch();
        } catch (Throwable $exception) {
            $this->abandon($runId, 'The seeders could not be queued: '.$exception->getMessage());

            return $runId;
        }

        // Stop still works without the batch id: it skips the steps, and a skipped step's job runs nothing.
        try {
            $this->runs->attachBatch($runId, $batch->id);
        } catch (Throwable $exception) {
            $this->logger->warning('artisan_runner.batch_not_attached', ['run_id' => $runId, 'batch_id' => $batch->id, 'message' => $exception->getMessage()]);
        }

        return $runId;
    }

    // False when the seeder failed, so its job fails and the chain stops.
    public function runStep(int $runId, int $stepId): bool
    {
        if (! $this->steps->claim($stepId)) {
            return true;
        }

        $this->runs->claim($runId, gethostname() ?: 'unknown');
        $step = $this->step($runId, $stepId);
        [$name, $parameters] = ArtisanRunnerCommand::Seed->invocations($step['seeder_class'])[0];
        $began = hrtime(true);
        $exit = null;

        try {
            $exit = $this->artisan->call($name, $parameters);
            $output = $this->artisan->output();
        } catch (Throwable $exception) {
            $output = $this->artisan->output().PHP_EOL.$exception->getMessage();
        }

        $succeeded = $exit === 0;
        $this->steps->finish($stepId, [
            'status' => $succeeded ? Steps::STATUS_SUCCEEDED : Steps::STATUS_FAILED,
            'exit_code' => $exit,
            'duration_ms' => (int) ((hrtime(true) - $began) / 1_000_000),
            'output' => mb_substr($output, 0, ArtisanRunnerService::MAX_OUTPUT_CHARS),
            'truncated' => mb_strlen($output) > ArtisanRunnerService::MAX_OUTPUT_CHARS,
        ]);
        $this->announceStep($runId, $step['position'], $succeeded ? Steps::STATUS_SUCCEEDED : Steps::STATUS_FAILED);

        if (! $succeeded || ! $this->hasPendingSteps($runId)) {
            $this->close($runId);
        }

        return $succeeded;
    }

    // For a step whose job died outside runStep (a timeout kill): fail it and close the run.
    public function stepCrashed(int $runId, int $stepId, string $message): void
    {
        $this->steps->finish($stepId, ['status' => Steps::STATUS_FAILED, 'exit_code' => null, 'output' => $message]);
        $this->close($runId);
    }

    // For a seeder whose job expired before a worker ran it: the claim fails if a worker already took the step.
    public function expireStep(int $runId, int $stepId): void
    {
        if ($this->steps->claim($stepId)) {
            $this->runs->claim($runId, gethostname() ?: 'unknown');
            $this->stepCrashed($runId, $stepId, 'The seeder expired before a queue worker started it.');
        }
    }

    // Skips the seeders that have not started; one already running finishes, then closes the run.
    public function cancel(int $runId, string $email): bool
    {
        $run = $this->runs->find($runId);

        if ($run === null || $run['command'] !== ArtisanRunnerCommand::Seed->value || $run['status'] === Runs::STATUS_FINISHED) {
            return false;
        }

        $batchId = $this->runs->batchId($runId);

        if ($batchId !== null) {
            $this->batches->find($batchId)?->cancel();
        }

        $this->steps->skipPending($runId);
        $this->runs->claim($runId, gethostname() ?: 'unknown');

        if (! in_array(Steps::STATUS_RUNNING, array_column($this->steps->forRun($runId), 'status'), true)) {
            $this->close($runId, "Stopped by {$email}.");
        }

        return true;
    }

    /**
     * @return list<array{position: int, seeder_class: string, status: string, exit_code: ?int, duration_ms: int}>
     */
    public function steps(int $runId): array
    {
        // The page must still open (and run the migration that creates the table) when the steps cannot be read.
        try {
            $steps = $this->steps->forRun($runId);
        } catch (Throwable $exception) {
            $this->logger->error('artisan_runner.steps_unavailable', ['run_id' => $runId, 'message' => $exception->getMessage()]);

            return [];
        }

        return array_map(fn (array $step): array => [
            'position' => $step['position'],
            'seeder_class' => $step['seeder_class'],
            'status' => $step['status'],
            'exit_code' => $step['exit_code'],
            'duration_ms' => $step['duration_ms'],
        ], $steps);
    }

    private function close(int $runId, ?string $note = null): void
    {
        $this->steps->skipPending($runId);
        $steps = $this->steps->forRun($runId);
        $failed = array_values(array_filter($steps, fn (array $step) => $step['status'] === Steps::STATUS_FAILED))[0] ?? null;

        // Skipped seeders with none failed means the run was stopped, even when the seeder running then finished.
        if ($failed === null && in_array(Steps::STATUS_SKIPPED, array_column($steps, 'status'), true)) {
            $note ??= 'Stopped before the remaining seeders ran.';
        }

        $completed = $note === null && ($failed === null || $failed['exit_code'] !== null);
        $output = $this->combinedOutput($steps).($note === null ? '' : PHP_EOL.PHP_EOL.$note);

        $closed = $this->runs->finish($runId, [
            'completed' => $completed,
            'exit_code' => $completed ? ($failed['exit_code'] ?? 0) : null,
            'duration_ms' => array_sum(array_column($steps, 'duration_ms')),
            'output' => mb_substr($output, 0, ArtisanRunnerService::MAX_OUTPUT_CHARS),
            'truncated' => mb_strlen($output) > ArtisanRunnerService::MAX_OUTPUT_CHARS,
        ]);

        if ($closed) {
            $this->logger->info('artisan_runner.executed', ['run_id' => $runId, 'command' => ArtisanRunnerCommand::Seed->value, 'steps' => array_column($steps, 'status', 'seeder_class')]);
            $this->queue->announce($runId);
        }
    }

    // A run whose jobs were never queued: nothing will claim it, so it is closed here.
    private function abandon(int $runId, string $reason): void
    {
        $this->logger->error('artisan_runner.seed_queue_failed', ['run_id' => $runId, 'message' => $reason]);
        $this->steps->skipPending($runId);
        $this->runs->claim($runId, gethostname() ?: 'unknown');
        $this->runs->finish($runId, ['completed' => false, 'exit_code' => null, 'output' => $reason]);
    }

    /** @param list<array{seeder_class: string, status: string, output: ?string}> $steps */
    private function combinedOutput(array $steps): string
    {
        $sections = array_map(function (array $step): string {
            [$name, $parameters] = ArtisanRunnerCommand::Seed->invocations($step['seeder_class'])[0];
            $heading = '▸ '.$name.' --class='.$parameters['--class'].' --force';

            return $step['status'] === Steps::STATUS_SKIPPED ? $heading.'  (skipped)' : $heading.PHP_EOL.rtrim((string) $step['output']);
        }, $steps);

        return implode(PHP_EOL.PHP_EOL, $sections);
    }

    private function hasPendingSteps(int $runId): bool
    {
        return in_array(Steps::STATUS_PENDING, array_column($this->steps->forRun($runId), 'status'), true);
    }

    /** @return array{id: int, position: int, seeder_class: string} */
    private function step(int $runId, int $stepId): array
    {
        return array_values(array_filter($this->steps->forRun($runId), fn (array $step) => $step['id'] === $stepId))[0];
    }

    private function announceStep(int $runId, int $position, string $status): void
    {
        // Reverb being down must not fail a seeder that already ran.
        try {
            $run = $this->runs->find($runId);

            if ($run !== null) {
                $this->events->dispatch(new ArtisanRunStepFinished($run['user_id'], $runId, $position, $status));
            }
        } catch (Throwable $exception) {
            $this->logger->warning('artisan_runner.broadcast_failed', ['run_id' => $runId, 'message' => $exception->getMessage()]);
        }
    }
}
