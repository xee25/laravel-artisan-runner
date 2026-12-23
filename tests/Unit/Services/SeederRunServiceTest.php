<?php

declare(strict_types=1);

use Xee25\ArtisanRunner\Events\ArtisanRunStepFinished;
use Xee25\ArtisanRunner\Jobs\RunSeederStepJob;
use Xee25\ArtisanRunner\Repositories\Contracts\ArtisanRunnerRunRepositoryInterface;
use Xee25\ArtisanRunner\Repositories\Contracts\ArtisanRunnerStepRepositoryInterface;
use Xee25\ArtisanRunner\Services\ArtisanRunnerQueueService;
use Xee25\ArtisanRunner\Services\SeederRunService;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Batch;
use Illuminate\Bus\BatchRepository;
use Illuminate\Bus\PendingBatch;
use Illuminate\Contracts\Bus\QueueingDispatcher;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Events\Dispatcher as EventDispatcher;
use Psr\Log\LoggerInterface;

afterEach(function () {
    CarbonImmutable::setTestNow();
    Mockery::close();
});

/** Collaborators as mocks; each test sets the expectations it is about. */
$make = function (): object {
    $parts = (object) [
        'runs' => Mockery::mock(ArtisanRunnerRunRepositoryInterface::class),
        'steps' => Mockery::mock(ArtisanRunnerStepRepositoryInterface::class),
        'bus' => Mockery::mock(QueueingDispatcher::class),
        'batches' => Mockery::mock(BatchRepository::class),
        'artisan' => Mockery::mock(ConsoleKernel::class),
        'queue' => Mockery::mock(ArtisanRunnerQueueService::class),
        'events' => Mockery::mock(EventDispatcher::class),
        'logger' => Mockery::spy(LoggerInterface::class),
    ];
    $parts->runs->shouldReceive('find')->andReturn(['id' => 41, 'user_id' => 7, 'command' => 'seed', 'status' => 'running'])->byDefault();
    $parts->runs->shouldReceive('batchId')->andReturn('batch-1')->byDefault();
    $parts->events->shouldReceive('dispatch')->byDefault();
    $parts->service = new SeederRunService($parts->runs, $parts->steps, $parts->bus, $parts->batches, $parts->artisan, $parts->queue, $parts->events, $parts->logger);

    return $parts;
};

$step = fn (int $id, int $position, string $seeder, string $status, array $more = []): array => $more + [
    'id' => $id, 'position' => $position, 'seeder_class' => $seeder, 'status' => $status,
    'exit_code' => null, 'duration_ms' => 0, 'output' => null, 'truncated' => false,
];

it('creates the run and its steps, and chains one job per seeder in a batch that tolerates a reclaimed copy', function () use ($make) {
    CarbonImmutable::setTestNow('2026-12-22 10:00:00');
    $s = $make();
    $s->runs->shouldReceive('create')->once()->with(Mockery::on(fn (array $run) => $run['command'] === 'seed'
        && $run['status'] === 'queued'
        && $run['argument'] === '2 seeders'
        && $run['user_id'] === 7
        && $run['email'] === 'dev@example.com'))->andReturn(41);
    $s->steps->shouldReceive('createForRun')->once()->with(41, ['Nested\\NestedSeeder', 'CogwheelColumnsSeeder'])->andReturn([101, 102]);

    $batch = Mockery::mock(Batch::class);
    $batch->id = 'batch-1';
    $pending = Mockery::mock(PendingBatch::class);
    $pending->shouldReceive('name')->once()->with('artisan-runner #41')->andReturnSelf();
    $pending->shouldReceive('allowFailures')->once()->andReturnSelf();
    $pending->shouldReceive('onConnection')->once()->with('runner-connection')->andReturnSelf();
    $pending->shouldReceive('onQueue')->once()->with('runner-queue')->andReturnSelf();
    $pending->shouldReceive('dispatch')->once()->andReturn($batch);
    $s->bus->shouldReceive('batch')->once()->with(Mockery::on(function (array $jobs): bool {
        [$chain] = $jobs;

        return count($jobs) === 1
            && array_map(fn (RunSeederStepJob $job) => [$job->runId, $job->stepId, $job->seeder], $chain) === [[41, 101, 'Nested\\NestedSeeder'], [41, 102, 'CogwheelColumnsSeeder']];
    }))->andReturn($pending);
    $s->runs->shouldReceive('attachBatch')->once()->with(41, 'batch-1');

    expect($s->service->queue(['Nested\\NestedSeeder', 'CogwheelColumnsSeeder'], 7, 'dev@example.com'))->toBe(41);
});

