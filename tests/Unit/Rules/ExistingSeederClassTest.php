<?php

declare(strict_types=1);

use Xee25\ArtisanRunner\Rules\ExistingSeederClass;

it('accepts a real seeder, bare or under a sub-namespace', function (string $name) {
    $failures = [];

    (new ExistingSeederClass())->validate('seeder_class', $name, function (string $message) use (&$failures) {
        $failures[] = $message;
    });

    expect($failures)->toBe([]);
})->with([
    'bare name' => ['ExampleSeeder'],
    'sub-namespace' => ['Nested\\NestedSeeder'],
]);

it('rejects anything that is not the name of a seeder', function (mixed $value) {
    $failures = [];

    (new ExistingSeederClass())->validate('seeder_class', $value, function (string $message) use (&$failures) {
        $failures[] = $message;
    });

    expect($failures)->toHaveCount(1);
})->with([
    'command injection' => ['Foo;id'],
    'path traversal' => ['../ExampleSeeder'],
    'traversal through the namespace' => ['..\\ExampleSeeder'],
    'space' => ['A B'],
    'the full prefix repeated' => ['Xee25\\ArtisanRunner\\Tests\\Fixtures\\Seeders\\ExampleSeeder'],
    'double separator' => ['Nested\\\\TssMasterSeeder'],
    'trailing separator' => ['Nested\\'],
    'leading separator' => ['\\Nested\\NestedSeeder'],
    'a script in the namespace folder, not a seeder class' => ['Nested\\scripts\\generate_codes'],
    'a namespace, not a class' => ['Nested'],
    'a plain script at the top level, not a seeder class' => ['plain_script'],
    'leading digit' => ['1Foo'],
    'empty' => [''],
    'over 101 characters' => [str_repeat('A', 102)],
    'no such seeder' => ['NoSuchSeeder'],
    'no such seeder in a real namespace' => ['Nested\\NoSuchSeeder'],
    'null' => [null],
    'integer' => [123],
    'array' => [['ExampleSeeder']],
]);
