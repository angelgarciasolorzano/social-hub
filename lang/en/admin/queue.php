<?php

declare(strict_types=1);

/**
 * Texts of the queue page: overview, queues, chart, failed jobs with their retry and discard actions, and
 * the failed job detail.
 */
return [
    'title' => 'Queue',
    'navigation_label' => 'Queue',
    'date_format' => 'M j, Y H:i:s',
    'open_horizon' => 'Open Horizon',
    'unknown_job' => 'Unknown job',
    'not_allowed' => 'You may not retry or discard failed jobs.',
    'seconds' => ':seconds s',
    'minutes' => ':minutes min :seconds s',
    'whole_minutes' => ':minutes min',
    'statuses' => [
        'running' => 'Running',
        'paused' => 'Paused',
        'inactive' => 'Inactive',
        'unavailable' => 'Not available',
    ],
    'unavailable' => [
        'heading' => 'Horizon is not available',
        'description' => 'The queue metrics could not be read from Redis. The failed jobs are still up to date.',
    ],
    'overview' => [
        'heading' => 'Overview',
        'description' => 'The state of the queue right now.',
        'status' => [
            'title' => 'Horizon',
            'caption' => 'Status of its supervisors',
        ],
        'pending' => [
            'title' => 'Pending jobs',
            'caption' => 'In every queue',
            'queues' => '{0} No queues|{1} :count queue|[2,*] :count queues',
        ],
        'wait' => [
            'title' => 'Longest wait',
            'caption' => 'In the :queue queue',
            'none' => 'No jobs waiting',
            'over_limit' => 'Over its limit of :seconds s',
            'within_limit' => 'Within its limit',
        ],
        'throughput' => [
            'title' => 'Jobs per minute',
            'caption' => 'Since the last snapshot',
            'footer' => 'Horizon saves a snapshot every five minutes',
        ],
        'failed' => [
            'title' => 'Failed jobs',
            'caption' => 'In the last 24 hours',
            'none' => 'No failures',
            'some' => '{1} :count job failed|[2,*] :count jobs failed',
        ],
    ],
    'workload' => [
        'heading' => 'Queues',
        'description' => 'The jobs waiting in each queue and how long a new job waits.',
        'columns' => [
            'name' => 'Queue',
            'pending' => 'Pending',
            'wait' => 'Wait',
            'processes' => 'Processes',
            'wait_limit' => 'Wait limit',
        ],
        'no_limit' => 'No limit',
        'empty_heading' => 'No queues',
        'empty_description' => 'Horizon is not working any queue right now.',
    ],
    'throughput_chart' => [
        'heading' => 'Jobs per minute',
        'description' => 'From the snapshots Horizon saves every five minutes.',
        'dataset' => 'Jobs per minute',
        'empty' => 'There are no snapshots yet.',
    ],
    'failed_jobs' => [
        'heading' => 'Failed jobs',
        'description' => 'Jobs that failed, newest first. They stay here until they are retried, discarded or pruned after 30 days.',
        'columns' => [
            'job' => 'Job',
            'queue' => 'Queue',
            'connection' => 'Connection',
            'failed_at' => 'Failed',
            'exception' => 'Error',
        ],
        'filters' => [
            'queue' => 'Queue',
            'job' => 'Job',
            'period' => 'Period',
            'periods' => [
                'day' => 'Last 24 hours',
                'week' => 'Last 7 days',
                'all' => 'All',
            ],
        ],
        'empty_heading' => 'No failed jobs',
        'empty_description' => 'Jobs that fail appear here.',
    ],
    'retry' => [
        'action' => 'Retry',
        'bulk_action' => 'Retry selected',
        'confirmation_heading' => 'Retry :job?',
        'bulk_confirmation_heading' => 'Retry the selected jobs?',
        'confirmation_description' => 'The job goes back onto its queue and leaves this list. If it fails again, it comes back as a new failure.',
        'confirm' => 'Retry',
        'done' => '{0} No job was retried: they no longer exist.|{1} :count job was retried.|[2,*] :count jobs were retried.',
    ],
    'forget' => [
        'action' => 'Discard',
        'bulk_action' => 'Discard selected',
        'confirmation_heading' => 'Discard :job?',
        'bulk_confirmation_heading' => 'Discard the selected jobs?',
        'confirmation_description' => 'The failure is deleted and the job does not run again. This cannot be undone.',
        'confirm' => 'Discard',
        'done' => '{0} No job was discarded: they no longer exist.|{1} :count job was discarded.|[2,*] :count jobs were discarded.',
    ],
    'detail' => [
        'title' => ':job',
        'breadcrumb' => 'Failed job',
        'back' => 'Back to the queue',
        'job_heading' => 'Job',
        'error_heading' => 'Error',
        'fields' => [
            'uuid' => 'ID',
            'job' => 'Job',
            'handler' => 'Handler',
            'queue' => 'Queue',
            'connection' => 'Connection',
            'attempts' => 'Attempts',
            'max_tries' => 'Maximum tries',
            'max_exceptions' => 'Maximum exceptions',
            'timeout' => 'Timeout',
            'backoff' => 'Wait between tries',
            'retry_until' => 'Retry until',
            'pushed_at' => 'Queued',
            'failed_at' => 'Failed',
        ],
        'not_set' => 'Not set',
        'message' => 'Message',
        'trace' => 'Stack trace',
        'payload_notice' => 'The job\'s data is not shown because it can hold personal data or secrets.',
    ],
];
