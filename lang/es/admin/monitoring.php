<?php

declare(strict_types=1);

/**
 * Texts of the monitoring pages of the admin panel: the health page of the laravel-health plugin and
 * the scheduled tasks page with its table, statuses and empty state.
 */
return [
    'navigation_group' => 'Administración',

    'health' => [
        'navigation_label' => 'Salud',
        'checks' => [
            'database' => 'Base de datos',
            'cache' => 'Caché',
            'redis' => 'Redis',
            'queue' => 'Cola',
            'schedule' => 'Programador de tareas',
            'horizon' => 'Horizon',
            'reverb' => 'Reverb',
            'used_disk_space' => 'Espacio en disco',
            'debug_mode' => 'Modo debug',
            'environment' => 'Entorno',
        ],
    ],

    'scheduled_tasks' => [
        'title' => 'Tareas programadas',
        'navigation_label' => 'Tareas programadas',
        'date_format' => 'j M Y, H:i',
        'never' => 'Nunca',
        'columns' => [
            'name' => 'Tarea',
            'type' => 'Tipo',
            'cron_expression' => 'Horario',
            'last_started_at' => 'Último inicio',
            'last_finished_at' => 'Último fin',
            'last_failed_at' => 'Último fallo',
            'status' => 'Estado',
        ],
        'tasks' => [
            'activity_log_purge' => 'Limpieza del registro de actividad',
            'backup_monitor' => 'Revisión de los respaldos',
            'database_backup' => 'Respaldo de la base de datos',
            'horizon_snapshot' => 'Métricas de Horizon',
            'monitoring_history_prune' => 'Limpieza del historial de monitoreo',
            'trusted_devices_purge' => 'Limpieza de dispositivos de confianza',
        ],
        'types' => [
            'command' => 'Comando',
            'job' => 'Job',
            'closure' => 'Closure',
            'shell' => 'Shell',
        ],
        'schedules' => [
            'every_minute' => 'Cada minuto',
            'every_minutes' => 'Cada :minutes minutos',
            'hourly_at' => 'Cada hora, al minuto :minute',
            'daily_at' => 'Diario a las :time',
        ],
        'statuses' => [
            'finished' => 'Terminada',
            'failed' => 'Fallida',
            'running' => 'En ejecución',
            'never_ran' => 'Sin ejecuciones',
        ],
        'empty_state' => [
            'heading' => 'No hay tareas programadas monitoreadas',
            'description' => 'Ejecuta php artisan schedule-monitor:sync para registrar las tareas programadas.',
        ],
    ],
];
