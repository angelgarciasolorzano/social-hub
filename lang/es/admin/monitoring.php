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
