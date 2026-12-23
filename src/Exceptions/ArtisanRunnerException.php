<?php

declare(strict_types=1);

namespace Xee25\ArtisanRunner\Exceptions;

use RuntimeException;

class ArtisanRunnerException extends RuntimeException
{
    public static function argumentRequired(): self
    {
        return new self('This command needs a seeder class or migration name.');
    }

    public static function seederFailed(string $seeder): self
    {
        return new self("Seeder {$seeder} failed; the seeders after it were skipped.");
    }
}
