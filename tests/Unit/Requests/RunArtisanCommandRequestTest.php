<?php

declare(strict_types=1);

use Xee25\ArtisanRunner\Enums\ArtisanRunnerCommand;
use Xee25\ArtisanRunner\Http\Requests\RunArtisanCommandRequest;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Facades\Validator;
use Xee25\ArtisanRunner\ArtisanRunner;

afterEach(fn () => Mockery::close());

$signIn = function (bool $allowed) {
    grantRunner($allowed ? ['artisan_runner_execute'] : []);
    test()->actingAs(runnerUser(), 'web');
};

it('refuses everyone while the environment has not opted in', function () use ($signIn) {
    config(['artisan-runner.enabled' => false]);
    $signIn(true);

    expect((new RunArtisanCommandRequest())->authorize(app(ArtisanRunner::class)))->toBeFalse();
});

it('refuses a guest even when the environment has opted in', function () {
    config(['artisan-runner.enabled' => true]);

    expect((new RunArtisanCommandRequest())->authorize(app(ArtisanRunner::class)))->toBeFalse();
});

it('refuses a signed-in user without the permission', function () use ($signIn) {
    config(['artisan-runner.enabled' => true]);
    $signIn(false);

    expect((new RunArtisanCommandRequest())->authorize(app(ArtisanRunner::class)))->toBeFalse();
});

it('allows a permitted user once the environment has opted in', function () use ($signIn) {
    config(['artisan-runner.enabled' => true]);
    $signIn(true);

    expect((new RunArtisanCommandRequest())->authorize(app(ArtisanRunner::class)))->toBeTrue();
});

it('does not count a session on another guard than the configured one', function () {
    config(['artisan-runner.enabled' => true, 'artisan-runner.guard' => 'web']);
    grantRunner(['artisan_runner_execute']);
    test()->actingAs(runnerUser(), 'other');

    expect((new RunArtisanCommandRequest())->authorize(app(ArtisanRunner::class)))->toBeFalse();
});

/** The name of a real migration directly under database/migrations, without .php. */
$realMigration = (function (): string {
    $files = glob(dirname(__DIR__, 2).'/Fixtures/migrations/*.php');
    sort($files);

    return basename($files[0], '.php');
})();

it('validates the command and its argument together', function (array $input, bool $valid) {
    $passes = Validator::make($input, (new RunArtisanCommandRequest())->rules())->passes();

    expect($passes)->toBe($valid);
})->with([
    'a plain command' => [['command' => 'about'], true],
    'seed with a real seeder' => [['command' => 'seed', 'seeder_classes' => ['ExampleSeeder']], true],
    'seed with a seeder under a sub-namespace' => [['command' => 'seed', 'seeder_classes' => ['Nested\\NestedSeeder']], true],
    'migrate-one with a real migration' => [['command' => 'migrate-one', 'migration' => $realMigration], true],
    'config-show with a listed config file' => [['command' => 'config-show', 'config' => 'cache'], true],
    'config-show without a file' => [['command' => 'config-show'], false],
    'config-show of the database config' => [['command' => 'config-show', 'config' => 'database'], false],
    'config-show of the app config' => [['command' => 'config-show', 'config' => 'app'], false],
    'config-show of a single key' => [['command' => 'config-show', 'config' => 'database.connections.mysql.password'], false],
    'a config file on another command' => [['command' => 'about', 'config' => 'horizon'], false],
    'missing command' => [[], false],
    'unknown command' => [['command' => 'migrate:fresh'], false],
    'a raw artisan name is not a key' => [['command' => 'queue:flush'], false],
    'horizon-terminate is switched off' => [['command' => 'horizon-terminate'], false],
    'list failed jobs was removed' => [['command' => 'queue-failed'], false],
    'retry all failed jobs was removed' => [['command' => 'queue-retry-all'], false],
    'seed without a seeder' => [['command' => 'seed'], false],
    'seed with a missing seeder' => [['command' => 'seed', 'seeder_classes' => ['NoSuchSeeder']], false],
    'seed with an injected seeder' => [['command' => 'seed', 'seeder_classes' => ['Foo;id']], false],
    'a seeder on a non-seed command' => [['command' => 'about', 'seeder_classes' => ['ExampleSeeder']], false],
    'a seeder on migrate-one' => [['command' => 'migrate-one', 'seeder_classes' => ['ExampleSeeder']], false],
    'migrate-one without a migration' => [['command' => 'migrate-one'], false],
    'migrate-one with a missing file' => [['command' => 'migrate-one', 'migration' => '2099_01_01_000000_does_not_exist'], false],
    'migrate-one with a traversal' => [['command' => 'migrate-one', 'migration' => '../../.env'], false],
    'a migration on a non-migrate command' => [['command' => 'about', 'migration' => $realMigration], false],
]);

