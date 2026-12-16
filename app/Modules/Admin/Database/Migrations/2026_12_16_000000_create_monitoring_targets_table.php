<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per health check or scheduled task whose severity an administrator changed or whose incident notices
 * were silenced (SOC-100). One without a row uses the severity of the configuration and is not silenced.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('monitoring_targets', function (Blueprint $blueprint): void {
            $blueprint->id();

            $blueprint->string('target_type', 32);

            $blueprint->string('target_key');

            $blueprint->string('severity', 16)->nullable();

            $blueprint->timestamp('silenced_until')->nullable();

            $blueprint->string('silence_reason')->nullable();

            $blueprint->foreignId('silenced_by_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $blueprint->timestamps();

            $blueprint->unique(['target_type', 'target_key']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('monitoring_targets');
    }
};
