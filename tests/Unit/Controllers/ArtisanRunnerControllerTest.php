<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Xee25\ArtisanRunner\Enums\ArtisanRunnerCommand;
use Xee25\ArtisanRunner\Repositories\Contracts\ArtisanRunnerRunRepositoryInterface;
use Xee25\ArtisanRunner\Services\AppCommandCatalog;
use Xee25\ArtisanRunner\Services\ArtisanRunnerQueueService;
use Illuminate\Validation\ValidationException;
use Xee25\ArtisanRunner\Services\ArtisanRunnerService;
use Xee25\ArtisanRunner\Services\ArtisanRunResult;
use Xee25\ArtisanRunner\Services\MigrationCatalog;
use Xee25\ArtisanRunner\Services\SeederRunService;
use Carbon\CarbonImmutable;

afterEach(fn () => Mockery::close());

// No seed run here has steps unless a test says so; the steps table is never reached.
beforeEach(function () {
    $seederRuns = Mockery::mock(SeederRunService::class);
    $seederRuns->shouldReceive('steps')->andReturn([])->byDefault();
    test()->instance(SeederRunService::class, $seederRuns);
    $migrations = Mockery::mock(MigrationCatalog::class);
    $migrations->shouldReceive('pending')->andReturn(['migrations' => ['2026_12_22_100000_create_artisan_runner_run_steps_table'], 'pending_only' => true])->byDefault();
    test()->instance(MigrationCatalog::class, $migrations);
});

$signIn = function (bool $allowed = true, bool $appCommands = false) {
    config(['artisan-runner.enabled' => true]);

    grantRunner(array_keys(array_filter(['artisan_runner_execute' => $allowed, 'artisan_runner_custom' => $appCommands])));
    test()->actingAs(runnerUser(), 'web');

    $runs = Mockery::mock(ArtisanRunnerRunRepositoryInterface::class);
    $runs->shouldReceive('latest')->andReturn([]);
    test()->instance(ArtisanRunnerRunRepositoryInterface::class, $runs);
};

$result = fn (int $exitCode = 0, string $output = 'app output') => new ArtisanRunResult(
    ArtisanRunnerCommand::About,
    null,
    $exitCode,
    $output,
    false,
    'web-1',
    CarbonImmutable::parse('2026-10-05 10:00:00'),
    1500,
);

it('answers 404 on every route while the environment has not opted in', function (string $method, string $uri) {
    config(['artisan-runner.enabled' => false]);

    test()->call($method, $uri)->assertNotFound();
})->with([
    'page' => ['GET', '/artisan-runner'],
    'run' => ['POST', '/artisan-runner/run'],
]);

it('sends a guest to the application\'s own login through the configured auth middleware', function () {
    config(['artisan-runner.enabled' => true]);
    Route::get('login', fn () => 'login')->name('login');

    test()->get('/artisan-runner')->assertRedirect('/login');
    test()->post('/artisan-runner/run', ['command' => 'about'])->assertRedirect('/login');
});

it('refuses a signed-in user without the permission', function () use ($signIn) {
    $signIn(false);

    test()->get('/artisan-runner')->assertForbidden();
});

it('renders the page for a permitted user with every command and no caching', function () use ($signIn) {
    $signIn();
    config(['artisan-runner.back_url' => '/dashboard', 'artisan-runner.logout_url' => '/logout']);

    $response = test()->get('/artisan-runner');

    $response->assertOk()->assertSee('dev@example.com')->assertSee('name="columns"', false)->assertSee('href="/dashboard"', false)->assertSee('action="/logout"', false);
    foreach (ArtisanRunnerCommand::available() as $command) {
        $response->assertSee($command->label())->assertSee('data-run="'.$command->value.'"', false);
    }
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});

it('does not list the commands that are switched off or were removed', function () use ($signIn) {
    $signIn();

    test()->get('/artisan-runner')
        ->assertOk()
        ->assertDontSee('data-run="horizon-terminate"', false)
        ->assertDontSee('data-run="queue-failed"', false)
        ->assertDontSee('data-run="queue-retry-all"', false)
        ->assertSee('data-run="migrate-one"', false)
        ->assertSee('name="migration"', false)
        ->assertSee('id="seed-pick"', false);
});

