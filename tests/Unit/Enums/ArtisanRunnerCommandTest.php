<?php

declare(strict_types=1);

use Xee25\ArtisanRunner\ArtisanRunner;
use Xee25\ArtisanRunner\Enums\ArtisanRunnerCommand;
use Xee25\ArtisanRunner\Exceptions\ArtisanRunnerException;

/** Whatever argument a command needs, so every case can be asked for its invocations. */
$argumentFor = fn (ArtisanRunnerCommand $command): ?string => match (true) {
    $command === ArtisanRunnerCommand::AppCommand => 'app:example',
    $command->argumentField() === null => null,
    default => 'SomeName',
};

it('resolves every command to fixed, well-formed invocations', function (ArtisanRunnerCommand $command) use ($argumentFor) {
    $invocations = $command->invocations($argumentFor($command));

    expect($invocations)->not->toBeEmpty();

    foreach ($invocations as [$name, $parameters, $tolerated]) {
        expect($name)->toBeString()->not->toBeEmpty();
        expect($parameters)->toBeArray();
        expect($tolerated)->toBeBool();
    }
})->with(ArtisanRunnerCommand::cases());

it('exposes exactly the allowlisted artisan commands and nothing else', function () use ($argumentFor) {
    $names = [];

    // AppCommand runs whatever AppCommandCatalog built; its own test covers that it is only ever an app command.
    foreach (array_filter(ArtisanRunnerCommand::cases(), fn (ArtisanRunnerCommand $c) => $c !== ArtisanRunnerCommand::AppCommand) as $command) {
        foreach ($command->invocations($argumentFor($command)) as [$name]) {
            $names[$name] = true;
        }
    }

    $names = array_keys($names);
    sort($names);

    expect($names)->toBe([
        'about',
        'channel:list',
        'clear-compiled',
        'config:cache',
        'config:clear',
        'config:show',
        'crontab',
        'db:seed',
        'event:clear',
        'horizon:status',
        'horizon:terminate',
        'migrate',
        'migrate:status',
        'permission:cache-reset',
        'queue:restart',
        'route:clear',
        'route:list',
        'schedule:list',
        'view:clear',
    ]);
});

it('lists the crontab as a plain process, and nothing else runs outside artisan', function () {
    expect(ArtisanRunnerCommand::CronSchedule->invocations())->toBe([['crontab', ['-l'], false]]);

    $processes = array_filter(ArtisanRunnerCommand::cases(), fn (ArtisanRunnerCommand $c) => $c->runsAsProcess());

    expect(array_values($processes))->toBe([ArtisanRunnerCommand::CronSchedule]);
});

it('no longer offers the failed-job commands', function () {
    $keys = array_map(fn (ArtisanRunnerCommand $c) => $c->value, ArtisanRunnerCommand::cases());

    expect($keys)->not->toContain('queue-failed')->not->toContain('queue-retry-all');
});

it('keeps horizon-terminate switched off by default but defined', function () {
    expect(ArtisanRunnerCommand::HorizonTerminate->enabled())->toBeFalse()
        ->and(ArtisanRunnerCommand::available())->not->toContain(ArtisanRunnerCommand::HorizonTerminate)
        ->and(ArtisanRunnerCommand::available())->not->toContain(ArtisanRunnerCommand::AppCommand);
});

it('switches off any built-in command listed in config', function () {
    config(['artisan-runner.disabled_commands' => ['route-list', 'about']]);

    expect(ArtisanRunnerCommand::RouteList->enabled())->toBeFalse()
        ->and(ArtisanRunnerCommand::About->enabled())->toBeFalse()
        ->and(ArtisanRunnerCommand::available())->not->toContain(ArtisanRunnerCommand::RouteList);
});

it('offers Horizon and permission-cache commands only when those packages are installed', function () {
    config(['artisan-runner.disabled_commands' => []]);

    expect(ArtisanRunnerCommand::HorizonStatus->enabled())->toBe(class_exists('Laravel\\Horizon\\Horizon'))
        ->and(ArtisanRunnerCommand::HorizonTerminate->enabled())->toBe(class_exists('Laravel\\Horizon\\Horizon'))
        ->and(ArtisanRunnerCommand::PermissionCacheReset->enabled())->toBe(class_exists('Spatie\\Permission\\PermissionRegistrar'))
        ->and(ArtisanRunnerCommand::About->enabled())->toBeTrue();
});

