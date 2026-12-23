<?php

declare(strict_types=1);

namespace Xee25\ArtisanRunner\Services;

use Xee25\ArtisanRunner\Enums\ArtisanRunnerCommand;
use Xee25\ArtisanRunner\Repositories\Contracts\ArtisanRunnerRunRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Process\Factory as ProcessFactory;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Runs one allowlisted command in this process, on the host that took the request.
 * In a multi-host environment that is one host of several, so anything that changes
 * per-host state (cache-refresh) only reaches the host the load balancer picked;
 * the result says which one.
 */
class ArtisanRunnerService
{
    public const MAX_OUTPUT_CHARS = 200000;

    private const SECRET_KEY = '/pass|secret|token|key|dsn|webhook|credential|signature|url/i';

    public function __construct(
        private readonly ConsoleKernel $artisan,
        private readonly ProcessFactory $process,
        private readonly LoggerInterface $logger,
        private readonly ArtisanRunnerRunRepositoryInterface $runs,
    ) {
    }

    /**
     * @param  int|null  $columns  width in characters to lay the output out for (tables, dotted
     *                             leaders); null keeps the server's own, which is 80 without a terminal
     */
    public function run(
        ArtisanRunnerCommand $command,
        ?string $argument,
        int $userId,
        ?int $columns = null,
        string $email = '',
        ?int $runId = null,
    ): ArtisanRunResult
    {
        $ranAt = CarbonImmutable::now();
        $began = hrtime(true);
        $host = gethostname() ?: 'unknown';

        $output = '';
        $exitCode = 0;
        $completed = false;
        $previousColumns = $this->useTerminalWidth($columns);

        // The log line is written even when a command throws part-way (a seeder that
        // dies half-way leaves partial data): the exception still propagates, but
        // who started it and where is on record.
        try {
            foreach ($command->invocations($argument) as [$name, $parameters, $tolerated]) {
                [$exit, $text] = $command->runsAsProcess()
                    ? $this->runProcess($name, $parameters)
                    : $this->runArtisan($name, $parameters);
                $output .= $text;

                if ($exit !== 0 && ! $tolerated) {
                    $exitCode = $exit;
                    break;
                }
            }

            if ($command->masksSecrets()) {
                $output = $this->maskSecrets($output);
            }

            $completed = true;
        } catch (Throwable $exception) {
            // Keep what the command printed before it threw, and why it stopped, for the history and the page.
            $output .= ($command->runsAsProcess() ? '' : $this->artisan->output()) . PHP_EOL . $exception->getMessage();

            if ($command->masksSecrets()) {
                $output = $this->maskSecrets($output);
            }

            throw $exception;
        } finally {
            $this->restoreTerminalWidth($previousColumns);
            $durationMs = (int) ((hrtime(true) - $began) / 1_000_000);

            $run = [
                'user_id' => $userId,
                'command' => $command->value,
                'argument' => $argument,
                'completed' => $completed,
                'exit_code' => $completed ? $exitCode : null,
                'host' => $host,
                'duration_ms' => $durationMs,
            ];

            $this->logger->info('artisan_runner.executed', $run);
            $this->recordHistory($run + ['email' => $email, 'ran_at' => $ranAt->toDateTimeString()], $command->keepsOutput() ? $output : null, $runId);
        }

        return new ArtisanRunResult(
            $command,
            $argument,
            $exitCode,
            mb_substr($output, 0, self::MAX_OUTPUT_CHARS),
            mb_strlen($output) > self::MAX_OUTPUT_CHARS,
            $host,
            $ranAt,
            $durationMs,
        );
    }

    /**
     * @return list<array{id: int, user_id: int, email: string, command: string, status: string, argument: ?string, completed: bool, exit_code: ?int, host: string, duration_ms: int, ran_at: string}>
     */
    public function recentRuns(int $limit = 50): array
    {
        // The page must still open (and run the migration that creates the table) when the history cannot be read.
        try {
            return $this->runs->latest($limit);
        } catch (Throwable $exception) {
            $this->logger->error('artisan_runner.history_unavailable', ['message' => $exception->getMessage()]);

            return [];
        }
    }

    /**
     * @param array{user_id: int, email: string, command: string, argument: ?string, completed: bool, exit_code: ?int, host: string, duration_ms: int, ran_at: string} $run
     */
    private function recordHistory(array $run, ?string $output, ?int $runId): void
    {
        $outcome = [
            'completed' => $run['completed'],
            'exit_code' => $run['exit_code'],
            'host' => $run['host'],
            'duration_ms' => $run['duration_ms'],
            'output' => $output === null ? null : mb_substr($output, 0, self::MAX_OUTPUT_CHARS),
            'truncated' => $output !== null && mb_strlen($output) > self::MAX_OUTPUT_CHARS,
        ];

        // A history write that fails must not replace the command's own result or exception; the log line above still has the run.
        try {
            if ($runId === null) {
                $this->runs->record($run + $outcome + ['status' => ArtisanRunnerRunRepositoryInterface::STATUS_FINISHED]);
            } else {
                $this->runs->finish($runId, $outcome);
            }
        } catch (Throwable $exception) {
            $this->logger->error('artisan_runner.history_failed', ['message' => $exception->getMessage()] + $run);
        }
    }

    /**
     * config:show prints "key ........ value" lines. A value whose key looks like a credential is
     * replaced, so a variable that happens to be set (an AWS key under the queue config, a Slack
     * webhook under logging) does not reach the page. Over-masking is deliberate.
     */
    private function maskSecrets(string $output): string
    {
        $masked = preg_replace_callback(
            '/^(?<key>.*?\S)(?<leader> \.{2,} )(?<value>.*)$/m',
            fn (array $line) => preg_match(self::SECRET_KEY, $line['key']) === 1
                ? $line['key'].$line['leader'].'********'
                : $line[0],
            $output,
        );

        return $masked ?? $output;
    }

    /**
     * @param  array<int|string, mixed>  $parameters
     * @return array{0: int, 1: string}
     */
    private function runArtisan(string $name, array $parameters): array
    {
        $exit = $this->artisan->call($name, $parameters);

        return [$exit, $this->artisan->output()];
    }

    /**
     * Argv only: the allowlist supplies every word, and nothing goes through a shell.
     *
     * @param  array<int|string, mixed>  $arguments
     * @return array{0: int, 1: string}
     */
    private function runProcess(string $binary, array $arguments): array
    {
        $result = $this->process->run([$binary, ...array_values($arguments)]);

        // stderr too: "no crontab for apache" is the answer the page should show.
        return [(int) $result->exitCode(), $result->output().$result->errorOutput()];
    }

    /**
     * Symfony reads the terminal width from the COLUMNS environment variable first, so setting
     * it lays tables and dotted leaders out for the page's output panel.
     *
     * @return string|false|null the value to restore afterwards (false: it was unset); null when untouched
     */
    private function useTerminalWidth(?int $columns): string|false|null
    {
        if ($columns === null) {
            return null;
        }

        $previous = getenv('COLUMNS');
        putenv('COLUMNS='.$columns);

        return $previous;
    }

    private function restoreTerminalWidth(string|false|null $previous): void
    {
        if ($previous !== null) {
            putenv($previous === false ? 'COLUMNS' : 'COLUMNS='.$previous);
        }
    }
}
