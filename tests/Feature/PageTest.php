<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Bus\PendingBatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Gate;
use Xee25\ArtisanRunner\ArtisanRunner;
use Xee25\ArtisanRunner\Jobs\RunSeederStepJob;
use Xee25\ArtisanRunner\Services\AppCommandCatalog;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['artisan-runner.enabled' => true]);
    $this->user = new GenericUser(['id' => 7, 'email' => 'dev@example.com', 'name' => 'Dev', 'password' => '', 'remember_token' => '']);
});

$allow = function (bool $appCommands = false): void {
    Gate::define(ArtisanRunner::GATE, fn () => true);
    if ($appCommands) {
        Gate::define(ArtisanRunner::APP_COMMANDS_GATE, fn () => true);
    }
};

it('does not exist until the application enables it', function () {
    config(['artisan-runner.enabled' => false]);

    $this->actingAs($this->user)->get('/artisan-runner')->assertNotFound();
});

it('refuses everyone while the application defines no gate', function () {
    $this->actingAs($this->user)->get('/artisan-runner')->assertForbidden();
});

it('refuses a user the gate refuses', function () {
    Gate::define(ArtisanRunner::GATE, fn () => false);

    $this->actingAs($this->user)->get('/artisan-runner')->assertForbidden();
});

it('opens for a user the gate allows, polling instead of loading Echo while broadcasting is off', function () use ($allow) {
    $allow();

    $this->actingAs($this->user)->get('/artisan-runner')
        ->assertOk()
        ->assertSee('Artisan Runner')
        ->assertSee('dev@example.com')
        ->assertSee('data-run="about"', false)
        ->assertDontSee('data-run="horizon-status"', false)
        ->assertDontSee('data-run="permission-cache-reset"', false)
        ->assertDontSee('laravel-echo', false)
        ->assertDontSee('App commands');
});

it('offers app commands only to a user the second gate allows', function (bool $allowed) use ($allow) {
    $allow(appCommands: $allowed);
    $catalog = Mockery::mock(AppCommandCatalog::class);
    $catalog->shouldReceive('all')->andReturn([['name' => 'app:sync', 'description' => 'Sync', 'arguments' => [], 'options' => []]]);
    $this->app->instance(AppCommandCatalog::class, $catalog);

    $response = $this->actingAs($this->user)->get('/artisan-runner')->assertOk();

    $allowed ? $response->assertSee('app:sync') : $response->assertDontSee('app:sync');
})->with(['allowed' => [true], 'refused' => [false]]);

it('runs a quick command and records it in the history', function () use ($allow) {
    $allow();

    $this->actingAs($this->user)->post('/artisan-runner/run', ['command' => 'about'])->assertRedirect(route('artisan-runner.index'));

    $this->assertDatabaseHas('artisan_runner_runs', ['command' => 'about', 'user_id' => 7, 'email' => 'dev@example.com', 'status' => 'finished']);
});

it('queues chosen seeders from the configured folder as one batch on the configured queue', function () use ($allow) {
    $allow();
    config([
        'artisan-runner.queue.name' => 'runner-test',
        'artisan-runner.seeders.path' => dirname(__DIR__).'/Fixtures/Seeders',
        'artisan-runner.seeders.namespace' => 'Xee25\\ArtisanRunner\\Tests\\Fixtures\\Seeders\\',
    ]);
    Bus::fake();

    $this->actingAs($this->user)->post('/artisan-runner/run', ['command' => 'seed', 'seeder_classes' => ['ExampleSeeder']])->assertSessionHasNoErrors()->assertRedirect();

    Bus::assertBatched(fn (PendingBatch $batch) => $batch->queue() === 'runner-test'
        && $batch->jobs->flatten()->first() instanceof RunSeederStepJob);
    $this->assertDatabaseHas('artisan_runner_runs', ['command' => 'seed', 'argument' => '1 seeder', 'status' => 'queued']);
    $this->assertDatabaseHas('artisan_runner_run_steps', ['position' => 1, 'seeder_class' => 'ExampleSeeder', 'status' => 'pending']);
});

it('refuses a seeder that does not exist', function () use ($allow) {
    $allow();

    $this->actingAs($this->user)->post('/artisan-runner/run', ['command' => 'seed', 'seeder_classes' => ['NoSuchSeeder']])->assertSessionHasErrors('seeder_classes.0');
});
