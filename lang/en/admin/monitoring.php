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
