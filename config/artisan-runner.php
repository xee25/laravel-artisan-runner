<?php

declare(strict_types=1);

return [

    // Off unless the application opts in: the page runs commands that change data.
    'enabled' => (bool) env('ARTISAN_RUNNER_ENABLED', false),

    // The URL the page is served at.
    'path' => env('ARTISAN_RUNNER_PATH', 'artisan-runner'),

    // Middleware on every runner route; authentication belongs here, the runner's gates run after it.
    'middleware' => ['web', 'auth'],

    // The guard whose user runs commands; null uses the application's default guard.
    'guard' => null,

    // Where the run history is stored; null uses the default connection.
    'database' => [
        'connection' => env('ARTISAN_RUNNER_DB_CONNECTION'),
    ],

    // Background runs (seeders, migrations, app commands). Give the worker a retry_after longer than job.timeout.
    'queue' => [
        'connection' => env('ARTISAN_RUNNER_QUEUE_CONNECTION'),
        'name' => env('ARTISAN_RUNNER_QUEUE', 'artisan-runner'),
    ],

    'job' => [
        // Seconds one background command, or one seeder of a seed run, may run.
        'timeout' => (int) env('ARTISAN_RUNNER_JOB_TIMEOUT', 300),
        // A queued job that has not started within this many minutes is not started at all.
        'expire_after_minutes' => (int) env('ARTISAN_RUNNER_JOB_EXPIRES', 60),
    ],

    // Built-in commands not offered, by key (see the Run a command list). Horizon and Spatie Permission commands appear only when installed.
    'disabled_commands' => ['horizon-terminate'],

    // Config files config:show may print. Leave out any whose values include credentials (database, mail, services...).
    'config_show_files' => ['artisan-runner', 'cache', 'cors', 'hashing', 'logging', 'queue', 'session', 'view'],

    // App commands never offered, by name (for example a daemon that never exits).
    'excluded_app_commands' => [],

    'seeders' => [
        'path' => null,
        'namespace' => 'Database\\Seeders\\',
    ],

    'migrations' => [
        'path' => null,
    ],

    // Live updates over Laravel Echo and Reverb or Pusher. While off, the page polls for a run's progress.
    'broadcasting' => [
        'enabled' => (bool) env('ARTISAN_RUNNER_BROADCASTING', false),
        'key' => env('REVERB_APP_KEY', env('PUSHER_APP_KEY')),
        'host' => env('REVERB_HOST', env('PUSHER_HOST', '127.0.0.1')),
        'port' => (int) env('REVERB_PORT', env('PUSHER_PORT', 8080)),
        'scheme' => env('REVERB_SCHEME', env('PUSHER_SCHEME', 'http')),
        'path' => env('ARTISAN_RUNNER_BROADCAST_PATH', ''),
    ],

    // Optional header links back into the application.
    'back_url' => null,
    'logout_url' => null,

];
