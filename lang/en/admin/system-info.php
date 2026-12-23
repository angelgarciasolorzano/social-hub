<?php

declare(strict_types=1);

/**
 * Texts of the system page: services first, then the technical sheet with versions, environment, drivers and cached files.
 */
return [
    'title' => 'System',
    'navigation_label' => 'System',
    'description' => 'Services, versions, environment and drivers this application runs with.',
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
    'services' => [
        'all_healthy' => '{1} The service is working|[2,*] All :count services are working',
        'all_healthy_description' => 'Real time and queue up to date as of their last check.',
        'with_problems' => '{1} :problems of :count services has problems|[2,*] :problems of :count services have problems',
        'with_problems_description' => '{1} :names has problems: check its health check.|[2,*] :names have problems: check their health checks.',
        'no_data' => 'No checks of the services yet',
        'no_data_description' => 'They show up here after the health checks run for the first time.',
        'descriptions' => [
            'reverb' => 'Real-time notifications',
            'horizon' => 'Processes the job queue',
        ],
        'problem_since' => ':message · since :since',
        'view_check' => 'View check',
    ],
    'sheet' => [
        'heading' => 'Technical sheet',
        'description' => 'The versions, environment, drivers and cached files the application runs with.',
        'descriptions' => [
            'versions' => 'Of the language, the framework and the panel packages.',
            'environment' => 'How the application is set up on this server.',
            'drivers' => 'Where each service stores and sends its data.',
            'optimization' => 'The files Laravel builds to start faster.',
        ],
        'local_environment' => 'Local environment',
        'optimize_hint' => 'In production, generate them with :command.',
    ],
    'checked_at' => 'Last checked: :date',
];