it('runs one seeder and leaves the run open while seeders are still to come', function () use ($make, $step) {
    $s = $make();
    $s->steps->shouldReceive('claim')->once()->with(101)->andReturn(true);
    $s->runs->shouldReceive('claim')->once()->with(41, Mockery::type('string'))->andReturn(true);
    $s->steps->shouldReceive('forRun')->with(41)->andReturn(
        [$step(101, 1, 'FirstSeeder', 'running'), $step(102, 2, 'SecondSeeder', 'pending')],
        [$step(101, 1, 'FirstSeeder', 'succeeded'), $step(102, 2, 'SecondSeeder', 'pending')],
    );
    $s->artisan->shouldReceive('call')->once()->with('db:seed', ['--class' => 'Xee25\\ArtisanRunner\\Tests\\Fixtures\\Seeders\\FirstSeeder', '--force' => true])->andReturn(0);
    $s->artisan->shouldReceive('output')->once()->andReturn('Seeding database.');
    $s->steps->shouldReceive('finish')->once()->with(101, Mockery::on(fn (array $v) => $v['status'] === 'succeeded' && $v['exit_code'] === 0 && $v['output'] === 'Seeding database.'))->andReturn(true);
    $s->events->shouldReceive('dispatch')->once()->with(Mockery::on(fn ($e) => $e instanceof ArtisanRunStepFinished && $e->position === 1 && $e->status === 'succeeded'));
    $s->runs->shouldNotReceive('finish');

    expect($s->service->runStep(41, 101))->toBeTrue();
});

it('closes the run with every seeder\'s output once the last seeder succeeds', function () use ($make, $step) {
    $s = $make();
    $s->steps->shouldReceive('claim')->once()->with(102)->andReturn(true);
    $s->runs->shouldReceive('claim')->once()->andReturn(false);
    $done = [
        $step(101, 1, 'FirstSeeder', 'succeeded', ['exit_code' => 0, 'duration_ms' => 1000, 'output' => 'first done']),
        $step(102, 2, 'SecondSeeder', 'succeeded', ['exit_code' => 0, 'duration_ms' => 500, 'output' => 'second done']),
    ];
    $s->steps->shouldReceive('forRun')->with(41)->andReturn([$done[0], $step(102, 2, 'SecondSeeder', 'running')], $done, $done);
    $s->artisan->shouldReceive('call')->once()->andReturn(0);
    $s->artisan->shouldReceive('output')->once()->andReturn('second done');
    $s->steps->shouldReceive('finish')->once()->andReturn(true);
    $s->steps->shouldReceive('skipPending')->once()->with(41)->andReturn(0);
    $s->runs->shouldReceive('finish')->once()->with(41, [
        'completed' => true,
        'exit_code' => 0,
        'duration_ms' => 1500,
        'output' => "▸ db:seed --class=Xee25\\ArtisanRunner\\Tests\\Fixtures\\Seeders\\FirstSeeder --force".PHP_EOL.'first done'.PHP_EOL.PHP_EOL."▸ db:seed --class=Xee25\\ArtisanRunner\\Tests\\Fixtures\\Seeders\\SecondSeeder --force".PHP_EOL.'second done',
        'truncated' => false,
    ])->andReturn(true);
    $s->queue->shouldReceive('announce')->once()->with(41);

    expect($s->service->runStep(41, 102))->toBeTrue();
});

it('fails the step, skips the seeders after it and closes the run with its exit code', function () use ($make, $step) {
    $s = $make();
    $s->steps->shouldReceive('claim')->once()->andReturn(true);
    $s->runs->shouldReceive('claim')->once()->andReturn(true);
    $closed = [$step(101, 1, 'FirstSeeder', 'failed', ['exit_code' => 1, 'output' => 'broke']), $step(102, 2, 'SecondSeeder', 'skipped')];
    $s->steps->shouldReceive('forRun')->with(41)->andReturn([$step(101, 1, 'FirstSeeder', 'running'), $step(102, 2, 'SecondSeeder', 'pending')], $closed);
    $s->artisan->shouldReceive('call')->once()->andReturn(1);
    $s->artisan->shouldReceive('output')->once()->andReturn('broke');
    $s->steps->shouldReceive('finish')->once()->with(101, Mockery::on(fn (array $v) => $v['status'] === 'failed' && $v['exit_code'] === 1))->andReturn(true);
    $s->steps->shouldReceive('skipPending')->once()->with(41)->andReturn(1);
    $s->runs->shouldReceive('finish')->once()->with(41, Mockery::on(fn (array $v) => $v['completed'] === true
        && $v['exit_code'] === 1
        && str_ends_with($v['output'], "▸ db:seed --class=Xee25\\ArtisanRunner\\Tests\\Fixtures\\Seeders\\SecondSeeder --force  (skipped)")))->andReturn(true);
    $s->queue->shouldReceive('announce')->once()->with(41);

    expect($s->service->runStep(41, 101))->toBeFalse();
});

