<?php

declare(strict_types=1);

/**
 * Texts of the system page: versions, environment, drivers, cached files and services.
 */
return [
    'title' => 'System',
    'navigation_label' => 'System',
    'description' => 'Versions, environment and drivers this application runs with.',
    'groups' => [
        'versions' => 'Versions',
        'environment' => 'Environment',
        'drivers' => 'Drivers',
        'optimization' => 'Cached files',
        'services' => 'Services',
    ],
    'rows' => [
        'php' => 'PHP',
        'laravel' => 'Laravel',
        'filament' => 'Filament',
        'livewire' => 'Livewire',
        'horizon' => 'Horizon',
        'laravel_health' => 'Laravel Health',
        'schedule_monitor' => 'Schedule Monitor',
        'environment' => 'Environment',
        'debug_mode' => 'Debug mode',
        'timezone' => 'Time zone',
        'locale' => 'Language',
        'database' => 'Database',
        'cache' => 'Cache',
        'queue' => 'Queue',
        'session' => 'Session',
        'mail' => 'Mail',
        'broadcasting' => 'Broadcasting',
        'config_cache' => 'Configuration',
        'routes_cache' => 'Routes',
        'events_cache' => 'Events',
        'views_cache' => 'Views',
        'reverb' => 'Reverb',
    ],
    'values' => [
        'enabled' => 'On',
        'disabled' => 'Off',
        'cached' => 'Cached',
        'not_cached' => 'Not cached',
        'not_installed' => 'Not installed',
        'no_data' => 'No data yet',
        'healthy' => 'Working',
        'warning' => 'With a warning',
        'failing' => 'Failing',
    ],
    'checked_at' => 'Last checked: :date',
];
