<?php

declare(strict_types=1);

namespace Xee25\ArtisanRunner\Services;

use Illuminate\Database\Seeder;
use Xee25\ArtisanRunner\Support\Paths;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

// Seeders under the configured seeder namespace, named without that prefix (UsersSeeder, Billing\PlansSeeder).
class SeederCatalog
{
    // Seeder files can hold megabytes of data; a class is declared near the top, so only the header is read.
    private const HEADER_BYTES = 16384;

    private const PATTERN = '/^[A-Za-z][A-Za-z0-9_]{0,100}(\\\\[A-Za-z][A-Za-z0-9_]{0,100}){0,4}$/';

    /** @return list<string> */
    public function all(): array
    {
        $root = Paths::seeders();
        $names = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $name = strtr(substr($file->getPathname(), strlen($root) + 1, -4), ['/' => '\\', DIRECTORY_SEPARATOR => '\\']);

            // Read, never loaded; a chosen name still passes contains() before it runs.
            if (preg_match(self::PATTERN, $name) === 1 && $this->declaresSeeder($file->getPathname(), $file->getBasename('.php'), true)) {
                $names[] = $name;
            }
        }

        sort($names, SORT_NATURAL | SORT_FLAG_CASE);

        return $names;
    }

    // The pattern comes first, so nothing but identifiers joined by single backslashes ever reaches the autoloader.
    public function contains(mixed $name): bool
    {
        return is_string($name) && preg_match(self::PATTERN, $name) === 1 && $this->isSeeder($name);
    }

    // Read before loaded: a seeders folder may hold plain scripts, and the autoloader would run one asked about by name.
    private function isSeeder(string $name): bool
    {
        $path = Paths::seeders().'/'.str_replace('\\', '/', $name).'.php';
        $class = substr(strrchr('\\'.$name, '\\'), 1);

        return is_file($path)
            && $this->declaresSeeder($path, $class, false)
            && is_subclass_of(Paths::seederNamespace().$name, Seeder::class);
    }

    private function declaresSeeder(string $path, string $class, bool $parentNamedSeeder): bool
    {
        $parent = $parentNamedSeeder ? '\\\\?(?:\\w+\\\\)*\\w*Seeder\\b' : '';

        return preg_match('/^\s*(?:abstract\s+|final\s+)*class\s+'.preg_quote($class, '/').'\s+extends\s+'.$parent.'/m', (string) file_get_contents($path, false, null, 0, self::HEADER_BYTES)) === 1;
    }
}