it('records a seeder that throws as not finished, with the reason', function () use ($make, $step) {
    $s = $make();
    $s->steps->shouldReceive('claim')->once()->andReturn(true);
    $s->runs->shouldReceive('claim')->once()->andReturn(true);
    $closed = [$step(101, 1, 'FirstSeeder', 'failed', ['output' => 'partial'.PHP_EOL.'table missing'])];
    $s->steps->shouldReceive('forRun')->with(41)->andReturn([$step(101, 1, 'FirstSeeder', 'running')], $closed);
    $s->artisan->shouldReceive('call')->once()->andThrow(new RuntimeException('table missing'));
    $s->artisan->shouldReceive('output')->once()->andReturn('partial');
    $s->steps->shouldReceive('finish')->once()->with(101, Mockery::on(fn (array $v) => $v['status'] === 'failed' && $v['exit_code'] === null && $v['output'] === 'partial'.PHP_EOL.'table missing'))->andReturn(true);
    $s->steps->shouldReceive('skipPending')->once()->andReturn(0);
    $s->runs->shouldReceive('finish')->once()->with(41, Mockery::on(fn (array $v) => $v['completed'] === false && $v['exit_code'] === null))->andReturn(true);
    $s->queue->shouldReceive('announce')->once();

    expect($s->service->runStep(41, 101))->toBeFalse();
});

it('runs nothing for a reclaimed copy of a job whose step is already taken', function () use ($make) {
    $s = $make();
    $s->steps->shouldReceive('claim')->once()->with(101)->andReturn(false);
    $s->artisan->shouldNotReceive('call');
    $s->runs->shouldNotReceive('claim', 'finish');

    expect($s->service->runStep(41, 101))->toBeTrue();
});

it('fails a step whose job died, and closes the run once', function () use ($make, $step) {
    $s = $make();
    $s->steps->shouldReceive('finish')->once()->with(101, ['status' => 'failed', 'exit_code' => null, 'output' => 'Job timed out.'])->andReturn(true);
    $s->steps->shouldReceive('skipPending')->once()->andReturn(1);
    $s->steps->shouldReceive('forRun')->andReturn([$step(101, 1, 'FirstSeeder', 'failed', ['output' => 'Job timed out.']), $step(102, 2, 'SecondSeeder', 'skipped')]);
    $s->runs->shouldReceive('finish')->once()->andReturn(false);
    $s->queue->shouldNotReceive('announce');

    $s->service->stepCrashed(41, 101, 'Job timed out.');
});

it('stops a run between seeders: cancels the batch, skips the rest and closes it with who stopped it', function () use ($make, $step) {
    $s = $make();
    $batch = Mockery::mock(Batch::class);
    $batch->shouldReceive('cancel')->once();
    $s->batches->shouldReceive('find')->once()->with('batch-1')->andReturn($batch);
    $s->steps->shouldReceive('skipPending')->twice()->with(41)->andReturn(1, 0);
    $s->runs->shouldReceive('claim')->once()->andReturn(false);
    $s->steps->shouldReceive('forRun')->andReturn([$step(101, 1, 'FirstSeeder', 'succeeded', ['exit_code' => 0, 'output' => 'ok']), $step(102, 2, 'SecondSeeder', 'skipped')]);
    $s->runs->shouldReceive('finish')->once()->with(41, Mockery::on(fn (array $v) => $v['completed'] === false && str_ends_with($v['output'], 'Stopped by lead@example.com.')))->andReturn(true);
    $s->queue->shouldReceive('announce')->once()->with(41);

    expect($s->service->cancel(41, 'lead@example.com'))->toBeTrue();
});

it('leaves the run to the seeder still running when stopped mid-seeder', function () use ($make, $step) {
    $s = $make();
    $batch = Mockery::mock(Batch::class);
    $batch->shouldReceive('cancel')->once();
    $s->batches->shouldReceive('find')->andReturn($batch);
    $s->steps->shouldReceive('skipPending')->once()->andReturn(1);
    $s->runs->shouldReceive('claim')->once()->andReturn(false);
    $s->steps->shouldReceive('forRun')->andReturn([$step(101, 1, 'FirstSeeder', 'running'), $step(102, 2, 'SecondSeeder', 'skipped')]);
    $s->runs->shouldNotReceive('finish');

    expect($s->service->cancel(41, 'lead@example.com'))->toBeTrue();
});

