<?php

declare(strict_types=1);

namespace Xee25\ArtisanRunner\Repositories\Contracts;

interface ArtisanRunnerRunRepositoryInterface
{
    public const STATUS_QUEUED = 'queued';
    public const STATUS_RUNNING = 'running';
    public const STATUS_FINISHED = 'finished';

    /**
     * @param array<string, mixed> $run
     */
    public function record(array $run): void;

    /**
     * @param array<string, mixed> $run
     */
    public function create(array $run): int;

    // Moves a queued run to running; false when another worker already took it.
    public function claim(int $id, string $host): bool;

    /**
     * @param array<string, mixed> $values
     */
    public function finish(int $id, array $values): bool;

    public function attachBatch(int $id, string $batchId): void;

    public function batchId(int $id): ?string;

    /**
     * @return array{id: int, user_id: int, email: string, command: string, status: string, argument: ?string, completed: bool, exit_code: ?int, host: string, duration_ms: int, ran_at: string, output: ?string, truncated: bool}|null
     */
    public function find(int $id): ?array;

    /**
     * @return list<array{id: int, user_id: int, email: string, command: string, status: string, argument: ?string, completed: bool, exit_code: ?int, host: string, duration_ms: int, ran_at: string}>
     */
    public function latest(int $limit): array;
}
