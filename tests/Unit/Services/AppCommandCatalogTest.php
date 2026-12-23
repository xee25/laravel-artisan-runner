<?php

declare(strict_types=1);

use Xee25\ArtisanRunner\Services\AppCommandCatalog;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Console\Command\Command as SymfonyCommand;

afterEach(fn () => Mockery::close());

// Commands declared in this file count as "the application's own"; a Symfony command from vendor/ does not.
$catalog = function (): AppCommandCatalog {
    $sync = new class extends Command {
        protected $signature = 'app:sync {company : Company id} {ids?* : Extra ids} {--dry-run : Report only} {--date= : Day to sync}';

        protected $description = 'Syncs one company';

        public function handle(): int
        {
            return 0;
        }
    };

    $report = new class extends Command {
        protected $signature = 'app:report';

        protected $description = 'Builds the report';

        public function handle(): int
        {
            return 0;
        }
    };

    $kernel = Mockery::mock(ConsoleKernel::class);
    $kernel->shouldReceive('all')->andReturn([
        'app:sync' => $sync,
        'migrate:fresh' => new SymfonyCommand('migrate:fresh'),
        'app:report' => $report,
    ]);

    return new AppCommandCatalog($kernel, __DIR__);
};

it('lists only the application\'s own commands, sorted, with their signature', function () use ($catalog) {
    expect($catalog()->all())->toBe([
        [
            'name' => 'app:report',
            'description' => 'Builds the report',
            'arguments' => [],
            'options' => [],
        ],
        [
            'name' => 'app:sync',
            'description' => 'Syncs one company',
            'arguments' => [
                ['name' => 'company', 'required' => true, 'description' => 'Company id'],
                ['name' => 'ids', 'required' => false, 'description' => 'Extra ids'],
            ],
            'options' => [
                ['name' => 'dry-run', 'value' => false, 'description' => 'Report only'],
                ['name' => 'date', 'value' => true, 'description' => 'Day to sync'],
            ],
        ],
    ]);
});

it('leaves out the app commands named in the exclusion list', function () use ($catalog) {
    config(['artisan-runner.excluded_app_commands' => ['app:report']]);

    expect(array_column($catalog()->all(), 'name'))->toBe(['app:sync']);
});

it('builds the command line from the signature when the input is valid', function () use ($catalog) {
    expect($catalog()->commandLine('app:sync', ['company' => ' 7 ', 'ids' => '8 9'], ['dry-run' => '1', 'date' => '2026-12-01']))
        ->toBe('app:sync 7 8 9 --dry-run --date=2026-12-01');
});

it('drops empty values and unticked switches when building the command line', function () use ($catalog) {
    expect($catalog()->commandLine('app:sync', ['company' => '7', 'ids' => ''], ['dry-run' => '0', 'date' => '']))->toBe('app:sync 7')
        ->and($catalog()->commandLine('app:report', [], []))->toBe('app:report');
});

it('refuses a command that is not one of the application\'s own', function (string $name) use ($catalog) {
    $catalog()->commandLine($name, [], []);
})->with(['migrate:fresh', 'no:such-command'])->throws(ValidationException::class, 'Choose a command from the list.');

it('refuses a missing required argument', function () use ($catalog) {
    $catalog()->commandLine('app:sync', ['company' => '  '], []);
})->throws(ValidationException::class, 'The company argument is required.');

it('refuses arguments or options the signature does not declare', function (array $arguments, array $options, string $message) use ($catalog) {
    expect(fn () => $catalog()->commandLine('app:sync', $arguments, $options))->toThrow(ValidationException::class, $message);
})->with([
    'unknown argument' => [['company' => '7', 'path' => '/etc'], [], 'Unknown arguments: path.'],
    'unknown option' => [['company' => '7'], ['force' => '1'], 'Unknown options: force.'],
]);