it('offers config-show as a dropdown of safe config files only', function () use ($signIn) {
    $signIn();

    test()->get('/artisan-runner')
        ->assertOk()
        ->assertSee('data-run="config-show"', false)
        ->assertSee('<select class="arg-input" name="config"', false)
        ->assertSee('<option value="cache"', false)
        ->assertDontSee('<option value="database"', false)
        ->assertDontSee('<option value="services"', false);
});

it('runs config-show for a listed file through the service', function () use ($signIn, $result) {
    $signIn();

    $service = Mockery::mock(ArtisanRunnerService::class);
    $service->shouldReceive('run')->once()->with(ArtisanRunnerCommand::ConfigShow, 'cache', 7, null, 'dev@example.com')->andReturn($result());
    test()->instance(ArtisanRunnerService::class, $service);

    test()->post('/artisan-runner/run', ['command' => 'config-show', 'config' => 'cache'])
        ->assertRedirect(route('artisan-runner.index'));
});

it('queues a seeder given as the full class name, under its sub-namespace', function () use ($signIn) {
    $signIn();

    $queue = Mockery::mock(ArtisanRunnerQueueService::class);
    $queue->shouldNotReceive('queue');
    test()->instance(ArtisanRunnerQueueService::class, $queue);
    $seederRuns = Mockery::mock(SeederRunService::class);
    $seederRuns->shouldReceive('queue')->once()->with(['Nested\\NestedSeeder'], 7, 'dev@example.com')->andReturn(41);
    test()->instance(SeederRunService::class, $seederRuns);

    test()->post('/artisan-runner/run', ['command' => 'seed', 'seeder_classes' => ['Xee25\\ArtisanRunner\\Tests\\Fixtures\\Seeders\\Nested\\NestedSeeder']])
        ->assertRedirect(route('artisan-runner.index', ['run' => 41]));
});

it('refuses config-show for a file that is not listed', function () use ($signIn) {
    $signIn();

    $service = Mockery::mock(ArtisanRunnerService::class);
    $service->shouldNotReceive('run');
    test()->instance(ArtisanRunnerService::class, $service);

    test()->post('/artisan-runner/run', ['command' => 'config-show', 'config' => 'database'])->assertSessionHasErrors('config');
});

it('refuses to run horizon-terminate while it is switched off', function () use ($signIn) {
    $signIn();

    $service = Mockery::mock(ArtisanRunnerService::class);
    $service->shouldNotReceive('run');
    test()->instance(ArtisanRunnerService::class, $service);

    test()->post('/artisan-runner/run', ['command' => 'horizon-terminate'])->assertSessionHasErrors('command');
});

it('queues one migration in the background and opens its run', function () use ($signIn) {
    $signIn();

    $files = glob(\Xee25\ArtisanRunner\Support\Paths::migrations().'/*.php');
    sort($files);
    $migration = basename($files[0], '.php');

    $queue = Mockery::mock(ArtisanRunnerQueueService::class);
    $queue->shouldReceive('queue')->once()->with(ArtisanRunnerCommand::MigrateOne, $migration, 7, 'dev@example.com')->andReturn(42);
    test()->instance(ArtisanRunnerQueueService::class, $queue);

    test()->post('/artisan-runner/run', ['command' => 'migrate-one', 'migration' => $migration, 'columns' => ''])
        ->assertRedirect(route('artisan-runner.index', ['run' => 42]));
});

it('shows the last result from the session and escapes its output', function () use ($signIn, $result) {
    $signIn();

    $response = test()
        ->withSession(['artisan_result' => $result(0, '<script>alert(1)</script>')->toArray()])
        ->get('/artisan-runner');

    $response->assertOk()
        ->assertSee('Completed')
        ->assertSee('web-1')
        ->assertSee('1.50s')
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
        ->assertDontSee('<script>alert(1)</script>', false);
});

