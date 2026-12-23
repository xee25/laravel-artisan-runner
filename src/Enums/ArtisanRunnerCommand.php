<?php

declare(strict_types=1);

namespace Xee25\ArtisanRunner\Enums;

use Xee25\ArtisanRunner\Exceptions\ArtisanRunnerException;
use Xee25\ArtisanRunner\Support\Paths;

// The only commands the page runs: the caller picks a case, never a command name; the arguments it takes are validated against fixed lists.

enum ArtisanRunnerCommand: string
{
    // Declaration order is display order: the page lists each group's cases as they appear here.
    case CacheRefresh = 'cache-refresh';
    case QueueRestart = 'queue-restart';
    case PermissionCacheReset = 'permission-cache-reset';
    case HorizonTerminate = 'horizon-terminate';
    case MigrateStatus = 'migrate-status';
    case CronSchedule = 'cron-schedule';
    case ScheduleList = 'schedule-list';
    case ChannelList = 'channel-list';
    case RouteList = 'route-list';
    case ConfigShow = 'config-show';
    case HorizonStatus = 'horizon-status';
    case About = 'about';
    case Seed = 'seed';
    case MigrateOne = 'migrate-one';
    case MigrateAll = 'migrate-all';
    case AppCommand = 'app-command';

    // Seed's argument to invocations() names its seeders in run order, joined by this.
    public const SEEDER_SEPARATOR = ', ';

    /** Whether it runs as a plain process (argv, no shell) instead of an artisan command. */
    public function runsAsProcess(): bool
    {
        return $this === self::CronSchedule;
    }

    // Runs in a queue job: long runs, and commands that must run on the server the queue workers run on.
    public function runsInBackground(): bool
    {
        return in_array($this, [self::Seed, self::MigrateOne, self::MigrateAll, self::HorizonTerminate, self::CronSchedule, self::AppCommand], true);
    }

    // Seeders, migrations, app commands and the other background runs keep their output to reopen from history; quick reads are easy to rerun.
    public function keepsOutput(): bool
    {
        return $this->runsInBackground();
    }

    // Offered only when not switched off in config, and when the package it needs is installed.
    public function enabled(): bool
    {
        if (in_array($this->value, (array) config('artisan-runner.disabled_commands', []), true)) {
            return false;
        }

        return match ($this) {
            self::HorizonTerminate, self::HorizonStatus => class_exists('Laravel\\Horizon\\Horizon'),
            self::PermissionCacheReset => class_exists('Spatie\\Permission\\PermissionRegistrar'),
            default => true,
        };
    }

    /** @return array<int, self> */
    public static function available(): array
    {
        // AppCommand has its own card, so it never appears in, or is accepted by, the command picker.
        return array_values(array_filter(self::cases(), fn (self $command) => $command->enabled() && $command !== self::AppCommand));
    }

    /** The request field carrying this command's one free-text argument, or null when it takes none. */
    public function argumentField(): ?string
    {
        return match ($this) {
            self::Seed => 'seeder_classes',
            self::MigrateOne => 'migration',
            self::ConfigShow => 'config',
            default => null,
        };
    }

    /**
     * The only values a command's argument may take, shown as a dropdown; null when it is free text.
     * Config files whose values include credentials (database, filesystems, services, mail, app...)
     * are deliberately absent.
     *
     * @return array<int, string>|null
     */
    public function argumentOptions(): ?array
    {
        return match ($this) {
            self::ConfigShow => array_values((array) config('artisan-runner.config_show_files', [])),
            default => null,
        };
    }

    /** Whether the output is run through the secret masker, because the command can print config values. */
    public function masksSecrets(): bool
    {
        return $this === self::ConfigShow || $this === self::AppCommand;
    }

    /** Fixed text the page shows in front of the argument input. */
    public function argumentPrefix(): string
    {
        return match ($this) {
            self::Seed => Paths::seederNamespace(),
            self::MigrateOne => 'migrations/',
            self::ConfigShow => 'config:show',
            default => '',
        };
    }

