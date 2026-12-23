<?php

declare(strict_types=1);

use Xee25\ArtisanRunner\Enums\ArtisanRunnerCommand;
use Xee25\ArtisanRunner\Repositories\Contracts\ArtisanRunnerRunRepositoryInterface;
use Xee25\ArtisanRunner\Services\ArtisanRunnerService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Process\Factory as ProcessFactory;
use Psr\Log\LoggerInterface;

afterEach(function () {
    CarbonImmutable::setTestNow();
    Mockery::close();
});

it('runs the command, captures its output and logs who ran it', function () {
    CarbonImmutable::setTestNow('2026-10-05 10:00:00');

    $kernel = Mockery::mock(ConsoleKernel::class);
    $kernel->shouldReceive('call')->once()->with('queue:restart', [])->andReturn(0);
    $kernel->shouldReceive('output')->once()->andReturn('Broadcasting queue restart signal.');

    $logger = Mockery::mock(LoggerInterface::class);
    $logger->shouldReceive('info')->once()->with('artisan_runner.executed', Mockery::on(
        fn (array $context) => $context['user_id'] === 7
            && $context['command'] === 'queue-restart'
            && $context['argument'] === null
            && $context['exit_code'] === 0
            && $context['host'] !== ''
    ));

    $result = (new ArtisanRunnerService($kernel, new ProcessFactory(), $logger, Mockery::spy(ArtisanRunnerRunRepositoryInterface::class)))->run(ArtisanRunnerCommand::QueueRestart, null, 7);

    expect($result->exitCode)->toBe(0)
        ->and($result->output)->toBe('Broadcasting queue restart signal.')
        ->and($result->truncated)->toBeFalse()
        ->and($result->host)->not->toBe('')
        ->and($result->ranAt->toDateTimeString())->toBe('2026-10-05 10:00:00')
        ->and($result->durationMs)->toBeGreaterThanOrEqual(0);
});

it('runs a multi-step command in order and joins the output', function () {
    $kernel = Mockery::mock(ConsoleKernel::class);
    $kernel->shouldReceive('call')->times(6)->andReturn(0);
    $kernel->shouldReceive('output')->times(6)->andReturn('a', 'b', 'c', 'd', 'e', 'f');

    $logger = Mockery::mock(LoggerInterface::class);
    $logger->shouldReceive('info')->once();

    $result = (new ArtisanRunnerService($kernel, new ProcessFactory(), $logger, Mockery::spy(ArtisanRunnerRunRepositoryInterface::class)))->run(ArtisanRunnerCommand::CacheRefresh, null, 1);

    expect($result->output)->toBe('abcdef')->and($result->exitCode)->toBe(0);
});

it('stops at the first failing step and reports its exit code', function () {
    $kernel = Mockery::mock(ConsoleKernel::class);
    $kernel->shouldReceive('call')->once()->with('config:clear', [])->andReturn(0);
    $kernel->shouldReceive('call')->once()->with('route:clear', [])->andReturn(1);
    $kernel->shouldReceive('output')->twice()->andReturn('cleared', 'boom');

    $logger = Mockery::mock(LoggerInterface::class);
    $logger->shouldReceive('info')->once()->with('artisan_runner.executed', Mockery::on(fn (array $c) => $c['exit_code'] === 1));

    $result = (new ArtisanRunnerService($kernel, new ProcessFactory(), $logger, Mockery::spy(ArtisanRunnerRunRepositoryInterface::class)))->run(ArtisanRunnerCommand::CacheRefresh, null, 1);

    expect($result->exitCode)->toBe(1)->and($result->output)->toBe('clearedboom');
});

it('treats a failed horizon:terminate as success', function () {
    $kernel = Mockery::mock(ConsoleKernel::class);
    $kernel->shouldReceive('call')->once()->with('horizon:terminate', [])->andReturn(1);
    $kernel->shouldReceive('output')->once()->andReturn('Failed to find any master supervisors.');

    $logger = Mockery::mock(LoggerInterface::class);
    $logger->shouldReceive('info')->once();

    $result = (new ArtisanRunnerService($kernel, new ProcessFactory(), $logger, Mockery::spy(ArtisanRunnerRunRepositoryInterface::class)))->run(ArtisanRunnerCommand::HorizonTerminate, null, 1);

    expect($result->exitCode)->toBe(0)->and($result->output)->toBe('Failed to find any master supervisors.');
});

