<?php

declare(strict_types=1);

use Xee25\ArtisanRunner\Events\ArtisanRunFinished;
use Xee25\ArtisanRunner\Jobs\RunQueuedArtisanCommandJob;
use Xee25\ArtisanRunner\Services\ArtisanRunnerQueueService;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Queue\MaxAttemptsExceededException;
use Carbon\CarbonImmutable;
use Illuminate\Queue\TimeoutExceededException;

afterEach(fn () => Mockery::close());

it('goes to the configured queue and connection, once, with the configured timeout and an expiry', function () {
    $job = new RunQueuedArtisanCommandJob(41);

    expect($job->connection)->toBe('runner-connection')
        ->and($job->queue)->toBe('runner-queue')
        ->and($job->tries)->toBe(1)
        ->and($job->timeout)->toBe(300)
        ->and($job->retryUntil()->getTimestamp())->toBeGreaterThan(time())
        ->and($job->failOnTimeout)->toBeTrue();
});

it('runs its queued run when handled', function () {
    $queue = Mockery::mock(ArtisanRunnerQueueService::class);
    $queue->shouldReceive('runQueued')->once()->with(41);

    (new RunQueuedArtisanCommandJob(41))->handle($queue);
});

it('closes the run when the job fails for a real reason', function () {
    $queue = Mockery::mock(ArtisanRunnerQueueService::class);
    $queue->shouldReceive('markFailed')->once()->with(41, 'timed out');
    test()->instance(ArtisanRunnerQueueService::class, $queue);

    (new RunQueuedArtisanCommandJob(41))->failed(new RuntimeException('timed out'));
});

it('hands a refused job to expire, which closes the run only if no worker ever took it', function () {
    $queue = Mockery::mock(ArtisanRunnerQueueService::class);
    $queue->shouldReceive('expire')->once()->with(41);
    $queue->shouldNotReceive('markFailed');
    test()->instance(ArtisanRunnerQueueService::class, $queue);

    (new RunQueuedArtisanCommandJob(41))->failed(new MaxAttemptsExceededException('attempted too many times'));
});

it('closes the run when the job times out, though a timeout extends the refusal exception', function () {
    $queue = Mockery::mock(ArtisanRunnerQueueService::class);
    $queue->shouldReceive('markFailed')->once()->with(41, 'timed out');
    $queue->shouldNotReceive('expire');
    test()->instance(ArtisanRunnerQueueService::class, $queue);

    (new RunQueuedArtisanCommandJob(41))->failed(new TimeoutExceededException('timed out'));
});

it('works out its expiry when it is pushed, not when it was built', function () {
    CarbonImmutable::setTestNow('2026-12-23 10:00:00');
    $job = new RunQueuedArtisanCommandJob(41);
    CarbonImmutable::setTestNow('2026-12-23 12:00:00');

    expect($job->retryUntil()->format('Y-m-d H:i'))->toBe('2026-12-23 13:00');
    CarbonImmutable::setTestNow();
});

it('closes the run with a generic message when the failure has no exception', function () {
    $queue = Mockery::mock(ArtisanRunnerQueueService::class);
    $queue->shouldReceive('markFailed')->once()->with(41, 'The job failed.');
    test()->instance(ArtisanRunnerQueueService::class, $queue);

    (new RunQueuedArtisanCommandJob(41))->failed(null);
});

it('broadcasts only the id and status on the user private channel', function () {
    $event = new ArtisanRunFinished(7, 41, 'finished');

    expect($event->broadcastOn())->toBeInstanceOf(PrivateChannel::class)
        ->and($event->broadcastOn()->name)->toBe('private-artisan-runner.7')
        ->and($event->broadcastAs())->toBe('run.finished')
        ->and($event->broadcastWith())->toBe(['id' => 41, 'status' => 'finished']);
});
