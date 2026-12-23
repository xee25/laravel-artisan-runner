<?php

declare(strict_types=1);

use Xee25\ArtisanRunner\Services\SeederCatalog;

it('lists the seeder classes under database/seeders, sorted, without their namespace prefix', function () {
    $all = (new SeederCatalog())->all();
    $sorted = $all;
    sort($sorted, SORT_NATURAL | SORT_FLAG_CASE);

    expect($all)->toContain('ExampleSeeder', 'Nested\\NestedSeeder')
        ->and($all)->toBe($sorted)
        ->and($all)->each->not->toStartWith('Database\\');
});

it('leaves out plain scripts and classes that are not seeders', function (string $name) {
    expect((new SeederCatalog())->all())->not->toContain($name);
})->with([
    'a script at the top level' => ['plain_script'],
    'a script in a sub-namespace folder' => ['Nested\\scripts\\generate_codes'],
    'a schema plan, not a seeder' => ['Plans\\SchemaPlan'],
]);

it('lists only names that also pass the full check a run uses', function () {
    $catalog = new SeederCatalog();

    expect(array_values(array_filter($catalog->all(), fn (string $name) => ! $catalog->contains($name))))->toBe([]);
});

it('still finds a seeder whose class is declared furthest into its file, reading only the header', function () {
    $catalog = new SeederCatalog();

    expect($catalog->all())->toContain('Nested\\LongHeaderSeeder')
        ->and($catalog->contains('Nested\\LongHeaderSeeder'))->toBeTrue();
});
