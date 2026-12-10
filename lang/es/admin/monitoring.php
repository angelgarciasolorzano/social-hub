<?php

declare(strict_types=1);

/**
 * Texts of the monitoring pages of the admin panel: the health page of the laravel-health plugin and
 * the scheduled tasks page with its overview cards, table, statuses, run history, "run now" action and
 * empty state.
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
            'next_run_at' => 'Próxima ejecución',
            'duration' => 'Duración',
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
            'late' => 'Atrasada',
            'skipped' => 'Omitida',
        ],
        'never_scheduled' => 'Sin programar',
        'duration_seconds' => ':seconds s',
        'duration_minutes' => ':minutes min :seconds s',
        'filters' => [
            'status' => 'Estado',
        ],
        'overview' => [
            'heading' => 'Resumen',
            'description' => 'Cómo se ejecutaron las tareas programadas en los últimos días.',
            'trend' => 'Tendencia de los últimos 7 días',
            'monitored' => [
                'title' => 'Tareas monitoreadas',
                'caption' => 'Registradas con schedule-monitor:sync',
                'never_ran' => '{0} Todas se ejecutaron al menos una vez|{1} :count nunca se ejecutó|[2,*] :count nunca se ejecutaron',
            ],
            'runs' => [
                'title' => 'Ejecuciones',
                'caption' => 'En las últimas 24 horas',
            ],
            'failures' => [
                'title' => 'Fallos',
                'caption' => 'En los últimos 7 días',
                'none' => 'Sin fallos',
                'some' => '{1} :count tarea falló|[2,*] :count tareas fallaron',
            ],
            'late' => [
                'title' => 'Atrasadas',
                'caption' => 'No se ejecutaron a su hora',
                'none' => 'Todas a tiempo',
                'some' => 'Revisa las tareas marcadas como atrasadas',
            ],
            'next' => [
                'title' => 'Próxima tarea',
                'none' => 'No hay tareas próximas',
            ],
        ],
        'history' => [
            'action' => 'Ver historial',
            'heading' => 'Historial de :task',
            'description' => 'Las últimas :count ejecuciones, de la más reciente a la más antigua.',
            'empty' => 'Esta tarea todavía no se ha ejecutado.',
            'results' => [
                'starting' => 'En curso',
                'finished' => 'Terminada',
                'failed' => 'Fallida',
                'skipped' => 'Omitida',
            ],
            'duration' => 'Duración',
            'memory' => 'Memoria',
            'exit_code' => 'Código de salida',
            'error' => 'Error',
        ],
        'run_now' => [
            'action' => 'Ejecutar ahora',
            'confirmation_heading' => '¿Ejecutar :task ahora?',
            'confirmation_description' => 'La tarea se ejecuta en este momento, fuera de su horario. Su próxima ejecución no cambia.',
            'confirm' => 'Ejecutar',
            'succeeded' => ':task se ejecutó correctamente.',
            'failed' => ':task terminó con errores (código de salida :code).',
            'not_allowed' => 'Esta tarea no se puede ejecutar desde el panel.',
        ],
        'empty_state' => [
            'heading' => 'No hay tareas programadas monitoreadas',
            'description' => 'Ejecuta php artisan schedule-monitor:sync para registrar las tareas programadas.',
        ],
    ],
];
