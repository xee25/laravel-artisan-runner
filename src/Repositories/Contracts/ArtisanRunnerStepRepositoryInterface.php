<?php

declare(strict_types=1);

namespace Xee25\ArtisanRunner\Repositories\Contracts;

interface ArtisanRunnerStepRepositoryInterface
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_RUNNING = 'running';
    public const STATUS_SUCCEEDED = 'succeeded';
    public const STATUS_FAILED = 'failed';
    public const STATUS_SKIPPED = 'skipped';

    /**
     * @param list<string> $seeders
     * @return list<int> the step ids, in run order
     */
    public function createForRun(int $runId, array $seeders): array;

    // Moves a pending step to running; false when another copy of its job already took it, or it was skipped.
    public function claim(int $id): bool;

    /**
     * @param array<string, mixed> $values
     */
    public function finish(int $id, array $values): bool;

    public function skipPending(int $runId): int;

    /**
     * @return list<array{id: int, position: int, seeder_class: string, status: string, exit_code: ?int, duration_ms: int, output: ?string, truncated: bool}>
     */
    public function forRun(int $runId): array;
}
