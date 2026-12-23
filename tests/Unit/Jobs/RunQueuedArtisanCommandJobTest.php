<?php

declare(strict_types=1);

use Xee25\ArtisanRunner\Events\ArtisanRunFinished;
use Xee25\ArtisanRunner\Jobs\RunQueuedArtisanCommandJob;
use Xee25\ArtisanRunner\Services\ArtisanRunnerQueueService;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Queue\MaxAttemptsExceededException;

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

it('leaves the run alone when a reclaimed copy is refused', function () {
    $queue = Mockery::mock(ArtisanRunnerQueueService::class);
    $queue->shouldNotReceive('markFailed');
    test()->instance(ArtisanRunnerQueueService::class, $queue);

    (new RunQueuedArtisanCommandJob(41))->failed(new MaxAttemptsExceededException('attempted too many times'));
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
