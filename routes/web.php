<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Xee25\ArtisanRunner\Http\Controllers\ArtisanRunnerController;
use Xee25\ArtisanRunner\Http\Middleware\ArtisanRunnerAccess;
use Xee25\ArtisanRunner\Http\Middleware\ArtisanRunnerEnabled;

// Not found unless enabled, then the application's own middleware, then the runner's gate.
Route::prefix((string) config('artisan-runner.path', 'artisan-runner'))
    ->middleware([ArtisanRunnerEnabled::class, ...(array) config('artisan-runner.middleware', ['web', 'auth']), ArtisanRunnerAccess::class])
    ->group(function (): void {
        Route::get('/', [ArtisanRunnerController::class, 'index'])->name('artisan-runner.index');
        Route::post('run', [ArtisanRunnerController::class, 'run'])->middleware('throttle:6,1')->name('artisan-runner.run');
        Route::post('app-command', [ArtisanRunnerController::class, 'runAppCommand'])->middleware('throttle:6,1')->name('artisan-runner.app-command');
        Route::get('runs/{run}', [ArtisanRunnerController::class, 'status'])->whereNumber('run')->name('artisan-runner.runs.status');
        Route::post('runs/{run}/cancel', [ArtisanRunnerController::class, 'cancel'])->whereNumber('run')->middleware('throttle:6,1')->name('artisan-runner.runs.cancel');
    });