it('marks a non-zero exit as failed on the page', function () use ($signIn, $result) {
    $signIn();

    test()->withSession(['artisan_result' => $result(2)->toArray()])->get('/artisan-runner')->assertSee('Exit 2');
});

it('runs the chosen command through the service and redirects with the result', function () use ($signIn, $result) {
    $signIn();

    $service = Mockery::mock(ArtisanRunnerService::class);
    $service->shouldReceive('run')->once()->with(ArtisanRunnerCommand::About, null, 7, 132, 'dev@example.com')->andReturn($result());
    test()->instance(ArtisanRunnerService::class, $service);

    test()->post('/artisan-runner/run', ['command' => 'about', 'columns' => '132'])
        ->assertRedirect(route('artisan-runner.index'))
        ->assertSessionHas('artisan_result.exit_code', 0)
        ->assertSessionHas('artisan_result.host', 'web-1');
});

it('runs at the server width when the page sends an empty column count', function (string $columns) use ($signIn, $result) {
    $signIn();

    $service = Mockery::mock(ArtisanRunnerService::class);
    $service->shouldReceive('run')->once()->with(ArtisanRunnerCommand::About, null, 7, null, 'dev@example.com')->andReturn($result());
    test()->instance(ArtisanRunnerService::class, $service);

    test()->post('/artisan-runner/run', ['command' => 'about', 'columns' => $columns])->assertRedirect(route('artisan-runner.index'));
})->with(['empty' => ['']]);

it('rejects a column count outside the range the page can measure', function (string $columns) use ($signIn) {
    $signIn();

    $service = Mockery::mock(ArtisanRunnerService::class);
    $service->shouldNotReceive('run');
    test()->instance(ArtisanRunnerService::class, $service);

    test()->post('/artisan-runner/run', ['command' => 'about', 'columns' => $columns])->assertSessionHasErrors('columns');
})->with(['zero' => ['0'], 'too narrow' => ['39'], 'too wide' => ['401'], 'not a number' => ['wide']]);

it('refuses to run a command that is not on the allowlist', function () use ($signIn) {
    $signIn();

    $service = Mockery::mock(ArtisanRunnerService::class);
    $service->shouldNotReceive('run');
    test()->instance(ArtisanRunnerService::class, $service);

    test()->post('/artisan-runner/run', ['command' => 'migrate:fresh'])->assertSessionHasErrors('command');
});

it('refuses to run for a user without the permission', function () use ($signIn) {
    $signIn(false);

    $service = Mockery::mock(ArtisanRunnerService::class);
    $service->shouldNotReceive('run');
    test()->instance(ArtisanRunnerService::class, $service);

    test()->post('/artisan-runner/run', ['command' => 'about'])->assertForbidden();
});

it('lists recent runs with who ran them when showing the page', function () use ($signIn) {
    $signIn();
    $runs = Mockery::mock(ArtisanRunnerRunRepositoryInterface::class);
    $runs->shouldReceive('latest')->once()->with(50)->andReturn([
        ['id' => 3, 'user_id' => 7, 'email' => 'dev@example.com', 'command' => 'migrate-status', 'status' => 'finished', 'argument' => null, 'completed' => true, 'exit_code' => 0, 'host' => 'web-1', 'duration_ms' => 1580, 'ran_at' => '2026-11-27 10:00:00'],
        ['id' => 2, 'user_id' => 9, 'email' => 'ops@example.com', 'command' => 'seed', 'status' => 'finished', 'argument' => 'CogwheelColumnsSeeder', 'completed' => true, 'exit_code' => 1, 'host' => 'web-2', 'duration_ms' => 20, 'ran_at' => '2026-11-27 09:00:00'],
        ['id' => 1, 'user_id' => 4, 'email' => '', 'command' => 'cache-refresh', 'status' => 'finished', 'argument' => null, 'completed' => false, 'exit_code' => null, 'host' => 'web-1', 'duration_ms' => 5, 'ran_at' => '2026-11-27 08:00:00'],
    ]);
    test()->instance(ArtisanRunnerRunRepositoryInterface::class, $runs);

    test()->get('/artisan-runner')
        ->assertOk()
        ->assertSee('Recent runs')
        ->assertSeeInOrder(['migrate-status', 'dev@example.com', 'Completed', 'web-1', '1.58s'])
        ->assertSee('<td title="web-1">' . parse_url((string) config('app.url'), PHP_URL_HOST) . '</td>', false)
        ->assertSeeInOrder(['ops@example.com', 'seed · CogwheelColumnsSeeder', 'Exit 1'])
        ->assertSeeInOrder(['user #4', 'cache-refresh', 'Did not finish'])
        ->assertDontSee('laravel-echo@1.16.1', false);
});

