<?php

declare(strict_types=1);

/**
 * Texts of the admin dashboard widgets.
 */
return [
    'registration_summary' => [
        'heading' => 'Account overview',
        'accounts' => [
            'label' => 'Accounts',
            'value' => '{0} No accounts|{1} :count account · :percent verified|[2,*] :count accounts · :percent verified',
            'description' => 'All registered accounts and the share with a verified email address',
        ],
        'pending' => [
            'label' => 'Pending verification',
            'description' => 'Accounts waiting to verify their email address',
        ],
    ],

    'registrations_chart' => [
        'heading' => 'New user registrations',
        'description' => 'Track account registrations over time.',
        'empty_heading' => 'No registrations yet',
        'empty_description' => 'There are no account registrations in this period.',
        'dataset' => 'Registrations',
    ],

    'friendships_overview' => [
        'heading' => 'Friendships',
        'description' => 'How people are connecting with each other.',
        'trend' => 'Trend over the last 30 days',
        'accepted' => [
            'label' => 'Friendships',
            'hint' => 'Accepted in total',
        ],
        'pending' => [
            'label' => 'Pending requests',
            'hint' => 'Waiting for an answer',
        ],
        'new' => [
            'label' => 'New friendships (30 days)',
            'hint' => 'Accepted in the last 30 days',
        ],
    ],

    'key_indicators' => [
        'heading' => 'Key indicators',
        'description' => 'The last 7 days compared with the 7 before.',
        'trend' => 'Trend over the last 7 days',
        'vs_previous' => 'vs. previous 7 days',
        'no_previous' => 'No data for the previous 7 days',
        'no_change' => 'Same as the previous 7 days',
        'accounts' => [
            'title' => 'Accounts',
            'caption' => ':percent verified',
            'new' => '{0} No new accounts in 7 days|{1} :count new in 7 days|[2,*] :count new in 7 days',
        ],
        'active_users' => [
            'title' => 'Active users',
            'caption' => 'Signed in during the last 7 days',
            'suspended' => '{0} No suspended accounts|{1} :count suspended account|[2,*] :count suspended accounts',
        ],
        'posts' => [
            'title' => 'Posts',
            'caption' => 'Created in the last 7 days',
        ],
        'comments' => [
            'title' => 'Comments',
            'caption' => 'Written in the last 7 days',
        ],
        'announcements' => [
            'title' => 'Announcements',
            'caption' => 'Approved and showing now',
            'showing' => 'Showing to users',
            'none_showing' => 'None showing',
        ],
        'backup' => [
            'title' => 'Latest backup',
            'caption' => '{0} No backups stored|{1} :count backup available|[2,*] :count backups available',
            'never' => 'Never',
            'action' => 'View backups',
            'status' => [
                'healthy' => 'Up to date',
                'stale' => 'Out of date',
                'none' => 'No backups',
                'needs_attention' => 'Needs attention',
                'unavailable' => 'Unavailable',
            ],
            'unavailable' => 'The backup summary could not be loaded',
        ],
    ],

    'backup_summary' => [
        'none_found' => 'No backups found · 0/0 available',
        'available' => '{1} :available/:total available|[0,*] :available/:total available',
        'destination_healthy' => 'Destination healthy',
        'destination_needs_attention' => 'Destination needs attention',
        'problems' => [
            'destination' => 'The backup destination needs attention',
            'unavailable_backups' => '{1} :count backup is not available|[2,*] :count backups are not available',
            'none' => 'There are no backups yet',
            'stale' => 'The latest backup is more than :hours hours old',
        ],
    ],

    'content_activity_chart' => [
        'heading' => 'Content activity',
        'description' => 'Posts, comments and likes created over time.',
        'empty_heading' => 'No content activity yet',
        'empty_description' => 'There are no posts, comments or likes in this period.',
        'datasets' => [
            'posts' => 'Posts',
            'comments' => 'Comments',
            'likes' => 'Likes',
        ],
    ],

    'account_status_chart' => [
        'heading' => 'Account status',
        'description' => 'Active, unverified and suspended accounts.',
        'empty_heading' => 'No accounts yet',
        'empty_description' => 'There are no registered accounts.',
        'dataset' => 'Accounts',
        'slices' => [
            'active_verified' => 'Active and verified',
            'active_unverified' => 'Active, not verified',
            'suspended' => 'Suspended',
        ],
    ],

    'recent_activity' => [
        'heading' => 'Recent activity',
        'description' => 'The latest events of the activity log.',
        'view_all' => 'View the full log',
        'empty_heading' => 'No activity yet',
        'empty_description' => 'Events appear here as they are recorded.',
    ],

    'needs_attention' => [
        'heading' => 'Needs attention',
        'description' => 'What is waiting for an administrator.',
        'empty_heading' => 'Nothing pending',
        'empty_description' => 'Everything is in order.',
        'announcements' => [
            'heading' => 'Announcements to review',
            'pending' => '{1} :count announcement is waiting for review|[2,*] :count announcements are waiting for review',
            'overdue' => '{1} :count has waited more than :days days|[2,*] :count have waited more than :days days',
            'action' => 'Review announcements',
        ],
        'suspended_accounts' => [
            'heading' => 'Recently suspended accounts',
            'suspended_at' => 'Suspended :time',
        ],
        'backups' => [
            'heading' => 'Backups',
            'unavailable' => 'The backup status could not be loaded',
            'action' => 'Open backups',
        ],
        'incidents' => [
            'heading' => 'Incidents',
            'unresolved' => '{1} :count unresolved incident|[2,*] :count unresolved incidents',
            'since' => 'Since :time',
            'reviewed_by' => 'Reviewed by :name',
            'nobody' => 'Nobody is reviewing it',
            'action' => 'Open incidents',
            'unresolved_short' => '{1} :count unresolved|[2,*] :count unresolved',
            'opened_at' => 'Opened on :date',
            'more' => '{1} and :count more in Incidents|[2,*] and :count more in Incidents',
        ],
        'health_checks' => [
            'heading' => 'Health checks',
            'failed' => '{1} :count check failed|[2,*] :count checks failed',
            'warning' => '{1} :count check has a warning|[2,*] :count checks have a warning',
            'action' => 'Open health',
        ],
        'scheduled_tasks' => [
            'heading' => 'Scheduled tasks',
            'late' => '{1} :count task is late|[2,*] :count tasks are late',
            'failed' => '{1} :count task failed on its last run|[2,*] :count tasks failed on their last run',
            'action' => 'Open scheduled tasks',
        ],
        'queue' => [
            'heading' => 'Queue',
            'failed' => '{1} :count job failed in the last 24 hours|[2,*] :count jobs failed in the last 24 hours',
            'long_wait' => 'The :queue queue waits :seconds s, over its limit of :limit s',
            'inactive' => 'Horizon is not running',
            'paused' => 'Horizon is paused',
            'unavailable' => 'The queue status could not be loaded',
            'action' => 'Open queue',
        ],
    ],

    'system_health' => [
        'heading' => 'System health',
        'description' => 'The state of the health checks.',
        'empty_heading' => 'No health results yet',
        'empty_description' => 'Results appear here after the first health check run.',
        'last_checked' => 'Last checked :time',
        'statuses' => [
            'ok' => 'Healthy',
            'warning' => 'Warning',
            'failed' => 'Failed',
        ],
        'overall' => [
            'ok' => 'All systems healthy',
            'warning' => 'Some checks have warnings',
            'failed' => 'Some checks failed',
        ],
        'scheduled_tasks' => [
            'label' => 'Scheduled tasks',
            'healthy' => 'All tasks on time',
            'problems' => '{1} :count task needs attention|[2,*] :count tasks need attention',
        ],
        'uptime' => 'Uptime, 24 hours',
        'uptime_value' => ':percentage %',
        'uptime_week' => ':percentage % in 7 days',
        'no_runs' => 'No runs',
        'hourly' => 'By hour',
        'hour' => ':hour · :percentage %',
        'hour_no_runs' => ':hour · no runs',
        'actions' => [
            'health' => 'Open health',
            'scheduled_tasks' => 'Open scheduled tasks',
        ],
    ],

    'running_announcements' => [
        'heading' => 'Running announcements',
        'description' => 'Announcements users see now, with their clicks and closes.',
        'empty_heading' => 'No running announcements',
        'empty_description' => 'Approved announcements appear here while they run.',
        'no_end' => 'No end date',
        'columns' => [
            'title' => 'Announcement',
            'display' => 'Presentation',
            'ends_at' => 'Ends',
            'clicks' => 'Clicks',
            'dismissals' => 'Closes',
        ],
    ],

    'chart_filters' => [
        '7_days' => 'Last 7 days',
        '30_days' => 'Last 30 days',
        '90_days' => 'Last 90 days',
        '12_months' => 'Last 12 months',
    ],

    'chart_date_formats' => [
        'day' => 'M j',
        'month' => 'M Y',
    ],
];
