<?php

declare(strict_types=1);

/**
 * Texts of the system page: versions, environment, drivers, cached files and services.
 */
return [
    'title' => 'Sistema',
    'navigation_label' => 'Sistema',
    'description' => 'Versiones, entorno y drivers con los que corre la aplicación.',
    'groups' => [
        'versions' => 'Versiones',
        'environment' => 'Entorno',
        'drivers' => 'Drivers',
        'optimization' => 'Archivos en caché',
        'services' => 'Servicios',
    ],
    'rows' => [
        'php' => 'PHP',
        'laravel' => 'Laravel',
        'filament' => 'Filament',
        'livewire' => 'Livewire',
        'horizon' => 'Horizon',
        'laravel_health' => 'Laravel Health',
        'schedule_monitor' => 'Schedule Monitor',
        'environment' => 'Entorno',
        'debug_mode' => 'Modo debug',
        'timezone' => 'Zona horaria',
        'locale' => 'Idioma',
        'database' => 'Base de datos',
        'cache' => 'Caché',
        'queue' => 'Cola',
        'session' => 'Sesión',
        'mail' => 'Correo',
        'broadcasting' => 'Broadcasting',
        'config_cache' => 'Configuración',
        'routes_cache' => 'Rutas',
        'events_cache' => 'Eventos',
        'views_cache' => 'Vistas',
        'reverb' => 'Reverb',
    ],
    'values' => [
        'enabled' => 'Activado',
        'disabled' => 'Desactivado',
        'cached' => 'En caché',
        'not_cached' => 'Sin caché',
        'not_installed' => 'No instalado',
        'no_data' => 'Sin datos todavía',
        'healthy' => 'Funciona',
        'warning' => 'Con una advertencia',
        'failing' => 'Con fallos',
    ],
    'checked_at' => 'Última revisión: :date',
];
