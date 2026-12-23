<?php

declare(strict_types=1);

use Xee25\ArtisanRunner\Enums\ArtisanRunnerCommand;
use Xee25\ArtisanRunner\Events\ArtisanRunFinished;
use Xee25\ArtisanRunner\Jobs\RunQueuedArtisanCommandJob;
use Xee25\ArtisanRunner\Repositories\Contracts\ArtisanRunnerRunRepositoryInterface;
use Xee25\ArtisanRunner\Services\ArtisanRunnerQueueService;
use Xee25\ArtisanRunner\Services\ArtisanRunnerService;
use Xee25\ArtisanRunner\Services\ArtisanRunResult;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Bus\Dispatcher as BusDispatcher;
use Illuminate\Contracts\Events\Dispatcher as EventDispatcher;
use Psr\Log\LoggerInterface;

afterEach(function () {
    CarbonImmutable::setTestNow();
    Mockery::close();
});

$run = fn (array $overrides = []) => array_merge([
    'id' => 41, 'user_id' => 7, 'email' => 'dev@example.com', 'command' => 'seed', 'status' => 'running',
    'argument' => 'CogwheelColumnsSeeder', 'completed' => false, 'exit_code' => null, 'host' => 'worker-1',
    'duration_ms' => 0, 'ran_at' => '2026-11-27 10:00:00', 'output' => null, 'truncated' => false,
], $overrides);

$build = function (array $mocks = []): array {
    $mocks += [
        'runs' => Mockery::mock(ArtisanRunnerRunRepositoryInterface::class),
        'runner' => Mockery::mock(ArtisanRunnerService::class),
        'bus' => Mockery::mock(BusDispatcher::class),
        'events' => Mockery::mock(EventDispatcher::class),
        'logger' => Mockery::mock(LoggerInterface::class),
    ];

    return [new ArtisanRunnerQueueService($mocks['runs'], $mocks['runner'], $mocks['bus'], $mocks['events'], $mocks['logger']), $mocks];
};

it('saves a queued run and dispatches its job when queueing', function () use ($build) {
    CarbonImmutable::setTestNow('2026-11-27 10:00:00');
    [$service, $m] = $build();
    $m['runs']->shouldReceive('create')->once()->with([
        'user_id' => 7,
        'email' => 'dev@example.com',
        'command' => 'migrate-all',
        'status' => 'queued',
        'argument' => null,
        'completed' => false,
        'exit_code' => null,
        'host' => '',
        'duration_ms' => 0,
        'ran_at' => '2026-11-27 10:00:00',
    ])->andReturn(41);
    $m['bus']->shouldReceive('dispatch')->once()->with(Mockery::on(
        fn ($job) => $job instanceof RunQueuedArtisanCommandJob
            && $job->runId === 41
            && $job->connection === 'runner-connection'
            && $job->queue === 'runner-queue'
    ));

    expect($service->queue(ArtisanRunnerCommand::MigrateAll, null, 7, 'dev@example.com'))->toBe(41);
});

it('runs the claimed command against its row and announces the result', function () use ($build, $run) {
    [$service, $m] = $build();
    $m['runs']->shouldReceive('claim')->once()->with(41, Mockery::type('string'))->andReturn(true);
    $m['runs']->shouldReceive('find')->with(41)->andReturn($run(), $run(['status' => 'finished']));
    $m['runner']->shouldReceive('run')->once()
        ->with(ArtisanRunnerCommand::Seed, 'CogwheelColumnsSeeder', 7, null, 'dev@example.com', 41)
        ->andReturn(new ArtisanRunResult(ArtisanRunnerCommand::Seed, 'CogwheelColumnsSeeder', 0, 'done', false, 'worker-1', CarbonImmutable::now(), 10));
    $m['events']->shouldReceive('dispatch')->once()->with(Mockery::on(
        fn ($event) => $event instanceof ArtisanRunFinished && $event->userId === 7 && $event->runId === 41 && $event->status === 'finished'
    ));

    $service->runQueued(41);
});

