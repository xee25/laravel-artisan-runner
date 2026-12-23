<?php

declare(strict_types=1);

namespace Xee25\ArtisanRunner\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

// Id and status only: the page fetches the output itself, which can be far over Reverb's message size limit.
class ArtisanRunFinished implements ShouldBroadcastNow
{
    public function __construct(
        public readonly int $userId,
        public readonly int $runId,
        public readonly string $status,
    ) {
    }

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('artisan-runner.' . $this->userId);
    }

    public function broadcastAs(): string
    {
        return 'run.finished';
    }

    /**
     * @return array{id: int, status: string}
     */
    public function broadcastWith(): array
    {
        return ['id' => $this->runId, 'status' => $this->status];
    }
}
