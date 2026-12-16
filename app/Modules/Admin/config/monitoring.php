<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\MonitoringSeverity;
use App\Modules\Admin\Enums\MonitoringTargetType;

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

    /*
    |--------------------------------------------------------------------------
    | Monitoring incidents
    |--------------------------------------------------------------------------
    |
    | `critical_targets` lists the health checks and scheduled tasks, by their
    | stored name, whose failures are critical unless an administrator changed
    | their severity in the panel; any other one is a warning. `channels` are
    | the channels of each severity's notices: critical ones go by mail and to
    | Slack and warnings only by mail, each channel only when its address
    | (`HEALTH_TO_ADDRESS`, `HEALTH_SLACK_WEBHOOK_URL`) has a value.
    |
    | `locale` is the language of the notices: the application's, whatever the
    | language of the administrator whose action sends one.
    |
    | A health check opens or recovers an incident after that many runs in a
    | row, so a failure that lasts one minute sends nothing.
    |
    */

    'incidents' => [
        'locale' => env('APP_LOCALE', 'en'),

        'critical_targets' => [
            MonitoringTargetType::HealthCheck->value => ['Database', 'Redis', 'Queue', 'Schedule', 'Horizon', 'Backups'],
            MonitoringTargetType::ScheduledTask->value => ['database-backup'],
        ],

        'channels' => [
            MonitoringSeverity::Critical->value => array_keys(array_filter([
                'mail' => filled(env('HEALTH_TO_ADDRESS')),
                'slack' => filled(env('HEALTH_SLACK_WEBHOOK_URL')),
            ])),
            MonitoringSeverity::Warning->value => array_keys(array_filter([
                'mail' => filled(env('HEALTH_TO_ADDRESS')),
            ])),
        ],

        'runs_to_open' => 2,
        'runs_to_recover' => 2,

        /*
        | A scheduled task is slow when its last run took more than
        | `slow_task_factor` times what it usually takes (the median of its
        | earlier runs) and at least `slow_task_minimum_extra_seconds` more,
        | with `slow_task_minimum_runs` earlier runs to compare with. A table
        | grows too fast when it grew more than `table_growth_factor` times what
        | it grew the week before and at least `table_growth_minimum_mb`.
        */
        'anomalies' => [
            'slow_task_factor' => 3,
            'slow_task_minimum_extra_seconds' => 30,
            'slow_task_minimum_runs' => 5,
            'table_growth_factor' => 2,
            'table_growth_minimum_mb' => 10,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Weekly digest
    |--------------------------------------------------------------------------
    |
    | The channels of the weekly summary of the monitoring, each one only when
    | its address (`HEALTH_TO_ADDRESS`, `HEALTH_SLACK_WEBHOOK_URL`) has a value.
    | Its language is the one of the incident notices.
    |
    */

    'digest' => [
        'channels' => array_keys(array_filter([
            'mail' => filled(env('HEALTH_TO_ADDRESS')),
            'slack' => filled(env('HEALTH_SLACK_WEBHOOK_URL')),
        ])),
    ],

    /*
    |--------------------------------------------------------------------------
    | Monitoring reports
    |--------------------------------------------------------------------------
    |
    | The disk of the PDF reports. It must be private, since they are only
    | downloaded through the panel, and shared when the web and the queue run
    | on different servers.
    |
    */

    'reports' => [
        'disk' => env('SOCIALHUB_REPORTS_DISK', 'local'),
    ],
];
