<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function getConnection(): ?string
    {
        return config('artisan-runner.database.connection');
    }

    public function up(): void
    {
        Schema::connection($this->getConnection())->create('artisan_runner_run_steps', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('run_id');
            $table->unsignedSmallInteger('position');
            $table->string('seeder_class', 160);
            $table->string('status', 16)->default('pending');
            $table->integer('exit_code')->nullable();
            $table->unsignedInteger('duration_ms')->default(0);
            $table->longText('output')->nullable();
            $table->boolean('truncated')->default(false);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();

            $table->unique(['run_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('artisan_runner_run_steps');
    }
};
