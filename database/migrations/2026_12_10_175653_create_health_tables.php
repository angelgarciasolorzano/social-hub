<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Health\Models\HealthCheckResultHistoryItem;

/**
 * The health check history table. `config/health.php` stores the results with `HealthCheckResultHistoryItem`, so
 * its connection and table name come from that model.
 */
return new class extends Migration
{
    public function up(): void
    {
        $healthCheckResultHistoryItem = new HealthCheckResultHistoryItem;
        $connection = $healthCheckResultHistoryItem->getConnectionName();
        $tableName = $healthCheckResultHistoryItem->getTable();

        Schema::connection($connection)->create($tableName, function (Blueprint $blueprint): void {
            $blueprint->id();

            $blueprint->string('check_name');
            $blueprint->string('check_label');
            $blueprint->string('status');
            $blueprint->text('notification_message')->nullable();
            $blueprint->string('short_summary')->nullable();
            $blueprint->json('meta');
            $blueprint->timestamp('ended_at');
            $blueprint->uuid('batch');

            $blueprint->timestamps();
        });

        Schema::connection($connection)->table($tableName, function (Blueprint $blueprint): void {
            $blueprint->index('created_at');
            $blueprint->index('batch');
        });
    }

    public function down(): void
    {
        $healthCheckResultHistoryItem = new HealthCheckResultHistoryItem;
        $connection = $healthCheckResultHistoryItem->getConnectionName();
        $tableName = $healthCheckResultHistoryItem->getTable();

        Schema::connection($connection)->dropIfExists($tableName);
    }
};