it('takes a seeder pasted as a full class name, quoted, or as a path', function (string $pasted) use ($signIn) {
    config(['artisan-runner.enabled' => true]);
    $signIn(true);

    $request = RunArtisanCommandRequest::create('/artisan-runner/run', 'POST', ['command' => 'seed', 'seeder_classes' => [$pasted]]);
    $request->setContainer(app())->setRedirector(app(Redirector::class))->validateResolved();

    expect($request->commandKey())->toBe(ArtisanRunnerCommand::Seed)->and($request->argument())->toBe('Nested\\NestedSeeder');
})->with([
    'bare' => ['Nested\\NestedSeeder'],
    'full class name' => ['Xee25\\ArtisanRunner\\Tests\\Fixtures\\Seeders\\Nested\\NestedSeeder'],
    'leading backslash' => ['\\Xee25\\ArtisanRunner\\Tests\\Fixtures\\Seeders\\Nested\\NestedSeeder'],
    'double quoted, as in db:seed --class' => ['"Xee25\\ArtisanRunner\\Tests\\Fixtures\\Seeders\\Nested\\NestedSeeder"'],
    'single quoted' => ["'Xee25\\ArtisanRunner\\Tests\\Fixtures\\Seeders\\Nested\\NestedSeeder'"],
    'as a path with .php' => ['Nested/NestedSeeder.php'],
    'with spaces around it' => ['  Nested\\NestedSeeder  '],
]);

it('takes a pasted migration file name with or without .php', function (string $suffix) use ($signIn, $realMigration) {
    config(['artisan-runner.enabled' => true]);
    $signIn(true);

    $request = RunArtisanCommandRequest::create('/artisan-runner/run', 'POST', [
        'command' => 'migrate-one',
        'migration' => '  '.$realMigration.$suffix.' ',
    ]);
    $request->setContainer(app())->setRedirector(app(Redirector::class))->validateResolved();

    expect($request->commandKey())->toBe(ArtisanRunnerCommand::MigrateOne)->and($request->argument())->toBe($realMigration);
})->with(['bare' => [''], 'with the extension' => ['.php']]);

it('exposes the validated command and its argument', function () use ($signIn) {
    config(['artisan-runner.enabled' => true]);
    $signIn(true);

    $request = RunArtisanCommandRequest::create('/artisan-runner/run', 'POST', [
        'command' => 'seed',
        'seeder_classes' => ['ExampleSeeder'],
        'ignored' => 'dropped',
    ]);
    $request->setContainer(app())->setRedirector(app(Redirector::class))->validateResolved();

    expect($request->commandKey())->toBe(ArtisanRunnerCommand::Seed)
        ->and($request->argument())->toBe('ExampleSeeder')
        ->and($request->validated())->not->toHaveKey('ignored');
});

it('has no argument when the command takes none', function () use ($signIn) {
    config(['artisan-runner.enabled' => true]);
    $signIn(true);

    $request = RunArtisanCommandRequest::create('/artisan-runner/run', 'POST', ['command' => 'about']);
    $request->setContainer(app())->setRedirector(app(Redirector::class))->validateResolved();

    expect($request->commandKey())->toBe(ArtisanRunnerCommand::About)->and($request->argument())->toBeNull();
});

it('validates a list of seeders', function (array $input, bool $valid) {
    $passes = Validator::make($input, (new RunArtisanCommandRequest())->rules())->passes();

    expect($passes)->toBe($valid);
})->with([
    'several real seeders' => [['command' => 'seed', 'seeder_classes' => ['ExampleSeeder', 'Nested\\NestedSeeder']], true],
    'an empty list' => [['command' => 'seed', 'seeder_classes' => []], false],
    'one real and one missing' => [['command' => 'seed', 'seeder_classes' => ['ExampleSeeder', 'NoSuchSeeder']], false],
    'the same seeder twice' => [['command' => 'seed', 'seeder_classes' => ['ExampleSeeder', 'ExampleSeeder']], false],
    'a single name instead of a list' => [['command' => 'seed', 'seeder_classes' => 'ExampleSeeder'], false],
    'keyed instead of a list' => [['command' => 'seed', 'seeder_classes' => ['a' => 'ExampleSeeder']], false],
    'a nested list' => [['command' => 'seed', 'seeder_classes' => [['ExampleSeeder']]], false],
    'more than twenty' => [['command' => 'seed', 'seeder_classes' => array_fill(0, 21, 'ExampleSeeder')], false],
]);

it('keeps the seeders in the order they were sent as one argument', function () use ($signIn) {
    config(['artisan-runner.enabled' => true]);
    $signIn(true);

    $request = RunArtisanCommandRequest::create('/artisan-runner/run', 'POST', [
        'command' => 'seed',
        'seeder_classes' => ['Nested\\NestedSeeder', 'Xee25\\ArtisanRunner\\Tests\\Fixtures\\Seeders\\ExampleSeeder'],
    ]);
    $request->setContainer(app())->setRedirector(app(Redirector::class))->validateResolved();

    expect($request->seeders())->toBe(['Nested\\NestedSeeder', 'ExampleSeeder'])
        ->and($request->argument())->toBe('Nested\\NestedSeeder, ExampleSeeder');
});
