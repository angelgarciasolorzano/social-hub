<?php

declare(strict_types=1);

/**
 * Texts that several monitoring pages of the admin panel share: the navigation group, the components, the counters of
 * the navigation and the weekly summary. Each page has its own file (`health`, `scheduled-tasks`, `queue`,
 * `incidents`, `reports` and `system-info`).
 */
return [
    'navigation_group' => 'Administration',

    'components' => [
        'status_header' => [
            'problem' => 'Active problem',
            'since' => 'Since :time',
        ],
        'run_strip' => [
            'legend' => 'What each mark means',
            'item' => ':date: :result',
            'empty' => 'There are no runs to show yet.',
            'results' => [
                'finished' => 'Finished',
                'failed' => 'Failed',
                'missed' => 'Did not run',
                'skipped' => 'Skipped',
                'running' => 'Running',
                'pending' => 'Waiting to start',
                'no_data' => 'No data',
            ],
        ],
        'next_runs' => [
            'next' => 'Next',
            'empty' => 'Not scheduled',
        ],
        'timeline' => [
            'empty' => 'Nothing has happened yet.',
        ],
        'status_summary' => [
            'empty' => 'There is nothing to summarize yet.',
            'without_elements' => 'At zero: :statuses',
        ],
        'gauge' => [
            'current' => 'Current value',
            'limit' => 'Limit',
            'projection' => 'Projection',
            'over_limit' => 'Over the limit',
        ],
    ],

    'navigation_badges' => [
        'health' => '{1} :count check fails|[2,*] :count checks fail',
        'scheduled_tasks' => '{1} :count late or failed task|[2,*] :count late or failed tasks',
        'queue' => '{1} :count job failed in the last 24 hours|[2,*] :count jobs failed in the last 24 hours',
        'incidents' => '{1} :count unresolved incident|[2,*] :count unresolved incidents',
    ],

    'digest' => [
        'subject' => '[:app] Weekly summary: :from to :until',
        'greeting' => 'Weekly monitoring summary',
        'body' => 'How the system did from :from to :until.',
        'date_format' => 'M j, Y',
        'availability' => [
            'heading' => 'Availability',
            'all_healthy' => 'Every check was healthy the whole week.',
            'check' => ':check: :percentage %',
            'no_data' => 'There are no health check results for the week.',
        ],
        'incidents' => [
            'heading' => 'Incidents',
            'none' => 'There were no incidents.',
            'count' => '{1} :count incident|[2,*] :count incidents',
            'incident' => ':target: :severity, :duration',
            'unresolved' => '{1} :count is still unresolved|[2,*] :count are still unresolved',
            'more' => '{1} And :count more|[2,*] And :count more',
        ],
        'scheduled_tasks' => [
            'heading' => 'Scheduled tasks',
            'none' => 'No task failed.',
            'task' => '{1} :task: :count failure|[2,*] :task: :count failures',
        ],
        'database' => [
            'heading' => 'Database',
            'growth' => 'It went from :from to :until.',
            'no_data' => 'There are not enough measurements to compare.',
        ],
        'backups' => [
            'heading' => 'Backups',
            'newest' => 'Latest backup: :date',
            'no_data' => 'The date of the latest backup is not known.',
        ],
        'action' => 'Open the panel',
    ],
];
