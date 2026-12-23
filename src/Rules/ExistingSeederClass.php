<?php

declare(strict_types=1);

namespace Xee25\ArtisanRunner\Rules;

use Xee25\ArtisanRunner\Services\SeederCatalog;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

// A seeder under the configured seeder namespace, written without that prefix (see SeederCatalog).
class ExistingSeederClass implements ValidationRule
{
    public function __construct(private readonly SeederCatalog $catalog = new SeederCatalog())
    {
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $this->catalog->contains($value)) {
            $fail('The :attribute must be a seeder class from the seeders folder, such as DatabaseSeeder.');
        }
    }
}
