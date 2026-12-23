<?php

declare(strict_types=1);

use Xee25\ArtisanRunner\Http\Requests\RunAppCommandRequest;
use Illuminate\Support\Facades\Validator;
use Xee25\ArtisanRunner\ArtisanRunner;

afterEach(fn () => Mockery::close());

$actingWith = function (array $permissions): void {
    grantRunner($permissions);
    test()->actingAs(runnerUser(), 'web');
};

it('authorizes only a signed-in user with both runner permissions while the runner is enabled', function (bool $enabled, array $permissions, bool $allowed) use ($actingWith) {
    config(['artisan-runner.enabled' => $enabled]);
    $actingWith($permissions);

    expect((new RunAppCommandRequest())->authorize(app(ArtisanRunner::class)))->toBe($allowed);
})->with([
    'both permissions' => [true, ['artisan_runner_execute', 'artisan_runner_custom'], true],
    'runner permission only' => [true, ['artisan_runner_execute'], false],
    'app command permission only' => [true, ['artisan_runner_custom'], false],
    'runner switched off' => [false, ['artisan_runner_execute', 'artisan_runner_custom'], false],
]);

it('refuses a guest when no one is signed in', function () {
    config(['artisan-runner.enabled' => true]);

    expect((new RunAppCommandRequest())->authorize(app(ArtisanRunner::class)))->toBeFalse();
});

it('validates the command name, arguments and options when they are submitted', function (array $input, bool $valid) {
    expect(Validator::make($input, (new RunAppCommandRequest())->rules())->passes())->toBe($valid);
})->with([
    'name only' => [['app_command' => 'app:report'], true],
    'with arguments and options' => [['app_command' => 'app:sync', 'arguments' => ['company' => '7'], 'options' => ['dry-run' => '1']], true],
    'missing name' => [['arguments' => ['company' => '7']], false],
    'arguments not a list' => [['app_command' => 'app:sync', 'arguments' => 'company=7'], false],
    'argument too long' => [['app_command' => 'app:sync', 'arguments' => ['company' => str_repeat('x', 1001)]], false],
    'option as nested array' => [['app_command' => 'app:sync', 'options' => ['date' => ['a']]], false],
]);