it('refuses to stop a run that is missing, finished, or not a seed run', function (?array $run) use ($make) {
    $s = $make();
    $s->runs->shouldReceive('find')->with(41)->andReturn($run);
    $s->steps->shouldNotReceive('skipPending');

    expect($s->service->cancel(41, 'lead@example.com'))->toBeFalse();
})->with([
    'missing' => [null],
    'finished' => [['id' => 41, 'user_id' => 7, 'command' => 'seed', 'status' => 'finished']],
    'not a seed run' => [['id' => 41, 'user_id' => 7, 'command' => 'migrate-all', 'status' => 'running']],
]);

it('lists a run\'s steps without their output', function () use ($make, $step) {
    $s = $make();
    $s->steps->shouldReceive('forRun')->once()->with(41)->andReturn([$step(101, 1, 'FirstSeeder', 'succeeded', ['exit_code' => 0, 'duration_ms' => 900, 'output' => 'long output'])]);

    expect($s->service->steps(41))->toBe([['position' => 1, 'seeder_class' => 'FirstSeeder', 'status' => 'succeeded', 'exit_code' => 0, 'duration_ms' => 900]]);
});

it('lists no steps, rather than failing the page, when the steps table cannot be read', function () use ($make) {
    $s = $make();
    $s->steps->shouldReceive('forRun')->once()->andThrow(new RuntimeException('no such table'));

    expect($s->service->steps(41))->toBe([]);
    $s->logger->shouldHaveReceived('error')->with('artisan_runner.steps_unavailable', Mockery::type('array'));
});

it('closes a run stopped mid-seeder as not finished once that seeder succeeds', function () use ($make, $step) {
    $s = $make();
    $s->steps->shouldReceive('claim')->once()->with(102)->andReturn(true);
    $s->runs->shouldReceive('claim')->once()->andReturn(false);
    $stopped = [
        $step(101, 1, 'FirstSeeder', 'succeeded', ['exit_code' => 0, 'output' => 'one']),
        $step(102, 2, 'SecondSeeder', 'succeeded', ['exit_code' => 0, 'output' => 'two']),
        $step(103, 3, 'ThirdSeeder', 'skipped'),
    ];
    $s->steps->shouldReceive('forRun')->with(41)->andReturn([$stopped[0], $step(102, 2, 'SecondSeeder', 'running'), $stopped[2]], $stopped, $stopped);
    $s->artisan->shouldReceive('call')->once()->andReturn(0);
    $s->artisan->shouldReceive('output')->once()->andReturn('two');
    $s->steps->shouldReceive('finish')->once()->andReturn(true);
    $s->steps->shouldReceive('skipPending')->once()->andReturn(0);
    $s->runs->shouldReceive('finish')->once()->with(41, Mockery::on(fn (array $v) => $v['completed'] === false
        && $v['exit_code'] === null
        && str_ends_with($v['output'], 'Stopped before the remaining seeders ran.')))->andReturn(true);
    $s->queue->shouldReceive('announce')->once();

    expect($s->service->runStep(41, 102))->toBeTrue();
});

it('still records the seeder when Reverb cannot be reached', function () use ($make, $step) {
    $s = $make();
    $s->steps->shouldReceive('claim')->once()->andReturn(true);
    $s->runs->shouldReceive('claim')->once()->andReturn(true);
    $s->steps->shouldReceive('forRun')->andReturn([$step(101, 1, 'FirstSeeder', 'running'), $step(102, 2, 'SecondSeeder', 'pending')]);
    $s->artisan->shouldReceive('call')->once()->andReturn(0);
    $s->artisan->shouldReceive('output')->once()->andReturn('done');
    $s->steps->shouldReceive('finish')->once()->andReturn(true);
    $s->events->shouldReceive('dispatch')->once()->andThrow(new RuntimeException('Reverb unreachable'));

    expect($s->service->runStep(41, 101))->toBeTrue();
    $s->logger->shouldHaveReceived('warning')->with('artisan_runner.broadcast_failed', ['run_id' => 41, 'message' => 'Reverb unreachable']);
});

