<?php

declare(strict_types=1);

namespace Xee25\ArtisanRunner\Http\Controllers;

use Xee25\ArtisanRunner\Enums\ArtisanRunnerCommand;
use Xee25\ArtisanRunner\Http\Requests\CancelArtisanRunRequest;
use Xee25\ArtisanRunner\Http\Requests\RunAppCommandRequest;
use Xee25\ArtisanRunner\Http\Requests\RunArtisanCommandRequest;
use Xee25\ArtisanRunner\Http\Requests\ShowArtisanRunnerRequest;
use Xee25\ArtisanRunner\Http\Resources\ArtisanRunStatusResource;
use Xee25\ArtisanRunner\Repositories\Contracts\ArtisanRunnerRunRepositoryInterface;
use Xee25\ArtisanRunner\Services\AppCommandCatalog;
use Xee25\ArtisanRunner\Services\ArtisanRunnerQueueService;
use Xee25\ArtisanRunner\Services\ArtisanRunnerService;
use Xee25\ArtisanRunner\Services\MigrationCatalog;
use Xee25\ArtisanRunner\Services\SeederCatalog;
use Xee25\ArtisanRunner\Services\SeederRunService;
use Carbon\CarbonImmutable;
use Illuminate\Routing\Controller;
use Xee25\ArtisanRunner\ArtisanRunner;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Throwable;

class ArtisanRunnerController extends Controller
{
    private const MAX_RUN_SECONDS = 600;

    public function __construct(
        private readonly ArtisanRunnerService $runner,
        private readonly ArtisanRunnerQueueService $queue,
        private readonly AppCommandCatalog $appCommands,
        private readonly SeederCatalog $seeders,
        private readonly SeederRunService $seederRuns,
        private readonly MigrationCatalog $migrations,
        private readonly ArtisanRunner $access,
    ) {
    }

    public function index(ShowArtisanRunnerRequest $request): View
    {
        $background = $request->runId() === null ? null : $this->queue->find($request->runId());
        abort_if($request->runId() !== null && $background === null, 404);

        return view('artisan-runner::index', [
            'commands' => ArtisanRunnerCommand::available(),
            'host' => gethostname() ?: 'unknown',
            'environment' => config('app.env'),
            'email' => $this->access->email(),
            'userId' => $this->access->userId(),
            'recentRuns' => $this->runner->recentRuns(),
            'background' => $background,
            'backgroundResult' => $this->finishedResult($background),
            'steps' => $background === null ? [] : $this->seederRuns->steps($background['id']),
            'broadcasting' => config('artisan-runner.broadcasting'),
            'seeders' => $this->seeders->all(),
            'migrations' => $this->migrations->pending(),
            'appCommands' => $this->access->allows(ArtisanRunner::APP_COMMANDS_GATE) ? $this->appCommands->all() : [],
        ]);
    }

    public function runAppCommand(RunAppCommandRequest $request): RedirectResponse
    {
        $commandLine = $this->appCommands->commandLine($request->appCommand(), $request->commandArguments(), $request->commandOptions());

        $runId = $this->queue->queue(
            ArtisanRunnerCommand::AppCommand,
            $commandLine,
            $this->access->userId(),
            $this->access->email(),
        );

        return redirect()->route('artisan-runner.index', ['run' => $runId]);
    }

    public function status(int $run): JsonResponse
    {
        $found = $this->queue->find($run);
        abort_if($found === null, 404);

        return response()->json([
            'success' => true,
            'message' => 'Run status',
            'data' => (new ArtisanRunStatusResource($found + ['steps' => $this->seederRuns->steps($run)]))->resolve(),
            'code' => 200,
        ], 200);
    }

    public function cancel(CancelArtisanRunRequest $request, int $run): RedirectResponse
    {
        abort_unless($this->seederRuns->cancel($run, $this->access->email()), 404);

        return redirect()->route('artisan-runner.index', ['run' => $run]);
    }

    public function run(RunArtisanCommandRequest $request): RedirectResponse
    {
        // A slow seeder must not be cut off half-way by PHP's time limit or by the caller
        // hanging up (a load balancer timing out); it finishes and the service logs the
        // outcome. A proxy can still answer the browser 504 before this returns.
        ignore_user_abort(true);
        set_time_limit(self::MAX_RUN_SECONDS);

        if ($request->commandKey() === ArtisanRunnerCommand::Seed) {
            $runId = $this->seederRuns->queue($request->seeders(), $this->access->userId(), $this->access->email());

            return redirect()->route('artisan-runner.index', ['run' => $runId]);
        }

        if ($request->commandKey()->runsInBackground()) {
            $runId = $this->queue->queue(
                $request->commandKey(),
                $request->argument(),
                $this->access->userId(),
                $this->access->email(),
            );

            return redirect()->route('artisan-runner.index', ['run' => $runId]);
        }

        try {
            $result = $this->runner->run(
                $request->commandKey(),
                $request->argument(),
                $this->access->userId(),
                $request->columns(),
                $this->access->email(),
            )->toArray();
        } catch (Throwable $exception) {
            // The run is already logged and in the history; show why it stopped instead of a 500 page.
            $result = $this->crashedResult($request->commandKey(), $request->argument(), $exception);
        }

        // Redirect rather than render, so refreshing the page cannot run the command again.
        return redirect()->route('artisan-runner.index')->with('artisan_result', $result);
    }

    /**
     * @return array<string, mixed>
     */
    private function crashedResult(ArtisanRunnerCommand $command, ?string $argument, Throwable $exception): array
    {
        return [
            'command' => $command->value,
            'label' => $command->label(),
            'argument' => $argument,
            'exit_code' => null,
            'output' => $exception->getMessage(),
            'truncated' => false,
            'host' => gethostname() ?: 'unknown',
            'ran_at' => CarbonImmutable::now()->toDateTimeString(),
            'duration_ms' => 0,
        ];
    }

    /**
     * @param array<string, mixed>|null $run
     * @return array<string, mixed>|null
     */
    private function finishedResult(?array $run): ?array
    {
        if ($run === null || $run['status'] !== ArtisanRunnerRunRepositoryInterface::STATUS_FINISHED) {
            return null;
        }

        $command = ArtisanRunnerCommand::from($run['command']);

        return [
            'command' => $command->value,
            'label' => $command->label(),
            'argument' => $run['argument'],
            'exit_code' => $run['completed'] ? $run['exit_code'] : null,
            'output' => (string) $run['output'],
            'truncated' => $run['truncated'],
            'host' => $run['host'],
            'ran_at' => $run['ran_at'],
            'duration_ms' => $run['duration_ms'],
        ];
    }
}