it('runs cache-refresh clears first with config:cache last', function () {
    $names = array_column(ArtisanRunnerCommand::CacheRefresh->invocations(), 0);

    expect($names)->toBe(['config:clear', 'route:clear', 'view:clear', 'event:clear', 'clear-compiled', 'config:cache']);
});

it('namespaces the seeder class and forces the seed', function () {
    expect(ArtisanRunnerCommand::Seed->invocations('CogwheelColumnsSeeder'))->toBe([
        ['db:seed', ['--class' => 'Xee25\\ArtisanRunner\\Tests\\Fixtures\\Seeders\\CogwheelColumnsSeeder', '--force' => true], false],
    ]);
});

it('runs exactly one migration file by its real path in the configured folder and forces it', function () {
    config(['artisan-runner.migrations.path' => '/srv/app/database/migrations']);

    expect(ArtisanRunnerCommand::MigrateOne->invocations('2026_10_05_120000_add_example_column'))->toBe([
        ['migrate', ['--path' => '/srv/app/database/migrations/2026_10_05_120000_add_example_column.php', '--realpath' => true, '--force' => true], false],
    ]);
});

it('refuses to build an invocation that needs a name without one', function (ArtisanRunnerCommand $command) {
    $command->invocations(null);
})->with([ArtisanRunnerCommand::Seed, ArtisanRunnerCommand::MigrateOne, ArtisanRunnerCommand::ConfigShow, ArtisanRunnerCommand::AppCommand])->throws(ArtisanRunnerException::class);

it('tolerates a failed horizon:terminate and no other command', function () use ($argumentFor) {
    foreach (ArtisanRunnerCommand::cases() as $command) {
        foreach ($command->invocations($argumentFor($command)) as [, , $tolerated]) {
            expect($tolerated)->toBe($command === ArtisanRunnerCommand::HorizonTerminate);
        }
    }
});

it('describes every command for the page', function (ArtisanRunnerCommand $command) {
    expect($command->label())->toBeString()->not->toBeEmpty()
        ->and($command->description())->toBeString()->not->toBeEmpty()
        ->and($command->group())->toBeIn(['Inspect', 'Maintain', 'Change data', 'App commands']);
})->with(ArtisanRunnerCommand::cases());

it('confirms before the commands that write data, and only those', function () {
    $writing = array_values(array_filter(ArtisanRunnerCommand::cases(), fn (ArtisanRunnerCommand $c) => $c->changesData()));

    expect($writing)->toBe([ArtisanRunnerCommand::Seed, ArtisanRunnerCommand::MigrateOne, ArtisanRunnerCommand::MigrateAll, ArtisanRunnerCommand::AppCommand]);

    foreach (array_filter($writing, fn (ArtisanRunnerCommand $c) => $c !== ArtisanRunnerCommand::AppCommand) as $command) {
        expect($command->group())->toBe('Change data');
    }
});

it('names the gates that open the page and its app commands', function () {
    expect(ArtisanRunner::GATE)->toBe('artisanRunner')
        ->and(ArtisanRunner::APP_COMMANDS_GATE)->toBe('artisanRunnerAppCommands');
});

it('offers config-show only the config files listed in config', function () {
    config(['artisan-runner.config_show_files' => ['cache', 'queue']]);

    expect(ArtisanRunnerCommand::ConfigShow->argumentOptions())->toBe(['cache', 'queue']);
});

it('takes one argument only for config-show, migrate-one and seed', function () {
    $withArgument = [];

    foreach (ArtisanRunnerCommand::cases() as $command) {
        if ($command->argumentField() !== null) {
            $withArgument[$command->value] = $command->argumentField();
            expect($command->argumentPrefix())->not->toBeEmpty()->and($command->argumentPlaceholder())->not->toBeEmpty();
        }
    }

    ksort($withArgument);

    expect($withArgument)->toBe(['config-show' => 'config', 'migrate-one' => 'migration', 'seed' => 'seeder_classes']);
});