it('passes the namespaced seeder class and force flag to db:seed and logs the seeder', function () {
    $kernel = Mockery::mock(ConsoleKernel::class);
    $kernel->shouldReceive('call')->once()
        ->with('db:seed', ['--class' => 'Xee25\\ArtisanRunner\\Tests\\Fixtures\\Seeders\\CogwheelColumnsSeeder', '--force' => true])
        ->andReturn(0);
    $kernel->shouldReceive('output')->once()->andReturn('Seeding done.');

    $logger = Mockery::mock(LoggerInterface::class);
    $logger->shouldReceive('info')->once()->with('artisan_runner.executed', Mockery::on(
        fn (array $c) => $c['argument'] === 'CogwheelColumnsSeeder' && $c['command'] === 'seed'
    ));

    $result = (new ArtisanRunnerService($kernel, new ProcessFactory(), $logger, Mockery::spy(ArtisanRunnerRunRepositoryInterface::class)))->run(ArtisanRunnerCommand::Seed, 'CogwheelColumnsSeeder', 3);

    expect($result->argument)->toBe('CogwheelColumnsSeeder');
});

it('masks credential-looking values in config-show output and leaves the rest', function () {
    $lines = [
        '  queue ............................................................ ',
        '  default .......................................................... sync',
        '  connections ⇁ sqs ⇁ key ........................................... AKIAREALACCESSKEY',
        '  connections ⇁ sqs ⇁ secret ........................................ s3cr3t-value',
        '  connections ⇁ sqs ⇁ queue ......................................... default',
        '  connections ⇁ redis ⇁ retry_after ................................. 90',
        '  failed ⇁ webhook ⇁ target ......................................... https://hooks.example.test/T0/B0/XYZ',
    ];

    $kernel = Mockery::mock(ConsoleKernel::class);
    $kernel->shouldReceive('call')->once()->with('config:show', ['config' => 'queue'])->andReturn(0);
    $kernel->shouldReceive('output')->once()->andReturn(implode(PHP_EOL, $lines));

    $logger = Mockery::mock(LoggerInterface::class);
    $logger->shouldReceive('info')->once();

    $result = (new ArtisanRunnerService($kernel, new ProcessFactory(), $logger, Mockery::spy(ArtisanRunnerRunRepositoryInterface::class)))->run(ArtisanRunnerCommand::ConfigShow, 'queue', 1);

    expect($result->output)
        ->not->toContain('AKIAREALACCESSKEY')
        ->not->toContain('s3cr3t-value')
        ->not->toContain('hooks.example.test')
        ->toContain('connections ⇁ sqs ⇁ key')
        ->toContain('********')
        ->toContain('sync')
        ->toContain('retry_after')
        ->toContain('90');
    expect(substr_count($result->output, '********'))->toBe(3);
});

it('does not mask the output of the other commands', function () {
    $kernel = Mockery::mock(ConsoleKernel::class);
    $kernel->shouldReceive('call')->once()->andReturn(0);
    $kernel->shouldReceive('output')->once()->andReturn('  Application Key ............ base64:plainvalue');

    $logger = Mockery::mock(LoggerInterface::class);
    $logger->shouldReceive('info')->once();

    $result = (new ArtisanRunnerService($kernel, new ProcessFactory(), $logger, Mockery::spy(ArtisanRunnerRunRepositoryInterface::class)))->run(ArtisanRunnerCommand::About, null, 1);

    expect($result->output)->toContain('base64:plainvalue')->not->toContain('********');
});