it('says so when no command has been run yet', function () use ($signIn) {
    $signIn();

    test()->get('/artisan-runner')->assertOk()->assertSee('No commands have been run yet.');
});

$run = fn (array $overrides = []) => array_merge([
    'id' => 41, 'user_id' => 7, 'email' => 'dev@example.com', 'command' => 'seed', 'status' => 'queued',
    'argument' => 'CogwheelColumnsSeeder', 'completed' => false, 'exit_code' => null, 'host' => '',
    'duration_ms' => 0, 'ran_at' => '2026-11-27 10:00:00', 'output' => null, 'truncated' => false,
], $overrides);

it('queues every migration with --step in the background when running all migrations', function () use ($signIn) {
    $signIn();
    $queue = Mockery::mock(ArtisanRunnerQueueService::class);
    $queue->shouldReceive('queue')->once()->with(ArtisanRunnerCommand::MigrateAll, null, 7, 'dev@example.com')->andReturn(43);
    test()->instance(ArtisanRunnerQueueService::class, $queue);

    test()->post('/artisan-runner/run', ['command' => 'migrate-all'])->assertRedirect(route('artisan-runner.index', ['run' => 43]));
});

it('shows a waiting state and listens on the user channel while a background run is pending', function (string $status) use ($signIn, $run) {
    $signIn();
    config(['artisan-runner.broadcasting.enabled' => true]);
    $queue = Mockery::mock(ArtisanRunnerQueueService::class);
    $queue->shouldReceive('find')->once()->with(41)->andReturn($run(['status' => $status]));
    test()->instance(ArtisanRunnerQueueService::class, $queue);

    test()->get('/artisan-runner?run=41')
        ->assertOk()
        ->assertSee(ucfirst($status) . ' in the background.')
        ->assertSee('data-run-id="41"', false)
        ->assertSee('artisan-runner.7', false)
        ->assertSee('laravel-echo@1.16.1', false);
})->with(['queued', 'running']);

it('shows the stored output when the background run has finished', function () use ($signIn, $run) {
    $signIn();
    $queue = Mockery::mock(ArtisanRunnerQueueService::class);
    $queue->shouldReceive('find')->once()->andReturn($run([
        'status' => 'finished', 'completed' => true, 'exit_code' => 0, 'host' => 'worker-1', 'duration_ms' => 125000, 'output' => 'Seeding done.',
    ]));
    test()->instance(ArtisanRunnerQueueService::class, $queue);

    test()->get('/artisan-runner?run=41')
        ->assertOk()
        ->assertSee('Seeding done.')
        ->assertSee('worker-1')
        ->assertSee('125.00s')
        ->assertDontSee('laravel-echo@1.16.1', false);
});

it('marks a background run that died as not finished', function () use ($signIn, $run) {
    $signIn();
    $queue = Mockery::mock(ArtisanRunnerQueueService::class);
    $queue->shouldReceive('find')->once()->andReturn($run(['status' => 'finished', 'completed' => false, 'output' => 'Job timed out.']));
    test()->instance(ArtisanRunnerQueueService::class, $queue);

    test()->get('/artisan-runner?run=41')->assertOk()->assertSee('Did not finish')->assertSee('Job timed out.');
});

