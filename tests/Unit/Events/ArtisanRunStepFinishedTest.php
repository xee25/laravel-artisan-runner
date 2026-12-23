<?php

declare(strict_types=1);

use Xee25\ArtisanRunner\Events\ArtisanRunStepFinished;
use Illuminate\Broadcasting\PrivateChannel;

it('tells the user\'s private runner channel which seeder of which run finished, and how', function () {
    $event = new ArtisanRunStepFinished(7, 41, 2, 'failed');

    expect($event->broadcastOn())->toBeInstanceOf(PrivateChannel::class)
        ->and($event->broadcastOn()->name)->toBe('private-artisan-runner.7')
        ->and($event->broadcastAs())->toBe('run.step')
        ->and($event->broadcastWith())->toBe(['id' => 41, 'position' => 2, 'status' => 'failed']);
});
