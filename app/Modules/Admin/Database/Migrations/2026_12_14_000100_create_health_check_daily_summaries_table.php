<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per health check and day with what its runs that day looked like, so the growth trends of the check's
 * detail page reach past the 7 days the health check history keeps (SOC-98).
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('health_check_daily_summaries', function (Blueprint $blueprint): void {
            $blueprint->id();

            $blueprint->string('check_name');

            $blueprint->date('date')->index();

            $blueprint->json('status_counts');

            $blueprint->json('measurements');

            $blueprint->timestamps();

            $blueprint->unique(['check_name', 'date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('health_check_daily_summaries');
    }
};
