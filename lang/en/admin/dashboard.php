<?php

declare(strict_types=1);

/**
 * Texts of the admin dashboard widgets.
 */
return [
    'quick_links' => [
        'heading' => 'Quick access',
        'description' => 'Open an area you have permission to access.',
        'aria_label' => 'Dashboard quick links',
        'links' => [
            'users' => [
                'label' => 'Users',
                'description' => 'Review accounts and account status',
            ],
            'posts' => [
                'label' => 'Posts',
                'description' => 'Review posts and comments',
            ],
            'activity_log' => [
                'label' => 'Activity log',
                'description' => 'Review security and admin events',
            ],
            'backups' => [
                'label' => 'Backups',
                'description' => 'Check backup availability',
            ],
            'announcements' => [
                'label' => 'Announcements',
                'description' => 'Publish notices for application users',
            ],
        ],
    ],

    'operational_summary' => [
        'heading' => 'Operational summary',
        'account_status' => [
            'label' => 'Account status',
            'active' => '{1} :count active|[0,*] :count active',
            'suspended' => '{1} :count suspended|[0,*] :count suspended',
            'recent_changes' => '{1} :count status change in the last 7 days|[0,*] :count status changes in the last 7 days',
            'unavailable' => 'Account metrics could not be loaded',
        ],
        'activity' => [
            'label' => 'Activity (7 days)',
            'description' => 'Recorded events in the activity log',
            'unavailable' => 'Activity metrics could not be loaded',
        ],
        'backups' => [
            'label' => 'Latest backup',
            'none_found' => 'No backups found · 0/0 available',
            'available' => '{1} :available/:total available|[0,*] :available/:total available',
            'destination_healthy' => 'Destination healthy',
            'destination_needs_attention' => 'Destination needs attention',
            'unavailable' => 'Backup summary could not be loaded',
        ],
    ],

    'registration_summary' => [
        'heading' => 'Account overview',
        'accounts' => [
            'label' => 'Accounts',
            'value' => '{0} No accounts|{1} :count account · :percent verified|[2,*] :count accounts · :percent verified',
            'description' => 'All registered accounts and the share with a verified email address',
        ],
        'total' => [
            'label' => 'Total accounts',
            'description' => 'All registered user accounts',
        ],
        'verified' => [
            'label' => 'Verified accounts',
            'description' => 'Accounts with a verified email address',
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
        'filters' => [
            '7_days' => 'Last 7 days',
            '30_days' => 'Last 30 days',
            '90_days' => 'Last 90 days',
            '12_months' => 'Last 12 months',
        ],
        'date_formats' => [
            'day' => 'M j',
            'month' => 'M Y',
        ],
    ],

    'friendships_overview' => [
        'heading' => 'Friendships',
        'accepted' => [
            'label' => 'Friendships',
            'description' => 'Accepted friendships, by day accepted over the last 30 days',
        ],
        'pending' => [
            'label' => 'Pending requests',
            'description' => 'Requests waiting for an answer, by day sent over the last 30 days',
        ],
        'new' => [
            'label' => 'New friendships (30 days)',
            'description' => 'Friend requests accepted in the last 30 days',
        ],
    ],

    'key_indicators' => [
        'heading' => 'Key indicators',
        'change' => ':change compared with the previous 7 days',
        'no_previous_activity' => 'Nothing in the previous 7 days',
        'accounts' => [
            'label' => 'Accounts',
            'value' => '{0} No accounts|{1} :count account · :percent verified|[2,*] :count accounts · :percent verified',
        ],
        'active_users' => [
            'label' => 'Active users (7 days)',
            'description' => '{0} No suspended accounts|{1} :count suspended account|[2,*] :count suspended accounts',
        ],
        'posts' => [
            'label' => 'Posts (7 days)',
        ],
        'comments' => [
            'label' => 'Comments (7 days)',
        ],
        'announcements' => [
            'label' => 'Visible announcements',
            'description' => 'Approved announcements that users see now',
        ],
        'backup' => [
            'label' => 'Latest backup',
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