it('answers 404 when the run does not exist', function () use ($signIn) {
    $signIn();
    $queue = Mockery::mock(ArtisanRunnerQueueService::class);
    $queue->shouldReceive('find')->twice()->with(99)->andReturn(null);
    test()->instance(ArtisanRunnerQueueService::class, $queue);

    test()->get('/artisan-runner?run=99')->assertNotFound();
    test()->getJson('/artisan-runner/runs/99')->assertNotFound();
});

it('rejects a run id when it is not a positive number', function () use ($signIn) {
    $signIn();

    test()->get('/artisan-runner?run=abc')->assertSessionHasErrors('run');
});

it('returns the run status in the standard envelope', function () use ($signIn, $run) {
    $signIn();
    $queue = Mockery::mock(ArtisanRunnerQueueService::class);
    $queue->shouldReceive('find')->once()->with(41)->andReturn($run(['status' => 'finished', 'completed' => true, 'exit_code' => 0]));
    test()->instance(ArtisanRunnerQueueService::class, $queue);

    test()->getJson('/artisan-runner/runs/41')
        ->assertOk()
        ->assertExactJson([
            'success' => true,
            'message' => 'Run status',
            'data' => ['id' => 41, 'status' => 'finished', 'completed' => true, 'exit_code' => 0, 'steps' => []],
            'code' => 200,
        ]);
});

it('shows queued and running runs by status in the history', function () use ($signIn, $run) {
    $signIn();
    config(['artisan-runner.broadcasting.enabled' => true]);
    $runs = Mockery::mock(ArtisanRunnerRunRepositoryInterface::class);
    $runs->shouldReceive('latest')->once()->andReturn([
        array_diff_key($run(['id' => 2, 'status' => 'running']), ['output' => 0, 'truncated' => 0]),
        array_diff_key($run(['id' => 1, 'status' => 'queued', 'command' => 'migrate-all', 'argument' => null]), ['output' => 0, 'truncated' => 0]),
    ]);
    test()->instance(ArtisanRunnerRunRepositoryInterface::class, $runs);

    test()->get('/artisan-runner')
        ->assertOk()
        ->assertSeeInOrder(['Running', 'migrate-all', 'Queued'])
        ->assertDontSee('<i class="bi bi-exclamation-triangle-fill"></i> Did not finish', false)
        ->assertSee('laravel-echo@1.16.1', false)
        ->assertSee('artisan-runner.7', false);
});

it('shows a command that throws as not finished with its error instead of a server error', function () use ($signIn) {
    $signIn();
    $service = Mockery::mock(ArtisanRunnerService::class);
    $service->shouldReceive('run')->once()->andThrow(new RuntimeException('Target [NonValidatorInterface] is not instantiable.'));
    $service->shouldReceive('recentRuns')->andReturn([]);
    test()->instance(ArtisanRunnerService::class, $service);

    test()->post('/artisan-runner/run', ['command' => 'route-list'])
        ->assertRedirect(route('artisan-runner.index'))
        ->assertSessionHas('artisan_result', fn (array $result) => $result['command'] === 'route-list'
            && $result['exit_code'] === null
            && $result['output'] === 'Target [NonValidatorInterface] is not instantiable.');

    test()->get('/artisan-runner')->assertOk()->assertSee('Did not finish')->assertSee('Target [NonValidatorInterface] is not instantiable.');
});

it('queues the cron schedule so it runs on the server Horizon works from', function () use ($signIn) {
    $signIn();
    $service = Mockery::mock(ArtisanRunnerService::class);
    $service->shouldNotReceive('run');
    test()->instance(ArtisanRunnerService::class, $service);
    $queue = Mockery::mock(ArtisanRunnerQueueService::class);
    $queue->shouldReceive('queue')->once()->with(ArtisanRunnerCommand::CronSchedule, null, 7, 'dev@example.com')->andReturn(44);
    test()->instance(ArtisanRunnerQueueService::class, $queue);

    test()->post('/artisan-runner/run', ['command' => 'cron-schedule'])->assertRedirect(route('artisan-runner.index', ['run' => 44]));
});