it('offers a fixed list only for config-show, and every entry is a real config file', function () {
    foreach (ArtisanRunnerCommand::cases() as $command) {
        if ($command !== ArtisanRunnerCommand::ConfigShow) {
            expect($command->argumentOptions())->toBeNull();
        }
    }

    $options = ArtisanRunnerCommand::ConfigShow->argumentOptions();

    expect($options)->not->toBeEmpty();
    foreach ($options as $name) {
        expect(config($name))->toBeArray();
    }
});

it('keeps the config files that hold credentials out of config-show', function (string $name) {
    expect(ArtisanRunnerCommand::ConfigShow->argumentOptions())->not->toContain($name);
})->with(['app', 'database', 'filesystems', 'services', 'mail', 'broadcasting', 'reverb', 'ics2', 'sentry', 'auth', 'cds_amendment_matrix']);

it('passes the chosen config name to config:show and masks only that command', function () {
    expect(ArtisanRunnerCommand::ConfigShow->invocations('queue'))->toBe([['config:show', ['config' => 'queue'], false]]);

    $masking = array_filter(ArtisanRunnerCommand::cases(), fn (ArtisanRunnerCommand $c) => $c->masksSecrets());

    expect(array_values($masking))->toBe([ArtisanRunnerCommand::ConfigShow, ArtisanRunnerCommand::AppCommand]);
});

it('gives every command its own bootstrap icon', function () {
    $icons = array_map(fn (ArtisanRunnerCommand $command) => $command->icon(), ArtisanRunnerCommand::cases());

    expect($icons)->each->toStartWith('bi-')
        ->and(array_unique($icons))->toHaveCount(count(ArtisanRunnerCommand::cases()));
});

it('gives every command a hex colour for its icon', function () {
    foreach (ArtisanRunnerCommand::cases() as $command) {
        expect($command->iconColor())->toMatch('/^#[0-9a-f]{6}$/');
    }
});

it('runs every pending migration one batch per migration when running all migrations', function () {
    expect(ArtisanRunnerCommand::MigrateAll->invocations())->toBe([['migrate', ['--step' => true, '--force' => true], false]])
        ->and(ArtisanRunnerCommand::MigrateAll->argumentField())->toBeNull();
});

it('runs the long data-changing and Horizon-server commands in the background', function () {
    $background = array_values(array_filter(ArtisanRunnerCommand::cases(), fn (ArtisanRunnerCommand $c) => $c->runsInBackground()));

    expect($background)->toBe([
        ArtisanRunnerCommand::HorizonTerminate,
        ArtisanRunnerCommand::CronSchedule,
        ArtisanRunnerCommand::Seed,
        ArtisanRunnerCommand::MigrateOne,
        ArtisanRunnerCommand::MigrateAll,
        ArtisanRunnerCommand::AppCommand,
    ]);
});

it('runs the catalog-built command line non-interactively when running an app command', function () {
    expect(ArtisanRunnerCommand::AppCommand->invocations('app:sync 7 --dry-run'))->toBe([['app:sync 7 --dry-run --no-interaction', [], false]]);
});

it('keeps output for the background commands and not the quick reads', function () {
    $keeping = array_values(array_filter(ArtisanRunnerCommand::cases(), fn (ArtisanRunnerCommand $c) => $c->keepsOutput()));

    expect($keeping)->toBe(array_values(array_filter(ArtisanRunnerCommand::cases(), fn (ArtisanRunnerCommand $c) => $c->runsInBackground())))
        ->and(ArtisanRunnerCommand::MigrateStatus->keepsOutput())->toBeFalse()
        ->and(ArtisanRunnerCommand::Seed->keepsOutput())->toBeTrue()
        ->and(ArtisanRunnerCommand::AppCommand->keepsOutput())->toBeTrue();
});

it('seeds each listed seeder in turn, in the order given', function () {
    expect(ArtisanRunnerCommand::Seed->invocations('Nested\\NestedSeeder, CogwheelColumnsSeeder'))->toBe([
        ['db:seed', ['--class' => 'Xee25\\ArtisanRunner\\Tests\\Fixtures\\Seeders\\Nested\\NestedSeeder', '--force' => true], false],
        ['db:seed', ['--class' => 'Xee25\\ArtisanRunner\\Tests\\Fixtures\\Seeders\\CogwheelColumnsSeeder', '--force' => true], false],
    ]);
});
