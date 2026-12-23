<?php

declare(strict_types=1);

namespace Xee25\ArtisanRunner\Services;

use Xee25\ArtisanRunner\Enums\ArtisanRunnerCommand;
use Carbon\CarbonImmutable;

final readonly class ArtisanRunResult
{
    public function __construct(
        public ArtisanRunnerCommand $command,
        public ?string $argument,
        public int $exitCode,
        public string $output,
        public bool $truncated,
        public string $host,
        public CarbonImmutable $ranAt,
        public int $durationMs,
    ) {
    }

    /**
     * Plain values for the page's flash data, so nothing but scalars is serialised
     * into the session.
     *
     * @return array<string, bool|int|string|null>
     */
    public function toArray(): array
    {
        return [
            'command' => $this->command->value,
            'label' => $this->command->label(),
            'argument' => $this->argument,
            'exit_code' => $this->exitCode,
            'output' => $this->output,
            'truncated' => $this->truncated,
            'host' => $this->host,
            'ran_at' => $this->ranAt->toDateTimeString(),
            'duration_ms' => $this->durationMs,
        ];
    }
}