$catalogEntry = [
    'name' => 'app:sync',
    'description' => 'Syncs one company',
    'arguments' => [['name' => 'company', 'required' => true, 'description' => 'Company id']],
    'options' => [['name' => 'dry-run', 'value' => false, 'description' => 'Report only']],
];

it('offers the app commands card only to holders of the app command permission', function (bool $appCommands) use ($signIn, $catalogEntry) {
    $signIn(true, $appCommands);
    $catalog = Mockery::mock(AppCommandCatalog::class);
    $appCommands
        ? $catalog->shouldReceive('all')->once()->andReturn([$catalogEntry])
        : $catalog->shouldNotReceive('all');
    test()->instance(AppCommandCatalog::class, $catalog);

    $response = test()->get('/artisan-runner')->assertOk();

    $appCommands
        ? $response->assertSee('App commands')->assertSee('app:sync')->assertSee(route('artisan-runner.app-command'), false)
        : $response->assertDontSee('app-command-form', false);
})->with([true, false]);

it('queues the catalog-built command line when running an app command', function () use ($signIn) {
    $signIn(true, true);
    $catalog = Mockery::mock(AppCommandCatalog::class);
    $catalog->shouldReceive('commandLine')->once()->with('app:sync', ['company' => '7'], ['dry-run' => '1'])->andReturn('app:sync 7 --dry-run');
    test()->instance(AppCommandCatalog::class, $catalog);
    $queue = Mockery::mock(ArtisanRunnerQueueService::class);
    $queue->shouldReceive('queue')->once()->with(ArtisanRunnerCommand::AppCommand, 'app:sync 7 --dry-run', 7, 'dev@example.com')->andReturn(51);
    test()->instance(ArtisanRunnerQueueService::class, $queue);

    test()->post('/artisan-runner/app-command', ['app_command' => 'app:sync', 'arguments' => ['company' => '7'], 'options' => ['dry-run' => '1']])
        ->assertRedirect(route('artisan-runner.index', ['run' => 51]));
});

it('refuses an app command when the user lacks the app command permission', function () use ($signIn) {
    $signIn(true, false);
    $queue = Mockery::mock(ArtisanRunnerQueueService::class);
    $queue->shouldNotReceive('queue');
    test()->instance(ArtisanRunnerQueueService::class, $queue);

    test()->post('/artisan-runner/app-command', ['app_command' => 'app:sync'])->assertForbidden();
});

it('returns to the form with the catalog\'s error when the command or its input is not valid', function () use ($signIn) {
    $signIn(true, true);
    $catalog = Mockery::mock(AppCommandCatalog::class);
    $catalog->shouldReceive('commandLine')->once()->andThrow(ValidationException::withMessages(['app_command' => 'Choose a command from the list.']));
    test()->instance(AppCommandCatalog::class, $catalog);
    $queue = Mockery::mock(ArtisanRunnerQueueService::class);
    $queue->shouldNotReceive('queue');
    test()->instance(ArtisanRunnerQueueService::class, $queue);

    test()->from('/artisan-runner')
        ->post('/artisan-runner/app-command', ['app_command' => 'migrate:fresh'])
        ->assertRedirect('/artisan-runner')
        ->assertSessionHasErrors(['app_command' => 'Choose a command from the list.']);
});

it('opens a teammate\'s finished run with its saved output', function () use ($signIn, $run) {
    $signIn();
    $queue = Mockery::mock(ArtisanRunnerQueueService::class);
    $queue->shouldReceive('find')->once()->with(41)->andReturn($run([
        'user_id' => 9, 'email' => 'ops@example.com', 'status' => 'finished', 'completed' => true, 'exit_code' => 0,
        'host' => 'worker-1', 'duration_ms' => 2500, 'output' => 'Seeded by a teammate.',
    ]));
    test()->instance(ArtisanRunnerQueueService::class, $queue);

    test()->get('/artisan-runner?run=41')->assertOk()->assertSee('Seeded by a teammate.')->assertSee('Completed');
});