it('runs nothing when another worker already claimed the run', function () use ($build) {
    [$service, $m] = $build();
    $m['runs']->shouldReceive('claim')->once()->andReturn(false);
    $m['runs']->shouldNotReceive('find');
    $m['runner']->shouldNotReceive('run');
    $m['events']->shouldNotReceive('dispatch');

    $service->runQueued(41);
});

it('runs nothing when the claimed run has disappeared', function () use ($build) {
    [$service, $m] = $build();
    $m['runs']->shouldReceive('claim')->once()->andReturn(true);
    $m['runs']->shouldReceive('find')->once()->andReturn(null);
    $m['runner']->shouldNotReceive('run');

    $service->runQueued(41);
});

it('still announces and rethrows when the command throws', function () use ($build, $run) {
    [$service, $m] = $build();
    $m['runs']->shouldReceive('claim')->once()->andReturn(true);
    $m['runs']->shouldReceive('find')->andReturn($run(), $run(['status' => 'finished']));
    $m['runner']->shouldReceive('run')->once()->andThrow(new RuntimeException('seeder died'));
    $m['events']->shouldReceive('dispatch')->once();

    expect(fn () => $service->runQueued(41))->toThrow(RuntimeException::class, 'seeder died');
});

it('logs instead of failing when the broadcast cannot be sent', function () use ($build, $run) {
    [$service, $m] = $build();
    $m['runs']->shouldReceive('claim')->once()->andReturn(true);
    $m['runs']->shouldReceive('find')->andReturn($run());
    $m['runner']->shouldReceive('run')->once()->andReturn(
        new ArtisanRunResult(ArtisanRunnerCommand::Seed, null, 0, '', false, 'worker-1', CarbonImmutable::now(), 1)
    );
    $m['events']->shouldReceive('dispatch')->once()->andThrow(new RuntimeException('reverb down'));
    $m['logger']->shouldReceive('warning')->once()->with('artisan_runner.broadcast_failed', ['run_id' => 41, 'message' => 'reverb down']);

    $service->runQueued(41);
});

it('closes a still-running run and announces it when the job fails', function () use ($build, $run) {
    [$service, $m] = $build();
    $m['runs']->shouldReceive('finish')->once()->with(41, ['completed' => false, 'exit_code' => null, 'output' => 'timed out'])->andReturn(true);
    $m['runs']->shouldReceive('find')->once()->andReturn($run(['status' => 'finished']));
    $m['events']->shouldReceive('dispatch')->once();

    $service->markFailed(41, 'timed out');
});

it('leaves an already finished run alone when the job fails late', function () use ($build) {
    [$service, $m] = $build();
    $m['runs']->shouldReceive('finish')->once()->andReturn(false);
    $m['events']->shouldNotReceive('dispatch');

    $service->markFailed(41, 'timed out');
});

it('finds a run for any runner user', function () use ($build, $run) {
    [$service, $m] = $build();
    $m['runs']->shouldReceive('find')->once()->with(41)->andReturn($run());

    expect($service->find(41))->toBe($run());
});

it('closes a run that expired before any worker took it', function () use ($build, $run) {
    [$service, $m] = $build();
    $m['runs']->shouldReceive('claim')->once()->with(41, Mockery::type('string'))->andReturn(true);
    $m['runs']->shouldReceive('finish')->once()->with(41, ['completed' => false, 'exit_code' => null, 'output' => 'The run expired before a queue worker started it.'])->andReturn(true);
    $m['runs']->shouldReceive('find')->once()->andReturn($run(['status' => 'finished']));
    $m['events']->shouldReceive('dispatch')->once();

    $service->expire(41);
});

it('leaves a run a worker already took to that worker', function () use ($build) {
    [$service, $m] = $build();
    $m['runs']->shouldReceive('claim')->once()->andReturn(false);
    $m['runs']->shouldNotReceive('finish');

    $service->expire(41);
});
