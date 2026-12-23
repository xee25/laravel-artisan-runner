<?php

declare(strict_types=1);

use Xee25\ArtisanRunner\Repositories\ArtisanRunnerRunRepository;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Query\Builder;

afterEach(fn () => Mockery::close());

$repository = function (Builder $builder): ArtisanRunnerRunRepository {
    $connection = Mockery::mock(ConnectionInterface::class);
    $connection->shouldReceive('table')->with('artisan_runner_runs')->andReturn($builder);
    $db = Mockery::mock(ConnectionResolverInterface::class);
    $db->shouldReceive('connection')->with(null)->andReturn($connection);

    return new ArtisanRunnerRunRepository($db);
};

$columns = ['id', 'user_id', 'email', 'command', 'status', 'argument', 'completed', 'exit_code', 'host', 'duration_ms', 'ran_at'];

$dbRow = fn (array $overrides = []) => (object) array_merge([
    'id' => '5', 'user_id' => '7', 'email' => 'dev@example.com', 'command' => 'seed', 'status' => 'finished',
    'argument' => 'CogwheelColumnsSeeder', 'completed' => 1, 'exit_code' => '0', 'host' => 'web-1',
    'duration_ms' => '1580', 'ran_at' => '2026-11-27 10:00:00',
], $overrides);

$typedRow = [
    'id' => 5, 'user_id' => 7, 'email' => 'dev@example.com', 'command' => 'seed', 'status' => 'finished',
    'argument' => 'CogwheelColumnsSeeder', 'completed' => true, 'exit_code' => 0, 'host' => 'web-1',
    'duration_ms' => 1580, 'ran_at' => '2026-11-27 10:00:00',
];

it('inserts the run into the history table when recording', function () use ($repository) {
    $run = ['user_id' => 7, 'command' => 'migrate-status'];
    $builder = Mockery::mock(Builder::class);
    $builder->shouldReceive('insert')->once()->with($run)->andReturn(true);

    $repository($builder)->record($run);
});

it('returns the new id when creating a queued run', function () use ($repository) {
    $builder = Mockery::mock(Builder::class);
    $builder->shouldReceive('insertGetId')->once()->with(['status' => 'queued'])->andReturn('12');

    expect($repository($builder)->create(['status' => 'queued']))->toBe(12);
});

it('claims a run only while it is still queued', function (int $updated, bool $claimed) use ($repository) {
    $builder = Mockery::mock(Builder::class);
    $builder->shouldReceive('where')->once()->with('id', 5)->andReturnSelf();
    $builder->shouldReceive('where')->once()->with('status', 'queued')->andReturnSelf();
    $builder->shouldReceive('update')->once()->with(['status' => 'running', 'host' => 'worker-1'])->andReturn($updated);

    expect($repository($builder)->claim(5, 'worker-1'))->toBe($claimed);
})->with([
    'still queued' => [1, true],
    'already taken' => [0, false],
]);

it('finishes a run only while it is running', function (int $updated, bool $finished) use ($repository) {
    $builder = Mockery::mock(Builder::class);
    $builder->shouldReceive('where')->once()->with('id', 5)->andReturnSelf();
    $builder->shouldReceive('where')->once()->with('status', 'running')->andReturnSelf();
    $builder->shouldReceive('update')->once()->with(['status' => 'finished', 'exit_code' => 0])->andReturn($updated);

    expect($repository($builder)->finish(5, ['exit_code' => 0]))->toBe($finished);
})->with([
    'running' => [1, true],
    'already finished' => [0, false],
]);

it('reads one run with its output when finding it', function () use ($repository, $columns, $dbRow, $typedRow) {
    $builder = Mockery::mock(Builder::class);
    $builder->shouldReceive('select')->once()->with([...$columns, 'output', 'truncated'])->andReturnSelf();
    $builder->shouldReceive('where')->once()->with('id', 5)->andReturnSelf();
    $builder->shouldReceive('first')->once()->andReturn($dbRow(['output' => 'done', 'truncated' => 0]));

    expect($repository($builder)->find(5))->toBe($typedRow + ['output' => 'done', 'truncated' => false]);
});


it('returns null when finding a run that does not exist', function () use ($repository) {
    $builder = Mockery::mock(Builder::class);
    $builder->shouldReceive('select', 'where')->andReturnSelf();
    $builder->shouldReceive('first')->once()->andReturn(null);

    expect($repository($builder)->find(404))->toBeNull();
});

it('reads the newest runs with explicit columns and typed values when listing', function () use ($repository, $columns, $dbRow, $typedRow) {
    $builder = Mockery::mock(Builder::class);
    $builder->shouldReceive('select')->once()->with($columns)->andReturnSelf();
    $builder->shouldReceive('orderByDesc')->once()->with('ran_at')->andReturnSelf();
    $builder->shouldReceive('orderByDesc')->once()->with('id')->andReturnSelf();
    $builder->shouldReceive('limit')->once()->with(50)->andReturnSelf();
    $builder->shouldReceive('get')->once()->andReturn(collect([
        $dbRow(),
        $dbRow(['id' => '4', 'argument' => null, 'completed' => 0, 'exit_code' => null, 'status' => 'queued']),
    ]));

    expect($repository($builder)->latest(50))->toBe([
        $typedRow,
        array_merge($typedRow, ['id' => 4, 'argument' => null, 'completed' => false, 'exit_code' => null, 'status' => 'queued']),
    ]);
});

it('returns an empty list when no command has been run', function () use ($repository) {
    $builder = Mockery::mock(Builder::class);
    $builder->shouldReceive('select', 'orderByDesc', 'limit')->andReturnSelf();
    $builder->shouldReceive('get')->once()->andReturn(collect());

    expect($repository($builder)->latest(50))->toBe([]);
});

it('stores the batch a seed run was dispatched in', function () use ($repository) {
    $builder = Mockery::mock(Builder::class);
    $builder->shouldReceive('where')->once()->with('id', 5)->andReturnSelf();
    $builder->shouldReceive('update')->once()->with(['batch_id' => 'b-1'])->andReturn(1);

    $repository($builder)->attachBatch(5, 'b-1');
});

it('reads the batch of a seed run on its own', function (?string $stored, ?string $expected) use ($repository) {
    $builder = Mockery::mock(Builder::class);
    $builder->shouldReceive('where')->once()->with('id', 5)->andReturnSelf();
    $builder->shouldReceive('value')->once()->with('batch_id')->andReturn($stored);

    expect($repository($builder)->batchId(5))->toBe($expected);
})->with(['dispatched in a batch' => ['b-1', 'b-1'], 'no batch' => [null, null]]);