it('links finished runs that keep output to their saved output, and only those', function () use ($signIn, $run) {
    $signIn();
    $runs = Mockery::mock(ArtisanRunnerRunRepositoryInterface::class);
    $runs->shouldReceive('latest')->once()->andReturn([
        array_diff_key($run(['id' => 3, 'status' => 'finished', 'completed' => true, 'exit_code' => 0]), ['output' => 0, 'truncated' => 0]),
        array_diff_key($run(['id' => 2, 'command' => 'migrate-status', 'argument' => null, 'status' => 'finished', 'completed' => true, 'exit_code' => 0]), ['output' => 0, 'truncated' => 0]),
        array_diff_key($run(['id' => 1, 'status' => 'queued']), ['output' => 0, 'truncated' => 0]),
    ]);
    test()->instance(ArtisanRunnerRunRepositoryInterface::class, $runs);

    test()->get('/artisan-runner')
        ->assertOk()
        ->assertSee(route('artisan-runner.index', ['run' => 3]), false)
        ->assertDontSee(route('artisan-runner.index', ['run' => 2]), false)
        ->assertDontSee(route('artisan-runner.index', ['run' => 1]), false);
});

it('lists the seeders to add, grouped by folder, with an empty run order', function () use ($signIn) {
    $signIn();

    test()->get('/artisan-runner')
        ->assertOk()
        ->assertSeeInOrder(['<span>Top level</span>', 'data-seeder="ExampleSeeder"', '<span>Nested</span>', 'data-seeder="Nested\\NestedSeeder"'], false)
        ->assertSee('<span class="pick-name">Nested<wbr>Seeder</span>', false)
        ->assertSee('id="seed-order"', false)
        ->assertSee('Add seeders from the list. They run top to bottom; drag to reorder.')
        ->assertDontSee('data-seeder="Plans\\SchemaPlan"', false)
        ->assertDontSee('data-seeder="plain_script"', false);
});

it('queues several seeders as one run, in the order they were ticked', function () use ($signIn) {
    $signIn();

    $seederRuns = Mockery::mock(SeederRunService::class);
    $seederRuns->shouldReceive('queue')->once()->with(['Nested\\NestedSeeder', 'ExampleSeeder'], 7, 'dev@example.com')->andReturn(42);
    test()->instance(SeederRunService::class, $seederRuns);

    test()->post('/artisan-runner/run', ['command' => 'seed', 'seeder_classes' => ['Nested\\NestedSeeder', 'ExampleSeeder']])
        ->assertRedirect(route('artisan-runner.index', ['run' => 42]));
});

it('shows each seeder of a running seed run with a stop button', function () use ($signIn, $run) {
    $signIn();
    config(['artisan-runner.broadcasting.enabled' => true]);
    $queue = Mockery::mock(ArtisanRunnerQueueService::class);
    $queue->shouldReceive('find')->with(41)->andReturn($run(['status' => 'running', 'argument' => 'Nested\\NestedSeeder, CogwheelColumnsSeeder']));
    test()->instance(ArtisanRunnerQueueService::class, $queue);
    $seederRuns = Mockery::mock(SeederRunService::class);
    $seederRuns->shouldReceive('steps')->with(41)->andReturn([
        ['position' => 1, 'seeder_class' => 'Nested\\NestedSeeder', 'status' => 'succeeded', 'exit_code' => 0, 'duration_ms' => 1500],
        ['position' => 2, 'seeder_class' => 'CogwheelColumnsSeeder', 'status' => 'running', 'exit_code' => null, 'duration_ms' => 0],
    ]);
    test()->instance(SeederRunService::class, $seederRuns);

    test()->get('/artisan-runner?run=41')
        ->assertOk()
        ->assertSeeInOrder(['1. Nested\\NestedSeeder', '1.50s', '2. CogwheelColumnsSeeder', 'Running…'])
        ->assertSee(route('artisan-runner.runs.cancel', ['run' => 41]), false)
        ->assertSee("listen('.run.step'", false);
});

