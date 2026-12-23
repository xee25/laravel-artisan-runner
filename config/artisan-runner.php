<?php

declare(strict_types=1);

return [

    // Off unless the application opts in: the page runs commands that change data.
    'enabled' => (bool) env('ARTISAN_RUNNER_ENABLED', false),

    // The URL the page is served at.
    'path' => env('ARTISAN_RUNNER_PATH', 'artisan-runner'),

    // Middleware on every runner route; authentication belongs here, the runner's own gate runs after it.
    'middleware' => ['web', 'auth'],

];