    public function argumentPlaceholder(): string
    {
        return match ($this) {
            self::Seed => 'DatabaseSeeder',
            self::MigrateOne => '2026_10_05_120000_add_example_column',
            self::ConfigShow => 'Choose a config file',
            default => '',
        };
    }

    /** Whether running it writes data, which the page confirms before submitting. */
    public function changesData(): bool
    {
        return $this === self::Seed || $this === self::MigrateOne || $this === self::MigrateAll || $this === self::AppCommand;
    }

    /** The heading the page groups this command under. */
    public function group(): string
    {
        return match ($this) {
            self::MigrateStatus, self::ScheduleList, self::CronSchedule, self::About, self::ChannelList, self::RouteList, self::ConfigShow, self::HorizonStatus => 'Inspect',
            self::CacheRefresh, self::QueueRestart, self::PermissionCacheReset, self::HorizonTerminate => 'Maintain',
            self::MigrateOne, self::MigrateAll, self::Seed => 'Change data',
            self::AppCommand => 'App commands',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::CacheRefresh => 'Refresh caches',
            self::QueueRestart => 'Restart queue workers',
            self::PermissionCacheReset => 'Reset permission cache',
            self::HorizonTerminate => 'Restart Horizon',
            self::HorizonStatus => 'Horizon status',
            self::MigrateStatus => 'Migration status',
            self::MigrateOne => 'Run one migration',
            self::MigrateAll => 'Run all migrations',
            self::ScheduleList => 'List scheduled tasks',
            self::CronSchedule => 'Cron schedule',
            self::About => 'Application info',
            self::ChannelList => 'List broadcast channels',
            self::RouteList => 'List routes',
            self::ConfigShow => 'Show a config file',
            self::Seed => 'Run seeders',
            self::AppCommand => 'App command',
        };
    }

    // A Bootstrap Icons class (the runner page loads bootstrap-icons 1.11.3).
    public function icon(): string
    {
        return match ($this) {
            self::CacheRefresh => 'bi-arrow-repeat',
            self::QueueRestart => 'bi-arrow-clockwise',
            self::PermissionCacheReset => 'bi-shield-lock',
            self::HorizonTerminate => 'bi-stop-circle',
            self::HorizonStatus => 'bi-activity',
            self::MigrateStatus => 'bi-database-check',
            self::MigrateOne => 'bi-database-up',
            self::MigrateAll => 'bi-database-gear',
            self::ScheduleList => 'bi-clock',
            self::CronSchedule => 'bi-calendar-week',
            self::About => 'bi-info-circle',
            self::ChannelList => 'bi-broadcast',
            self::RouteList => 'bi-signpost-split',
            self::ConfigShow => 'bi-sliders',
            self::Seed => 'bi-database-add',
            self::AppCommand => 'bi-box-seam',
        };
    }

