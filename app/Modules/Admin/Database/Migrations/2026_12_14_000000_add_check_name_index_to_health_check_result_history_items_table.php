<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Health\Models\HealthCheckResultHistoryItem;

/**
 * An index by check and time on the health check history, which receives one row per check every minute. The
 * detail page of a check reads its history by name and date (SOC-98). The table belongs to laravel-health, so its
 * connection and name come from `HealthCheckResultHistoryItem`, like its own migration.
 */
return new class extends Migration
{
    private const string INDEX_NAME = 'health_history_check_name_created_at_index';

    public function up(): void
    {
        $healthCheckResultHistoryItem = new HealthCheckResultHistoryItem;

        Schema::connection($healthCheckResultHistoryItem->getConnectionName())
            ->table($healthCheckResultHistoryItem->getTable(), function (Blueprint $blueprint): void {
                $blueprint->index(['check_name', 'created_at'], self::INDEX_NAME);
            });
    }

    public function down(): void
    {
        $healthCheckResultHistoryItem = new HealthCheckResultHistoryItem;

        Schema::connection($healthCheckResultHistoryItem->getConnectionName())
            ->table($healthCheckResultHistoryItem->getTable(), function (Blueprint $blueprint): void {
                $blueprint->dropIndex(self::INDEX_NAME);
            });
    }
};
