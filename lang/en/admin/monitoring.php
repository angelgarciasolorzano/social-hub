<?php

declare(strict_types=1);

/**
 * Texts of the monitoring pages of the admin panel: the health page of the laravel-health plugin and
 * the scheduled tasks page with its overview cards, table, statuses, run history, "run now" action and
 * empty state.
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
            'next_run_at' => 'Next run',
            'duration' => 'Duration',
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
            'late' => 'Late',
            'skipped' => 'Skipped',
        ],
        'never_scheduled' => 'Not scheduled',
        'duration_seconds' => ':seconds s',
        'duration_minutes' => ':minutes min :seconds s',
        'filters' => [
            'status' => 'Status',
        ],
        'overview' => [
            'heading' => 'Overview',
            'description' => 'How the scheduled tasks ran in the last days.',
            'trend' => 'Trend of the last 7 days',
            'monitored' => [
                'title' => 'Monitored tasks',
                'caption' => 'Registered with schedule-monitor:sync',
                'never_ran' => '{0} All have run at least once|{1} :count has never run|[2,*] :count have never run',
            ],
            'runs' => [
                'title' => 'Runs',
                'caption' => 'In the last 24 hours',
            ],
            'failures' => [
                'title' => 'Failures',
                'caption' => 'In the last 7 days',
                'none' => 'No failures',
                'some' => '{1} :count task failed|[2,*] :count tasks failed',
            ],
            'late' => [
                'title' => 'Late',
                'caption' => 'Missed their last run',
                'none' => 'All on time',
                'some' => 'Review the tasks marked as late',
            ],
            'next' => [
                'title' => 'Next task',
                'none' => 'No upcoming task',
            ],
        ],
        'history' => [
            'action' => 'View history',
            'heading' => 'History of :task',
            'description' => 'The last :count runs, newest first.',
            'empty' => 'This task has not run yet.',
            'results' => [
                'starting' => 'Running',
                'finished' => 'Finished',
                'failed' => 'Failed',
                'skipped' => 'Skipped',
            ],
            'duration' => 'Duration',
            'memory' => 'Memory',
            'exit_code' => 'Exit code',
            'error' => 'Error',
        ],
        'run_now' => [
            'action' => 'Run now',
            'confirmation_heading' => 'Run :task now?',
            'confirmation_description' => 'The task runs right away, outside its schedule. It does not change its next run.',
            'confirm' => 'Run',
            'succeeded' => ':task ran successfully.',
            'failed' => ':task finished with errors (exit code :code).',
            'not_allowed' => 'This task cannot be run from the panel.',
        ],
        'empty_state' => [
            'heading' => 'No monitored scheduled tasks',
            'description' => 'Run php artisan schedule-monitor:sync to register the scheduled tasks.',
        ],
    ],
];
