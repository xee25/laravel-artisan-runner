<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\Gate;
use Xee25\ArtisanRunner\ArtisanRunner;
use Xee25\ArtisanRunner\Tests\TestCase;

uses(TestCase::class)->in('Feature', 'Unit');

// A signed-in user for the runner, with no database behind it.
function runnerUser(int $id = 7, string $email = 'dev@example.com'): GenericUser
{
    return new GenericUser(['id' => $id, 'email' => $email, 'password' => '', 'remember_token' => '']);
}

// Defines the runner's gates from iHub's permission names, so a test reads as before: artisan_runner_execute opens the page, artisan_runner_custom adds app commands.
function grantRunner(array $abilities): void
{
    Gate::define(ArtisanRunner::GATE, fn () => in_array('artisan_runner_execute', $abilities, true));
    Gate::define(ArtisanRunner::APP_COMMANDS_GATE, fn () => in_array('artisan_runner_custom', $abilities, true));
}
