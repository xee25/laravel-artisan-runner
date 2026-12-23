<?php

declare(strict_types=1);

namespace Xee25\ArtisanRunner\Repositories;

use Xee25\ArtisanRunner\Repositories\Contracts\ArtisanRunnerStepRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Query\Builder;

class ArtisanRunnerStepRepository implements ArtisanRunnerStepRepositoryInterface
{
    private const COLUMNS = ['id', 'position', 'seeder_class', 'status', 'exit_code', 'duration_ms', 'output', 'truncated'];

    public function __construct(private readonly ConnectionResolverInterface $db, private readonly ?string $connection = null)
    {
    }

    public function createForRun(int $runId, array $seeders): array
    {
        $rows = array_map(
            fn (string $seeder, int $index): array => ['run_id' => $runId, 'position' => $index + 1, 'seeder_class' => $seeder, 'status' => self::STATUS_PENDING],
            $seeders,
            array_keys($seeders),
        );

        $this->table()->insert($rows);

        return $this->table()->where('run_id', $runId)->orderBy('position')->pluck('id')->map(fn ($id): int => (int) $id)->values()->all();
    }

    public function claim(int $id): bool
    {
        return $this->table()
            ->where('id', $id)
            ->where('status', self::STATUS_PENDING)
            ->update(['status' => self::STATUS_RUNNING, 'started_at' => CarbonImmutable::now()->toDateTimeString()]) === 1;
    }

    public function finish(int $id, array $values): bool
    {
        return $this->table()
            ->where('id', $id)
            ->where('status', self::STATUS_RUNNING)
            ->update($values + ['finished_at' => CarbonImmutable::now()->toDateTimeString()]) === 1;
    }

    public function skipPending(int $runId): int
    {
        return $this->table()
            ->where('run_id', $runId)
            ->where('status', self::STATUS_PENDING)
            ->update(['status' => self::STATUS_SKIPPED]);
    }

    public function forRun(int $runId): array
    {
        return $this->table()
            ->select(self::COLUMNS)
            ->where('run_id', $runId)
            ->orderBy('position')
            ->get()
            ->map(fn (object $step): array => [
                'id' => (int) $step->id,
                'position' => (int) $step->position,
                'seeder_class' => (string) $step->seeder_class,
                'status' => (string) $step->status,
                'exit_code' => $step->exit_code === null ? null : (int) $step->exit_code,
                'duration_ms' => (int) $step->duration_ms,
                'output' => $step->output === null ? null : (string) $step->output,
                'truncated' => (bool) $step->truncated,
            ])
            ->values()
            ->all();
    }

    private function table(): Builder
    {
        return $this->db->connection($this->connection)->table('artisan_runner_run_steps');
    }
}