    public function iconColor(): string
    {
        return match ($this) {
            self::CacheRefresh => '#22d3ee',
            self::QueueRestart => '#38bdf8',
            self::PermissionCacheReset => '#a78bfa',
            self::HorizonTerminate => '#f87171',
            self::HorizonStatus => '#8b5cf6',
            self::MigrateStatus => '#4ade80',
            self::MigrateOne => '#fb923c',
            self::MigrateAll => '#f43f5e',
            self::ScheduleList => '#facc15',
            self::CronSchedule => '#f472b6',
            self::About => '#60a5fa',
            self::ChannelList => '#2dd4bf',
            self::RouteList => '#c084fc',
            self::ConfigShow => '#fbbf24',
            self::Seed => '#f97316',
            self::AppCommand => '#a3e635',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::CacheRefresh => 'Clears config, route, view, event and compiled caches, then rebuilds the config cache. The file caches are per server: only the server that handles this click is refreshed.',
            self::QueueRestart => 'Signals queue workers to restart once their current job finishes.',
            self::PermissionCacheReset => 'Clears the cached roles and permissions, so a permission just granted or removed takes effect now.',
            self::HorizonTerminate => 'Terminates the Horizon master so its supervisor restarts it.',
            self::HorizonStatus => 'Shows whether Horizon is running, paused or inactive.',
            self::MigrateStatus => 'Lists every migration and whether it has run.',
            self::MigrateOne => 'Runs one pending migration file with --force. It changes the database schema.',
            self::MigrateAll => 'Runs every pending migration with --step --force, each in its own batch. It changes the database schema.',
            self::ScheduleList => 'Lists the scheduled tasks the application defines. The servers run them from cron, so see Cron schedule for what actually runs.',
            self::CronSchedule => 'Shows the crontab (crontab -l) on the server the queue workers run on: the schedule actually run.',
            self::About => 'Shows the Laravel version, environment and drivers in use.',
            self::ChannelList => 'Lists the private broadcast channels registered in routes/channels.php.',
            self::RouteList => 'Lists every registered route with its method, URI, name and action.',
            self::ConfigShow => 'Shows the loaded values of one config file. Only low-risk files are listed, and anything that looks like a secret is masked.',
            self::Seed => 'Runs the chosen seeders with --force, top to bottom, stopping at the first that fails. Seeders write data.',
            self::AppCommand => 'Runs one artisan command defined in this application, with the arguments and options its signature declares.',
        };
    }

    /**
     * @return array<int, array{0: string, 1: array<int|string, mixed>, 2: bool}>
     *         [artisan name, parameters, whether a non-zero exit is tolerated]; for a case that
     *         runsAsProcess(), [binary, argv list, tolerated]
     */
    public function invocations(?string $argument = null): array
    {
        return match ($this) {
            // Clears first, config:cache last, as a deploy does; the application cache itself is left alone.
            self::CacheRefresh => [
                ['config:clear', [], false],
                ['route:clear', [], false],
                ['view:clear', [], false],
                ['event:clear', [], false],
                ['clear-compiled', [], false],
                ['config:cache', [], false],
            ],
            self::QueueRestart => [['queue:restart', [], false]],
            self::PermissionCacheReset => [['permission:cache-reset', [], false]],
            // Tolerated: Horizon may not be running.
            self::HorizonTerminate => [['horizon:terminate', [], true]],
            self::HorizonStatus => [['horizon:status', [], false]],
            self::MigrateStatus => [['migrate:status', [], false]],
            self::MigrateOne => [[
                'migrate',
                ['--path' => Paths::migrations().'/'.($argument ?? throw ArtisanRunnerException::argumentRequired()).'.php', '--realpath' => true, '--force' => true],
                false,
            ]],
            self::MigrateAll => [['migrate', ['--step' => true, '--force' => true], false]],
            self::ScheduleList => [['schedule:list', [], false]],
            // Not artisan: the one command that runs as a plain process, argv only, never through a shell.
            self::CronSchedule => [['crontab', ['-l'], false]],
            self::About => [['about', [], false]],
            self::ChannelList => [['channel:list', [], false]],
            self::RouteList => [['route:list', [], false]],
            self::ConfigShow => [['config:show', ['config' => $argument ?? throw ArtisanRunnerException::argumentRequired()], false]],
            // The command line is built by AppCommandCatalog from the command's own signature, never typed.
            self::AppCommand => [[($argument ?? throw ArtisanRunnerException::argumentRequired()) . ' --no-interaction', [], false]],
            self::Seed => array_map(
                fn (string $seeder) => ['db:seed', ['--class' => Paths::seederNamespace().$seeder, '--force' => true], false],
                explode(trim(self::SEEDER_SEPARATOR), str_replace(' ', '', $argument ?? throw ArtisanRunnerException::argumentRequired())),
            ),
        };
    }
}