it('runs the cron listing as a plain process and never calls artisan', function () {
    $process = new ProcessFactory();
    $process->fake(['*' => $process->result('*/2 * * * * cd /var/www/html && php artisan ens:fetch_outcomes')]);

    $kernel = Mockery::mock(ConsoleKernel::class);
    $kernel->shouldNotReceive('call');
    $kernel->shouldNotReceive('output');

    $logger = Mockery::mock(LoggerInterface::class);
    $logger->shouldReceive('info')->once()->with('artisan_runner.executed', Mockery::on(
        fn (array $c) => $c['command'] === 'cron-schedule' && $c['exit_code'] === 0
    ));

    $result = (new ArtisanRunnerService($kernel, $process, $logger, Mockery::spy(ArtisanRunnerRunRepositoryInterface::class)))->run(ArtisanRunnerCommand::CronSchedule, null, 1);

    expect($result->exitCode)->toBe(0)->and($result->output)->toContain('*/2 * * * * cd /var/www/html')->toContain('ens:fetch_outcomes');
    $process->assertRan(fn ($pending) => $pending->command === ['crontab', '-l']);
});

it('shows crontab error text and its exit code when there is no crontab to read', function () {
    $process = new ProcessFactory();
    $process->fake(['*' => $process->result('', 'no crontab for apache', 1)]);

    $kernel = Mockery::mock(ConsoleKernel::class);

    $logger = Mockery::mock(LoggerInterface::class);
    $logger->shouldReceive('info')->once();

    $result = (new ArtisanRunnerService($kernel, $process, $logger, Mockery::spy(ArtisanRunnerRunRepositoryInterface::class)))->run(ArtisanRunnerCommand::CronSchedule, null, 1);

    expect($result->exitCode)->toBe(1)->and($result->output)->toContain('no crontab for apache');
});

it('lays the output out for the requested width and puts the environment back', function () {
    $before = getenv('COLUMNS');
    $seen = null;

    $kernel = Mockery::mock(ConsoleKernel::class);
    $kernel->shouldReceive('call')->once()->andReturnUsing(function () use (&$seen) {
        $seen = getenv('COLUMNS');

        return 0;
    });
    $kernel->shouldReceive('output')->once()->andReturn('');

    $logger = Mockery::mock(LoggerInterface::class);
    $logger->shouldReceive('info')->once();

    (new ArtisanRunnerService($kernel, new ProcessFactory(), $logger, Mockery::spy(ArtisanRunnerRunRepositoryInterface::class)))->run(ArtisanRunnerCommand::About, null, 1, 150);

    expect($seen)->toBe('150')->and(getenv('COLUMNS'))->toBe($before);
});

it('puts the width back even when the command throws', function () {
    $before = getenv('COLUMNS');

    $kernel = Mockery::mock(ConsoleKernel::class);
    $kernel->shouldReceive('call')->once()->andThrow(new RuntimeException('boom'));
    $kernel->shouldReceive('output')->andReturn('');

    $logger = Mockery::mock(LoggerInterface::class);
    $logger->shouldReceive('info')->once();

    expect(fn () => (new ArtisanRunnerService($kernel, new ProcessFactory(), $logger, Mockery::spy(ArtisanRunnerRunRepositoryInterface::class)))->run(ArtisanRunnerCommand::About, null, 1, 90))
        ->toThrow(RuntimeException::class);
    expect(getenv('COLUMNS'))->toBe($before);
});

it('leaves the width alone when none is requested', function () {
    $before = getenv('COLUMNS');
    $seen = 'unset';

    $kernel = Mockery::mock(ConsoleKernel::class);
    $kernel->shouldReceive('call')->once()->andReturnUsing(function () use (&$seen) {
        $seen = getenv('COLUMNS');

        return 0;
    });
    $kernel->shouldReceive('output')->once()->andReturn('');

    $logger = Mockery::mock(LoggerInterface::class);
    $logger->shouldReceive('info')->once();

    (new ArtisanRunnerService($kernel, new ProcessFactory(), $logger, Mockery::spy(ArtisanRunnerRunRepositoryInterface::class)))->run(ArtisanRunnerCommand::About, null, 1);

    expect($seen)->toBe($before);
});

