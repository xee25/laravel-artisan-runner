<?php

declare(strict_types=1);

namespace Xee25\ArtisanRunner;

use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Config\Repository as Config;

// The signed-in runner user and the application's gates for it.
class ArtisanRunner
{
    // Lets a user open the page and run the built-in commands.
    public const GATE = 'artisanRunner';

    // Lets a user also run any artisan command defined in the application's own code.
    public const APP_COMMANDS_GATE = 'artisanRunnerAppCommands';

    public function __construct(
        private readonly AuthFactory $auth,
        private readonly Gate $gate,
        private readonly Config $config,
    ) {
    }

    public function enabled(): bool
    {
        return $this->config->get('artisan-runner.enabled') === true;
    }

    public function user(): ?Authenticatable
    {
        return $this->auth->guard($this->config->get('artisan-runner.guard'))->user();
    }

    public function userId(): int
    {
        return (int) $this->user()?->getAuthIdentifier();
    }

    public function email(): string
    {
        $user = $this->user();

        return (string) ($user->email ?? $user?->getAuthIdentifier() ?? '');
    }

    // An application that defines no gate lets no one in.
    public function allows(string $ability, ?Authenticatable $user = null): bool
    {
        $user ??= $this->user();

        return $user !== null && $this->gate->has($ability) && $this->gate->forUser($user)->allows($ability);
    }

    public function canRun(): bool
    {
        return $this->enabled() && $this->allows(self::GATE);
    }

    public function canRunAppCommands(): bool
    {
        return $this->canRun() && $this->allows(self::APP_COMMANDS_GATE);
    }
}
