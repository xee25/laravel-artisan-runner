<?php

declare(strict_types=1);

use Xee25\ArtisanRunner\Exceptions\ArtisanRunnerException;
use Xee25\ArtisanRunner\Jobs\RunSeederStepJob;
use Xee25\ArtisanRunner\Services\SeederRunService;
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Queue\TimeoutExceededException;

afterEach(fn () => Mockery::close());

it('runs on the runner\'s own connection and queue, once, and fails when it times out', function () {
    $job = new RunSeederStepJob(41, 101, 'FirstSeeder');

    expect($job->connection)->toBe('runner-connection')
        ->and($job->queue)->toBe('runner-queue')
        ->and($job->tries)->toBe(1)
        ->and($job->timeout)->toBe(300)
        ->and($job->retryUntil()->getTimestamp())->toBeGreaterThan(time())
        ->and($job->failOnTimeout)->toBeTrue();
});

it('runs its step and stays successful when the seeder succeeds', function () {
    $seeders = Mockery::mock(SeederRunService::class);
    $seeders->shouldReceive('runStep')->once()->with(41, 101)->andReturn(true);
    [$job] = (new RunSeederStepJob(41, 101, 'FirstSeeder'))->withFakeQueueInteractions()->withFakeBatch();

    $job->handle($seeders);

    $job->assertNotFailed();
});

it('fails itself when the seeder fails, so the chain queues no further seeder', function () {
    $seeders = Mockery::mock(SeederRunService::class);
    $seeders->shouldReceive('runStep')->once()->andReturn(false);
    [$job] = (new RunSeederStepJob(41, 101, 'FirstSeeder'))->withFakeQueueInteractions()->withFakeBatch();

    $job->handle($seeders);

    $job->assertFailedWith(ArtisanRunnerException::class);
});

it('runs nothing once its batch was cancelled', function () {
    $seeders = Mockery::mock(SeederRunService::class);
    $seeders->shouldNotReceive('runStep');
    [$job, $batch] = (new RunSeederStepJob(41, 101, 'FirstSeeder'))->withFakeQueueInteractions()->withFakeBatch();
    $batch->cancel();

    $job->handle($seeders);

    $job->assertNotFailed();
});

it('closes the run when the job dies outside the seeder, as on a timeout', function () {
    $seeders = Mockery::mock(SeederRunService::class);
    $seeders->shouldReceive('stepCrashed')->once()->with(41, 101, 'timed out');
    test()->instance(SeederRunService::class, $seeders);

    (new RunSeederStepJob(41, 101, 'FirstSeeder'))->failed(new TimeoutExceededException('timed out'));
});

it('hands a refused job to expireStep, which closes the step only if no worker ever took it', function () {
    $seeders = Mockery::mock(SeederRunService::class);
    $seeders->shouldReceive('expireStep')->once()->with(41, 101);
    $seeders->shouldNotReceive('stepCrashed');
    test()->instance(SeederRunService::class, $seeders);

    (new RunSeederStepJob(41, 101, 'FirstSeeder'))->failed(new MaxAttemptsExceededException('attempted too many times'));
});

it('leaves a seeder failure it already recorded alone', function () {
    $seeders = Mockery::mock(SeederRunService::class);
    $seeders->shouldNotReceive('stepCrashed', 'expireStep');
    test()->instance(SeederRunService::class, $seeders);

    (new RunSeederStepJob(41, 101, 'FirstSeeder'))->failed(ArtisanRunnerException::seederFailed('FirstSeeder'));
});
