<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Broadcasting\BroadcastManager;

afterEach(fn () => Mockery::close());

$user = function (int $id, bool $allowed): GenericUser {
    grantRunner($allowed ? ['artisan_runner_execute'] : []);

    return runnerUser($id);
};

// The test app's null broadcaster starts with no channels; load the package's definition onto it.
beforeEach(fn () => require dirname(__DIR__, 3).'/routes/channels.php');

$authorise = function (BroadcastManager $broadcast, GenericUser $user, string $userId): bool {
    $callback = $broadcast->driver()->getChannels()->get('artisan-runner.{userId}');

    return $callback($user, $userId);
};

it('registers the runner channel for the web guard', function () {
    $broadcaster = $this->app->make(BroadcastManager::class)->driver();
    $options = (fn () => $this->channelOptions)->call($broadcaster);

    expect($broadcaster->getChannels()->has('artisan-runner.{userId}'))->toBeTrue()
        ->and($options['artisan-runner.{userId}'] ?? null)->toBe(['guards' => ['web']]);
});

it('lets a permitted user listen on their own runner channel', function () use ($user, $authorise) {
    config(['artisan-runner.enabled' => true]);

    expect($authorise($this->app->make(BroadcastManager::class), $user(7, true), '7'))->toBeTrue();
});

it('refuses another user\'s runner channel', function () use ($user, $authorise) {
    config(['artisan-runner.enabled' => true]);

    expect($authorise($this->app->make(BroadcastManager::class), $user(7, true), '8'))->toBeFalse();
});

it('refuses a user without the runner permission', function () use ($user, $authorise) {
    config(['artisan-runner.enabled' => true]);

    expect($authorise($this->app->make(BroadcastManager::class), $user(7, false), '7'))->toBeFalse();
});

it('refuses everyone when the runner is switched off', function () use ($user, $authorise) {
    config(['artisan-runner.enabled' => false]);

    expect($authorise($this->app->make(BroadcastManager::class), $user(7, true), '7'))->toBeFalse();
});
