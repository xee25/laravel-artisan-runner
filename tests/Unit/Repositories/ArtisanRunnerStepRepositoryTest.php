<?php

declare(strict_types=1);

use Xee25\ArtisanRunner\Repositories\ArtisanRunnerStepRepository;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;

afterEach(function () {
    CarbonImmutable::setTestNow();
    Mockery::close();
});

$repository = function (Builder $builder): ArtisanRunnerStepRepository {
    $connection = Mockery::mock(ConnectionInterface::class);
    $connection->shouldReceive('table')->with('artisan_runner_run_steps')->andReturn($builder);
    $db = Mockery::mock(ConnectionResolverInterface::class);
    $db->shouldReceive('connection')->with(null)->andReturn($connection);

    return new ArtisanRunnerStepRepository($db);
};

it('creates one pending step per seeder in run order and returns their ids', function () use ($repository) {
    $builder = Mockery::mock(Builder::class);
    $builder->shouldReceive('insert')->once()->with([
        ['run_id' => 41, 'position' => 1, 'seeder_class' => 'Nested\\NestedSeeder', 'status' => 'pending'],
        ['run_id' => 41, 'position' => 2, 'seeder_class' => 'CogwheelColumnsSeeder', 'status' => 'pending'],
    ])->andReturn(true);
    $builder->shouldReceive('where')->once()->with('run_id', 41)->andReturnSelf();
    $builder->shouldReceive('orderBy')->once()->with('position')->andReturnSelf();
    $builder->shouldReceive('pluck')->once()->with('id')->andReturn(new Collection(['101', '102']));

    expect($repository($builder)->createForRun(41, ['Nested\\NestedSeeder', 'CogwheelColumnsSeeder']))->toBe([101, 102]);
});

it('claims only a pending step, stamping when it started', function (int $updated, bool $claimed) use ($repository) {
    CarbonImmutable::setTestNow('2026-12-22 10:00:00');
    $builder = Mockery::mock(Builder::class);
    $builder->shouldReceive('where')->once()->with('id', 101)->andReturnSelf();
    $builder->shouldReceive('where')->once()->with('status', 'pending')->andReturnSelf();
    $builder->shouldReceive('update')->once()->with(['status' => 'running', 'started_at' => '2026-12-22 10:00:00'])->andReturn($updated);

    expect($repository($builder)->claim(101))->toBe($claimed);
})->with(['pending' => [1, true], 'already taken or skipped' => [0, false]]);

it('finishes only a running step, stamping when it finished', function () use ($repository) {
    CarbonImmutable::setTestNow('2026-12-22 10:05:00');
    $builder = Mockery::mock(Builder::class);
    $builder->shouldReceive('where')->once()->with('id', 101)->andReturnSelf();
    $builder->shouldReceive('where')->once()->with('status', 'running')->andReturnSelf();
    $builder->shouldReceive('update')->once()->with(['status' => 'succeeded', 'exit_code' => 0, 'finished_at' => '2026-12-22 10:05:00'])->andReturn(1);

    expect($repository($builder)->finish(101, ['status' => 'succeeded', 'exit_code' => 0]))->toBeTrue();
});

it('skips the steps of a run that have not started', function () use ($repository) {
    $builder = Mockery::mock(Builder::class);
    $builder->shouldReceive('where')->once()->with('run_id', 41)->andReturnSelf();
    $builder->shouldReceive('where')->once()->with('status', 'pending')->andReturnSelf();
    $builder->shouldReceive('update')->once()->with(['status' => 'skipped'])->andReturn(2);

    expect($repository($builder)->skipPending(41))->toBe(2);
});

it('reads a run\'s steps in order, with explicit columns and typed values', function () use ($repository) {
    $builder = Mockery::mock(Builder::class);
    $builder->shouldReceive('select')->once()->with(['id', 'position', 'seeder_class', 'status', 'exit_code', 'duration_ms', 'output', 'truncated'])->andReturnSelf();
    $builder->shouldReceive('where')->once()->with('run_id', 41)->andReturnSelf();
    $builder->shouldReceive('orderBy')->once()->with('position')->andReturnSelf();
    $builder->shouldReceive('get')->once()->andReturn(new Collection([
        (object) ['id' => '101', 'position' => '1', 'seeder_class' => 'FirstSeeder', 'status' => 'failed', 'exit_code' => '1', 'duration_ms' => '900', 'output' => 'broke', 'truncated' => 0],
        (object) ['id' => '102', 'position' => '2', 'seeder_class' => 'SecondSeeder', 'status' => 'skipped', 'exit_code' => null, 'duration_ms' => '0', 'output' => null, 'truncated' => 0],
    ]));

    expect($repository($builder)->forRun(41))->toBe([
        ['id' => 101, 'position' => 1, 'seeder_class' => 'FirstSeeder', 'status' => 'failed', 'exit_code' => 1, 'duration_ms' => 900, 'output' => 'broke', 'truncated' => false],
        ['id' => 102, 'position' => 2, 'seeder_class' => 'SecondSeeder', 'status' => 'skipped', 'exit_code' => null, 'duration_ms' => 0, 'output' => null, 'truncated' => false],
    ]);
});
