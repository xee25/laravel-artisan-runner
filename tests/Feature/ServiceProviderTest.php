<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;

it('is switched off until the application opts in', function () {
    expect(config('artisan-runner.enabled'))->toBeFalse()
        ->and(config('artisan-runner.path'))->toBe('artisan-runner')
        ->and(config('artisan-runner.middleware'))->toBe(['web', 'auth']);
});

it('publishes its configuration when installed', function () {
    $published = config_path('artisan-runner.php');
    File::delete($published);

    $this->artisan('artisan-runner:install')->assertSuccessful();

    expect(File::exists($published))->toBeTrue();
    File::delete($published);
});
