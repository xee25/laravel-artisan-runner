<?php

declare(strict_types=1);

use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Xee25\ArtisanRunner\ArtisanRunnerServiceProvider;
use Xee25\ArtisanRunner\Repositories\Contracts\ArtisanRunnerRunRepositoryInterface;
use Xee25\ArtisanRunner\Repositories\Contracts\ArtisanRunnerStepRepositoryInterface;
use Illuminate\Support\Facades\Schema;
use Xee25\ArtisanRunner\Services\ArtisanRunnerQueueService;

uses(RefreshDatabase::class);

afterEach(fn () => Mockery::close());

it('reads and writes the run history on the configured database connection', function (string $contract, string $table) {
    config(['artisan-runner.database.connection' => 'runner-db']);
    $builder = Mockery::mock(Builder::class);
    $builder->shouldReceive('where', 'orderBy')->andReturnSelf();
    $builder->shouldReceive('pluck')->andReturn(collect());
    $builder->shouldReceive('select')->andReturnSelf();
    $builder->shouldReceive('get')->andReturn(collect());
    $builder->shouldReceive('orderByDesc', 'limit')->andReturnSelf();
    $connection = Mockery::mock(ConnectionInterface::class);
    $connection->shouldReceive('table')->with($table)->andReturn($builder);
    $db = Mockery::mock(ConnectionResolverInterface::class);
    $db->shouldReceive('connection')->with('runner-db')->atLeast()->once()->andReturn($connection);
    $this->app->instance('db', $db);

    $repository = $this->app->make($contract);
    $contract === ArtisanRunnerRunRepositoryInterface::class ? $repository->latest(5) : $repository->forRun(41);
})->with([
    'runs' => [ArtisanRunnerRunRepositoryInterface::class, 'artisan_runner_runs'],
    'steps' => [ArtisanRunnerStepRepositoryInterface::class, 'artisan_runner_run_steps'],
]);

it('polls a waiting run every few seconds while broadcasting is off', function () {
    config(['artisan-runner.enabled' => true]);
    grantRunner(['artisan_runner_execute']);
    $queue = Mockery::mock(ArtisanRunnerQueueService::class);
    $queue->shouldReceive('find')->with(41)->andReturn(['id' => 41, 'user_id' => 7, 'email' => 'dev@example.com', 'command' => 'migrate-all', 'status' => 'running', 'argument' => null, 'completed' => false, 'exit_code' => null, 'host' => '', 'duration_ms' => 0, 'ran_at' => '2026-12-23 10:00:00', 'output' => null, 'truncated' => false]);
    $this->app->instance(ArtisanRunnerQueueService::class, $queue);

    $this->actingAs(runnerUser())->get('/artisan-runner?run=41')
        ->assertOk()
        ->assertSee('Running in the background.')
        ->assertSee('setInterval(function () { if (!done) { checkStatus(); } }, 3000);', false)
        ->assertDontSee('new Echo(', false)
        ->assertDontSee('pusher.min.js', false);
});

it('shows no back or sign-out links the application has not configured', function () {
    config(['artisan-runner.enabled' => true]);
    grantRunner(['artisan_runner_execute']);

    $this->actingAs(runnerUser())->get('/artisan-runner')
        ->assertOk()
        ->assertDontSee('bi-arrow-left', false)
        ->assertDontSee('bi-box-arrow-right', false);
});

it('registers the broadcast channel only when broadcasting is on', function (bool $enabled) {
    config(['artisan-runner.broadcasting.enabled' => $enabled]);
    $broadcaster = $this->app->make(BroadcastManager::class)->driver();
    (fn () => $this->channels = [])->call($broadcaster);

    (new ArtisanRunnerServiceProvider($this->app))->boot();

    expect($broadcaster->getChannels()->has('artisan-runner.{userId}'))->toBe($enabled);
})->with(['on' => [true], 'off' => [false]]);

it('warns at install when the job batches table is missing, and not once it exists', function () {
    config(['queue.batching.database' => 'testing']);

    $this->artisan('artisan-runner:install', ['--force' => true])
        ->expectsOutputToContain('Seed runs need the job batches table')
        ->assertSuccessful();

    Schema::create('job_batches', function ($table): void {
        $table->string('id')->primary();
    });

    $this->artisan('artisan-runner:install', ['--force' => true])
        ->doesntExpectOutputToContain('Seed runs need the job batches table')
        ->assertSuccessful();

    @unlink(config_path('artisan-runner.php'));
});