it('includes each seeder in the run status', function () use ($signIn, $run) {
    $signIn();
    $queue = Mockery::mock(ArtisanRunnerQueueService::class);
    $queue->shouldReceive('find')->once()->with(41)->andReturn($run(['status' => 'running']));
    test()->instance(ArtisanRunnerQueueService::class, $queue);
    $step = ['position' => 1, 'seeder_class' => 'CogwheelColumnsSeeder', 'status' => 'running', 'exit_code' => null, 'duration_ms' => 0];
    $seederRuns = Mockery::mock(SeederRunService::class);
    $seederRuns->shouldReceive('steps')->once()->with(41)->andReturn([$step]);
    test()->instance(SeederRunService::class, $seederRuns);

    test()->getJson('/artisan-runner/runs/41')->assertOk()->assertJsonPath('data.steps', [$step]);
});

it('stops a seed run and returns to it', function () use ($signIn) {
    $signIn();
    $seederRuns = Mockery::mock(SeederRunService::class);
    $seederRuns->shouldReceive('cancel')->once()->with(41, 'dev@example.com')->andReturn(true);
    test()->instance(SeederRunService::class, $seederRuns);

    test()->post('/artisan-runner/runs/41/cancel')->assertRedirect(route('artisan-runner.index', ['run' => 41]));
});

it('answers 404 when stopping a run that is not a seed run, or has finished', function () use ($signIn) {
    $signIn();
    $seederRuns = Mockery::mock(SeederRunService::class);
    $seederRuns->shouldReceive('cancel')->once()->andReturn(false);
    test()->instance(SeederRunService::class, $seederRuns);

    test()->post('/artisan-runner/runs/41/cancel')->assertNotFound();
});

it('refuses to stop a run for a user without the runner permission', function () use ($signIn) {
    $signIn(false);
    $seederRuns = Mockery::mock(SeederRunService::class);
    $seederRuns->shouldNotReceive('cancel');
    test()->instance(SeederRunService::class, $seederRuns);

    test()->post('/artisan-runner/runs/41/cancel')->assertForbidden();
});

it('offers the pending migrations as a list to pick one from, oldest first', function () use ($signIn) {
    $signIn();
    $migrations = Mockery::mock(MigrationCatalog::class);
    $migrations->shouldReceive('pending')->once()->andReturn(['migrations' => ['2026_12_01_000000_first', '2026_12_02_000000_second'], 'pending_only' => true]);
    test()->instance(MigrationCatalog::class, $migrations);

    test()->get('/artisan-runner')
        ->assertOk()
        ->assertSee('Search 2 pending migrations')
        ->assertSeeInOrder(['type="radio" name="migration" value="2026_12_01_000000_first"', 'type="radio" name="migration" value="2026_12_02_000000_second"'], false)
        ->assertSee('Pending only, in the order migrate runs them.');
});

it('says so when no migration is pending', function () use ($signIn) {
    $signIn();
    $migrations = Mockery::mock(MigrationCatalog::class);
    $migrations->shouldReceive('pending')->once()->andReturn(['migrations' => [], 'pending_only' => true]);
    test()->instance(MigrationCatalog::class, $migrations);

    test()->get('/artisan-runner')
        ->assertOk()
        ->assertSee('No pending migrations: every file in database/migrations has run.')
        ->assertDontSee('name="migration"', false);
});

it('lists every file, and says why, when which migrations have run cannot be read', function () use ($signIn) {
    $signIn();
    $migrations = Mockery::mock(MigrationCatalog::class);
    $migrations->shouldReceive('pending')->once()->andReturn(['migrations' => ['2026_12_01_000000_first'], 'pending_only' => false]);
    test()->instance(MigrationCatalog::class, $migrations);

    test()->get('/artisan-runner')
        ->assertOk()
        ->assertSee('Which migrations have run could not be read, so every file is listed.');
});