it('still logs the run when a command throws, and lets the exception through', function () {
    $kernel = Mockery::mock(ConsoleKernel::class);
    $kernel->shouldReceive('call')->once()->with('db:seed', Mockery::type('array'))->andThrow(new RuntimeException('seeder died'));
    $kernel->shouldReceive('output')->andReturn('');

    $logger = Mockery::mock(LoggerInterface::class);
    $logger->shouldReceive('info')->once()->with('artisan_runner.executed', Mockery::on(
        fn (array $c) => $c['user_id'] === 3 && $c['completed'] === false && $c['exit_code'] === null && $c['argument'] === 'SomeSeeder'
    ));

    expect(fn () => (new ArtisanRunnerService($kernel, new ProcessFactory(), $logger, Mockery::spy(ArtisanRunnerRunRepositoryInterface::class)))->run(ArtisanRunnerCommand::Seed, 'SomeSeeder', 3))
        ->toThrow(RuntimeException::class, 'seeder died');
});

it('cuts output past 200000 characters and flags it', function (int $length, bool $truncated) {
    $kernel = Mockery::mock(ConsoleKernel::class);
    $kernel->shouldReceive('call')->once()->andReturn(0);
    $kernel->shouldReceive('output')->once()->andReturn(str_repeat('x', $length));

    $logger = Mockery::mock(LoggerInterface::class);
    $logger->shouldReceive('info')->once();

    $result = (new ArtisanRunnerService($kernel, new ProcessFactory(), $logger, Mockery::spy(ArtisanRunnerRunRepositoryInterface::class)))->run(ArtisanRunnerCommand::About, null, 1);

    expect(mb_strlen($result->output))->toBe(min($length, 200000))->and($result->truncated)->toBe($truncated);
})->with([
    'under the cap' => [199999, false],
    'at the cap' => [200000, false],
    'one over the cap' => [200001, true],
    'empty output' => [0, false],
]);

it('saves each run to the history with who ran it', function () {
    CarbonImmutable::setTestNow('2026-11-27 10:00:00');
    $kernel = Mockery::mock(ConsoleKernel::class);
    $kernel->shouldReceive('call')->once()->andReturn(0);
    $kernel->shouldReceive('output')->once()->andReturn('done');
    $logger = Mockery::mock(LoggerInterface::class);
    $logger->shouldReceive('info')->once();
    $runs = Mockery::mock(ArtisanRunnerRunRepositoryInterface::class);
    $runs->shouldReceive('record')->once()->with(Mockery::on(
        fn (array $run) => $run['user_id'] === 7
            && $run['email'] === 'dev@example.com'
            && $run['command'] === 'queue-restart'
            && $run['argument'] === null
            && $run['completed'] === true
            && $run['exit_code'] === 0
            && $run['host'] !== ''
            && $run['ran_at'] === '2026-11-27 10:00:00'
    ));

    (new ArtisanRunnerService($kernel, new ProcessFactory(), $logger, $runs))
        ->run(ArtisanRunnerCommand::QueueRestart, null, 7, null, 'dev@example.com');
});

it('saves a run that threw part-way as not finished and still rethrows', function () {
    $kernel = Mockery::mock(ConsoleKernel::class);
    $kernel->shouldReceive('call')->once()->andThrow(new RuntimeException('seeder died'));
    $kernel->shouldReceive('output')->once()->andReturn('Seeding: UsersSeeder');
    $logger = Mockery::mock(LoggerInterface::class);
    $logger->shouldReceive('info')->once();
    $runs = Mockery::mock(ArtisanRunnerRunRepositoryInterface::class);
    $runs->shouldReceive('record')->once()->with(Mockery::on(
        fn (array $run) => $run['completed'] === false
            && $run['exit_code'] === null
            && $run['output'] === 'Seeding: UsersSeeder' . PHP_EOL . 'seeder died'
    ));

    expect(fn () => (new ArtisanRunnerService($kernel, new ProcessFactory(), $logger, $runs))
        ->run(ArtisanRunnerCommand::Seed, 'UsersSeeder', 7, null, 'dev@example.com'))
        ->toThrow(RuntimeException::class, 'seeder died');
});

