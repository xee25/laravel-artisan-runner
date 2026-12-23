<?php

declare(strict_types=1);

namespace Xee25\ArtisanRunner\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

// Tells the page one seeder of a run is done; the page fetches the run's steps itself.
class ArtisanRunStepFinished implements ShouldBroadcastNow
{
    public function __construct(
        public readonly int $userId,
        public readonly int $runId,
        public readonly int $position,
        public readonly string $status,
    ) {
    }

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('artisan-runner.' . $this->userId);
    }

    public function broadcastAs(): string
    {
        return 'run.step';
    }

    /**
     * @return array{id: int, position: int, status: string}
     */
    public function broadcastWith(): array
    {
        return ['id' => $this->runId, 'position' => $this->position, 'status' => $this->status];
    }
}
