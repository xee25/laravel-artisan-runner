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
        Schema::connection($this->getConnection())->create('artisan_runner_runs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('email');
            $table->string('command', 64);
            $table->string('status', 16)->default('finished');
            $table->string('batch_id', 36)->nullable();
            $table->string('argument')->nullable();
            $table->boolean('completed');
            $table->integer('exit_code')->nullable();
            $table->string('host');
            $table->unsignedInteger('duration_ms');
            $table->longText('output')->nullable();
            $table->boolean('truncated')->default(false);
            $table->timestamp('ran_at');

            $table->index('ran_at');
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('artisan_runner_runs');
    }
};