it('logs and carries on when the history cannot be saved', function () {
    $kernel = Mockery::mock(ConsoleKernel::class);
    $kernel->shouldReceive('call')->once()->andReturn(0);
    $kernel->shouldReceive('output')->once()->andReturn('done');
    $logger = Mockery::mock(LoggerInterface::class);
    $logger->shouldReceive('info')->once();
    $logger->shouldReceive('error')->once()->with('artisan_runner.history_failed', Mockery::on(
        fn (array $context) => $context['message'] === 'table missing' && $context['command'] === 'queue-restart'
    ));
    $runs = Mockery::mock(ArtisanRunnerRunRepositoryInterface::class);
    $runs->shouldReceive('record')->once()->andThrow(new RuntimeException('table missing'));

    $result = (new ArtisanRunnerService($kernel, new ProcessFactory(), $logger, $runs))
        ->run(ArtisanRunnerCommand::QueueRestart, null, 7, null, 'dev@example.com');

    expect($result->exitCode)->toBe(0)->and($result->output)->toBe('done');
});

it('reads the latest runs from the history when asked for recent runs', function () {
    $runs = Mockery::mock(ArtisanRunnerRunRepositoryInterface::class);
    $runs->shouldReceive('latest')->once()->with(50)->andReturn([]);

    $service = new ArtisanRunnerService(Mockery::mock(ConsoleKernel::class), new ProcessFactory(), Mockery::mock(LoggerInterface::class), $runs);

    expect($service->recentRuns())->toBe([]);
});

it('returns no runs and logs when the history cannot be read', function () {
    $logger = Mockery::mock(LoggerInterface::class);
    $logger->shouldReceive('error')->once()->with('artisan_runner.history_unavailable', ['message' => 'table missing']);
    $runs = Mockery::mock(ArtisanRunnerRunRepositoryInterface::class);
    $runs->shouldReceive('latest')->once()->andThrow(new RuntimeException('table missing'));

    $service = new ArtisanRunnerService(Mockery::mock(ConsoleKernel::class), new ProcessFactory(), $logger, $runs);

    expect($service->recentRuns())->toBe([]);
});

it('finishes the queued row with the output instead of adding a new one when given a run id', function () {
    $kernel = Mockery::mock(ConsoleKernel::class);
    $kernel->shouldReceive('call')->once()->andReturn(0);
    $kernel->shouldReceive('output')->once()->andReturn('Seeded.');
    $logger = Mockery::mock(LoggerInterface::class);
    $logger->shouldReceive('info')->once();
    $runs = Mockery::mock(ArtisanRunnerRunRepositoryInterface::class);
    $runs->shouldNotReceive('record');
    $runs->shouldReceive('finish')->once()->with(41, Mockery::on(
        fn (array $outcome) => $outcome['completed'] === true
            && $outcome['exit_code'] === 0
            && $outcome['output'] === 'Seeded.'
            && $outcome['truncated'] === false
            && $outcome['host'] !== ''
    ))->andReturn(true);

    (new ArtisanRunnerService($kernel, new ProcessFactory(), $logger, $runs))
        ->run(ArtisanRunnerCommand::Seed, 'CogwheelColumnsSeeder', 7, null, 'dev@example.com', 41);
});

it('keeps no output for a quick read command, only the run itself', function () {
    $kernel = Mockery::mock(ConsoleKernel::class);
    $kernel->shouldReceive('call')->once()->andReturn(0);
    $kernel->shouldReceive('output')->once()->andReturn(str_repeat('migration line', 1000));
    $logger = Mockery::mock(LoggerInterface::class);
    $logger->shouldReceive('info')->once();
    $runs = Mockery::mock(ArtisanRunnerRunRepositoryInterface::class);
    $runs->shouldReceive('record')->once()->with(Mockery::on(
        fn (array $run) => $run['command'] === 'migrate-status'
            && $run['completed'] === true
            && $run['output'] === null
            && $run['truncated'] === false
    ));

    $result = (new ArtisanRunnerService($kernel, new ProcessFactory(), $logger, $runs))
        ->run(ArtisanRunnerCommand::MigrateStatus, null, 7, null, 'dev@example.com');

    expect($result->output)->toStartWith('migration line');
});
