<?php

declare(strict_types=1);

/**
 * Texts of the monitoring pages of the admin panel: the health page of the laravel-health plugin and
 * the scheduled tasks page with its table, statuses and empty state.
 */
return [
    'navigation_group' => 'Administration',

    'health' => [
        'navigation_label' => 'Health',
        'checks' => [
            'database' => 'Database',
            'cache' => 'Cache',
            'redis' => 'Redis',
            'queue' => 'Queue',
            'schedule' => 'Scheduler',
            'horizon' => 'Horizon',
            'reverb' => 'Reverb',
            'used_disk_space' => 'Disk space',
            'debug_mode' => 'Debug mode',
            'environment' => 'Environment',
        ],
    ],

    'scheduled_tasks' => [
        'title' => 'Scheduled tasks',
        'navigation_label' => 'Scheduled tasks',
        'date_format' => 'M j, Y H:i',
        'never' => 'Never',
        'columns' => [
            'name' => 'Task',
            'type' => 'Type',
            'cron_expression' => 'Schedule',
            'last_started_at' => 'Last start',
            'last_finished_at' => 'Last finish',
            'last_failed_at' => 'Last failure',
            'status' => 'Status',
        ],
        'tasks' => [
            'activity_log_purge' => 'Activity log cleanup',
            'backup_monitor' => 'Backup health check',
            'database_backup' => 'Database backup',
            'horizon_snapshot' => 'Horizon metrics snapshot',
            'monitoring_history_prune' => 'Monitoring history cleanup',
            'trusted_devices_purge' => 'Trusted devices cleanup',
        ],
        'types' => [
            'command' => 'Command',
            'job' => 'Job',
            'closure' => 'Closure',
            'shell' => 'Shell',
        ],
        'schedules' => [
            'every_minute' => 'Every minute',
            'every_minutes' => 'Every :minutes minutes',
            'hourly_at' => 'Every hour at minute :minute',
            'daily_at' => 'Daily at :time',
        ],
        'statuses' => [
            'finished' => 'Finished',
            'failed' => 'Failed',
            'running' => 'Running',
            'never_ran' => 'Never ran',
        ],
        'empty_state' => [
            'heading' => 'No monitored scheduled tasks',
            'description' => 'Run php artisan schedule-monitor:sync to register the scheduled tasks.',
        ],
    ],
];