it('names a single seeder run in the singular', function () use ($make) {
    $s = $make();
    $s->runs->shouldReceive('create')->once()->with(Mockery::on(fn (array $run) => $run['argument'] === '1 seeder'))->andReturn(41);
    $s->steps->shouldReceive('createForRun')->once()->andReturn([101]);
    $batch = Mockery::mock(Batch::class);
    $batch->id = 'batch-1';
    $pending = Mockery::mock(PendingBatch::class);
    $pending->shouldReceive('name', 'allowFailures', 'onConnection', 'onQueue')->andReturnSelf();
    $pending->shouldReceive('dispatch')->andReturn($batch);
    $s->bus->shouldReceive('batch')->andReturn($pending);
    $s->runs->shouldReceive('attachBatch')->once();

    $s->service->queue(['CogwheelColumnsSeeder'], 7, 'dev@example.com');
});

it('closes the run and skips its steps when the seeders cannot be queued', function () use ($make) {
    $s = $make();
    $s->runs->shouldReceive('create')->once()->andReturn(41);
    $s->steps->shouldReceive('createForRun')->once()->andReturn([101, 102]);
    $pending = Mockery::mock(PendingBatch::class);
    $pending->shouldReceive('name', 'allowFailures', 'onConnection', 'onQueue')->andReturnSelf();
    $pending->shouldReceive('dispatch')->once()->andThrow(new RuntimeException('Redis is down'));
    $s->bus->shouldReceive('batch')->once()->andReturn($pending);
    $s->runs->shouldNotReceive('attachBatch');
    $s->steps->shouldReceive('skipPending')->once()->with(41)->andReturn(2);
    $s->runs->shouldReceive('claim')->once()->with(41, Mockery::type('string'))->andReturn(true);
    $s->runs->shouldReceive('finish')->once()->with(41, ['completed' => false, 'exit_code' => null, 'output' => 'The seeders could not be queued: Redis is down'])->andReturn(true);

    expect($s->service->queue(['FirstSeeder', 'SecondSeeder'], 7, 'dev@example.com'))->toBe(41);
    $s->logger->shouldHaveReceived('error')->with('artisan_runner.seed_queue_failed', ['run_id' => 41, 'message' => 'The seeders could not be queued: Redis is down']);
});

it('keeps a queued run going when its batch id cannot be stored', function () use ($make) {
    $s = $make();
    $s->runs->shouldReceive('create')->once()->andReturn(41);
    $s->steps->shouldReceive('createForRun')->once()->andReturn([101]);
    $batch = Mockery::mock(Batch::class);
    $batch->id = 'batch-1';
    $pending = Mockery::mock(PendingBatch::class);
    $pending->shouldReceive('name', 'allowFailures', 'onConnection', 'onQueue')->andReturnSelf();
    $pending->shouldReceive('dispatch')->once()->andReturn($batch);
    $s->bus->shouldReceive('batch')->once()->andReturn($pending);
    $s->runs->shouldReceive('attachBatch')->once()->andThrow(new RuntimeException('Lost connection'));
    $s->runs->shouldNotReceive('finish');
    $s->steps->shouldNotReceive('skipPending');

    expect($s->service->queue(['FirstSeeder'], 7, 'dev@example.com'))->toBe(41);
    $s->logger->shouldHaveReceived('warning')->with('artisan_runner.batch_not_attached', ['run_id' => 41, 'batch_id' => 'batch-1', 'message' => 'Lost connection']);
});

it('closes a seeder, and its run, that expired before any worker took it', function () use ($make, $step) {
    $s = $make();
    $s->steps->shouldReceive('claim')->once()->with(102)->andReturn(true);
    $s->runs->shouldReceive('claim')->once()->andReturn(false);
    $s->steps->shouldReceive('finish')->once()->with(102, ['status' => 'failed', 'exit_code' => null, 'output' => 'The seeder expired before a queue worker started it.'])->andReturn(true);
    $s->steps->shouldReceive('skipPending')->once()->andReturn(0);
    $s->steps->shouldReceive('forRun')->andReturn([$step(101, 1, 'FirstSeeder', 'succeeded', ['exit_code' => 0, 'output' => 'ok']), $step(102, 2, 'SecondSeeder', 'failed', ['output' => 'The seeder expired before a queue worker started it.'])]);
    $s->runs->shouldReceive('finish')->once()->with(41, Mockery::on(fn (array $v) => $v['completed'] === false && $v['exit_code'] === null))->andReturn(true);
    $s->queue->shouldReceive('announce')->once()->with(41);

    $s->service->expireStep(41, 102);
});

it('leaves a seeder a worker already took to that worker', function () use ($make) {
    $s = $make();
    $s->steps->shouldReceive('claim')->once()->with(102)->andReturn(false);
    $s->steps->shouldNotReceive('finish');
    $s->runs->shouldNotReceive('finish');

    $s->service->expireStep(41, 102);
});
