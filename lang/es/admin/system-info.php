<?php

declare(strict_types=1);

/**
 * Texts of the system page: services first, then the technical sheet with versions, environment, drivers and cached files.
 */
return [
    'title' => 'Sistema',
    'navigation_label' => 'Sistema',
    'description' => 'Servicios, versiones, entorno y drivers con los que corre la aplicación.',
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
    'services' => [
        'all_healthy' => '{1} El servicio funciona|[2,*] Los :count servicios funcionan',
        'all_healthy_description' => 'Tiempo real y cola al día según su última comprobación.',
        'with_problems' => '{1} :problems de :count servicios tiene problemas|[2,*] :problems de :count servicios tienen problemas',
        'with_problems_description' => '{1} :names tiene problemas: revisa su comprobación.|[2,*] :names tienen problemas: revisa sus comprobaciones.',
        'no_data' => 'Todavía no hay comprobaciones de los servicios',
        'no_data_description' => 'Aparecen aquí después de la primera ejecución de las comprobaciones de salud.',
        'descriptions' => [
            'reverb' => 'Notificaciones en tiempo real',
            'horizon' => 'Procesa la cola de trabajos',
        ],
        'problem_since' => ':message · desde :since',
        'view_check' => 'Ver comprobación',
    ],
    'sheet' => [
        'heading' => 'Ficha técnica',
        'description' => 'Las versiones, el entorno, los drivers y los archivos en caché con los que corre la aplicación.',
        'descriptions' => [
            'versions' => 'Del lenguaje, del framework y de los paquetes del panel.',
            'environment' => 'Cómo está configurada la aplicación en este servidor.',
            'drivers' => 'Dónde guarda y por dónde envía sus datos cada servicio.',
            'optimization' => 'Los archivos que Laravel genera para arrancar más rápido.',
        ],
        'local_environment' => 'Entorno local',
        'optimize_hint' => 'En producción conviene generarlos con :command.',
    ],
    'checked_at' => 'Última revisión: :date',
];
