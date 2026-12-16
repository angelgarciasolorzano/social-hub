<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The PDF and Word reports of the monitoring that administrators asked for (SOC-101).
 */
return new class extends Migration
{
    /**
     * Run the migrations. The disk, the path, the size and `generated_at` are null until the file exists.
     */
    public function up(): void
    {
        Schema::create('monitoring_reports', function (Blueprint $blueprint): void {
            $blueprint->id();

            $blueprint->string('type', 32);

            $blueprint->string('format', 8);

            $blueprint->string('target_key')->nullable();

            $blueprint->unsignedSmallInteger('period_days');

            $blueprint->string('locale', 2);

            $blueprint->string('status', 16);

            $blueprint->string('disk')->nullable();

            $blueprint->string('path')->nullable();

            $blueprint->unsignedBigInteger('size')->nullable();

            $blueprint->foreignId('requested_by_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $blueprint->timestamp('generated_at')->nullable();

            $blueprint->timestamps();

            $blueprint->index(['requested_by_user_id', 'status']);

            $blueprint->index('created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('monitoring_reports');
    }
};
