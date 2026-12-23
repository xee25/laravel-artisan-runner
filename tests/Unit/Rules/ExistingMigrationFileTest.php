<?php

declare(strict_types=1);

use Xee25\ArtisanRunner\Rules\ExistingMigrationFile;

/** The name of a real migration directly under database/migrations, without .php. */
$realMigration = function (): string {
    $files = glob(\Xee25\ArtisanRunner\Support\Paths::migrations().'/*.php');
    sort($files);

    return basename($files[0], '.php');
};

it('accepts the name of a real migration file', function () use ($realMigration) {
    $failures = [];

    (new ExistingMigrationFile())->validate('migration', $realMigration(), function (string $message) use (&$failures) {
        $failures[] = $message;
    });

    expect($failures)->toBe([]);
});

it('rejects anything that is not the bare name of a migration file', function (mixed $value) {
    $failures = [];

    (new ExistingMigrationFile())->validate('migration', $value, function (string $message) use (&$failures) {
        $failures[] = $message;
    });

    expect($failures)->toHaveCount(1);
})->with([
    'path traversal' => ['../../.env'],
    'subfolder' => ['invoicing/2026_01_01_000000_create_x_table'],
    'command injection' => ['2026_01_01_000000_create_x;id'],
    'right shape but no such file' => ['2099_01_01_000000_does_not_exist'],
    'with the extension' => ['2014_10_12_000000_create_users_table.php'],
    'no timestamp' => ['create_users_table'],
    'empty' => [''],
    'null' => [null],
    'integer' => [123],
    'array' => [['2014_10_12_000000_create_users_table']],
]);
