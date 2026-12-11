<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Health check thresholds
    |--------------------------------------------------------------------------
    |
    | Limits of the health checks the admin panel's Health page shows. They
    | depend on the server, so each one can be overridden in the environment
    | via `SOCIALHUB_HEALTH_*`. Disk usage is a percentage, Redis and table
    | sizes are MB, the database size is GB and the backup age is hours: the
    | database backup runs once a day, so a little over a day leaves room for a
    | slow run without hiding a missed one.
    |
    */

    'health' => [
        'disk_warning_percentage' => (int) env('SOCIALHUB_HEALTH_DISK_WARNING_PERCENTAGE', 70),
        'disk_failure_percentage' => (int) env('SOCIALHUB_HEALTH_DISK_FAILURE_PERCENTAGE', 90),
        'redis_memory_warning_mb' => (int) env('SOCIALHUB_HEALTH_REDIS_MEMORY_WARNING_MB', 256),
        'redis_memory_failure_mb' => (int) env('SOCIALHUB_HEALTH_REDIS_MEMORY_FAILURE_MB', 512),
        'database_size_failure_gb' => (float) env('SOCIALHUB_HEALTH_DATABASE_SIZE_FAILURE_GB', 5),
        'backup_max_age_hours' => (int) env('SOCIALHUB_HEALTH_BACKUP_MAX_AGE_HOURS', 26),
        'backup_check_cache_minutes' => (int) env('SOCIALHUB_HEALTH_BACKUP_CHECK_CACHE_MINUTES', 60),
        'table_max_size_mb' => [
            'activity_log' => (int) env('SOCIALHUB_HEALTH_ACTIVITY_LOG_MAX_MB', 500),
            'health_check_result_history_items' => (int) env('SOCIALHUB_HEALTH_HEALTH_HISTORY_MAX_MB', 100),
            'monitored_scheduled_task_log_items' => (int) env('SOCIALHUB_HEALTH_SCHEDULED_TASK_LOG_MAX_MB', 50),
        ],
    ],
];
