<?php

declare(strict_types=1);

namespace Xee25\ArtisanRunner\Rules;

use Xee25\ArtisanRunner\Services\MigrationCatalog;
use Closure;
use Xee25\ArtisanRunner\Support\Paths;
use Illuminate\Contracts\Validation\ValidationRule;

// A migration file directly in the configured migrations folder, without .php; the pattern comes first, so only a plain file name reaches the filesystem.
class ExistingMigrationFile implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $exists = is_string($value)
            && preg_match(MigrationCatalog::PATTERN, $value) === 1
            && is_file(Paths::migrations().'/'.$value.'.php');

        if (! $exists) {
            $fail('The :attribute must be the name of a migration file in database/migrations.');
        }
    }
}
