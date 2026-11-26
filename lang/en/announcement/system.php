<?php

declare(strict_types=1);

/**
 * Texts of the system announcements every page can show (`modules/announcement`): the guest banner, the notice
 * stack, the news card in a corner or in the home feed, the dialog, and the errors when a close fails.
 */
return [
    'region' => 'System announcements',
    'feed_title' => 'News',
    'badge_new' => 'New',
    'close' => 'Close',
    'close_named' => 'Close the announcement: :title',
    'close_all' => 'Close all',
    'counter' => 'Notice :current of :total',
    'previous' => 'Previous announcement',
    'next' => 'Next announcement',
    'not_now' => 'Not now',
    'understood' => 'Understood',

    'categories' => [
        'feature' => 'New feature',
        'maintenance' => 'Maintenance',
        'security' => 'Security',
        'community' => 'Community',
    ],

    'types' => [
        'info' => 'Information',
        'warning' => 'Warning',
        'critical' => 'Important',
    ],

    'errors' => [
        'dismiss_failed' => 'The announcement could not be closed.',
        'too_many_attempts' => 'Too many attempts, wait a moment.',
    ],
];
