<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Broadcast;
use Xee25\ArtisanRunner\ArtisanRunner;

Broadcast::channel(
    'artisan-runner.{userId}',
    fn ($user, $userId): bool => app(ArtisanRunner::class)->enabled()
        && (int) $user->getAuthIdentifier() === (int) $userId
        && app(ArtisanRunner::class)->allows(ArtisanRunner::GATE, $user),
    ['guards' => [config('artisan-runner.guard') ?? config('auth.defaults.guard')]]
);
