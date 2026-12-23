<?php

declare(strict_types=1);

namespace Xee25\ArtisanRunner\Repositories;

use Xee25\ArtisanRunner\Repositories\Contracts\ArtisanRunnerRunRepositoryInterface;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Query\Builder;

class ArtisanRunnerRunRepository implements ArtisanRunnerRunRepositoryInterface
{
    private const COLUMNS = ['id', 'user_id', 'email', 'command', 'status', 'argument', 'completed', 'exit_code', 'host', 'duration_ms', 'ran_at'];

    public function __construct(private readonly ConnectionResolverInterface $db, private readonly ?string $connection = null)
    {
    }

    public function record(array $run): void
    {
        $this->table()->insert($run);
    }

    public function create(array $run): int
    {
        return (int) $this->table()->insertGetId($run);
    }

    public function claim(int $id, string $host): bool
    {
        // Conditional so a reclaimed, duplicated or retried job finds the run taken and runs nothing.
        return $this->table()
            ->where('id', $id)
            ->where('status', self::STATUS_QUEUED)
            ->update(['status' => self::STATUS_RUNNING, 'host' => $host]) === 1;
    }

    public function finish(int $id, array $values): bool
    {
        return $this->table()
            ->where('id', $id)
            ->where('status', self::STATUS_RUNNING)
            ->update(['status' => self::STATUS_FINISHED] + $values) === 1;
    }

    public function attachBatch(int $id, string $batchId): void
    {
        $this->table()->where('id', $id)->update(['batch_id' => $batchId]);
    }

    // Read on its own, so every other run read works before the batch_id migration has run.
    public function batchId(int $id): ?string
    {
        $batchId = $this->table()->where('id', $id)->value('batch_id');

        return $batchId === null ? null : (string) $batchId;
    }

    public function find(int $id): ?array
    {
        $run = $this->table()->select([...self::COLUMNS, 'output', 'truncated'])->where('id', $id)->first();

        return $run === null ? null : $this->withOutput($run);
    }

    public function latest(int $limit): array
    {
        return $this->table()
            ->select(self::COLUMNS)
            ->orderByDesc('ran_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(fn (object $run): array => $this->toRow($run))
            ->values()
            ->all();
    }

    /**
     * @return array{id: int, user_id: int, email: string, command: string, status: string, argument: ?string, completed: bool, exit_code: ?int, host: string, duration_ms: int, ran_at: string}
     */
    private function toRow(object $run): array
    {
        return [
            'id' => (int) $run->id,
            'user_id' => (int) $run->user_id,
            'email' => (string) $run->email,
            'command' => (string) $run->command,
            'status' => (string) $run->status,
            'argument' => $run->argument === null ? null : (string) $run->argument,
            'completed' => (bool) $run->completed,
            'exit_code' => $run->exit_code === null ? null : (int) $run->exit_code,
            'host' => (string) $run->host,
            'duration_ms' => (int) $run->duration_ms,
            'ran_at' => (string) $run->ran_at,
        ];
    }

    /**
     * @return array{id: int, user_id: int, email: string, command: string, status: string, argument: ?string, completed: bool, exit_code: ?int, host: string, duration_ms: int, ran_at: string, output: ?string, truncated: bool}
     */
    private function withOutput(object $run): array
    {
        return $this->toRow($run) + [
            'output' => $run->output === null ? null : (string) $run->output,
            'truncated' => (bool) $run->truncated,
        ];
    }

    private function table(): Builder
    {
        return $this->db->connection($this->connection)->table('artisan_runner_runs');
    }
}
