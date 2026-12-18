<?php

declare(strict_types=1);

/**
 * Texts that several monitoring pages of the admin panel share: the navigation group, the components, the counters of
 * the navigation and the weekly summary. Each page has its own file (`health`, `scheduled-tasks`, `queue`,
 * `incidents`, `reports` and `system-info`).
 */
return [
    'navigation_group' => 'Administración',

    'components' => [
        'status_header' => [
            'problem' => 'Problema activo',
            'since' => 'Desde :time',
        ],
        'run_strip' => [
            'legend' => 'Qué significa cada marca',
            'item' => ':date: :result',
            'empty' => 'Todavía no hay ejecuciones para mostrar.',
            'results' => [
                'finished' => 'Terminada',
                'failed' => 'Fallida',
                'missed' => 'No se ejecutó',
                'skipped' => 'Omitida',
                'running' => 'En curso',
                'pending' => 'Por empezar',
                'no_data' => 'Sin datos',
            ],
        ],
        'next_runs' => [
            'next' => 'La siguiente',
            'empty' => 'Sin programar',
        ],
        'timeline' => [
            'empty' => 'Todavía no ha pasado nada.',
        ],
        'status_summary' => [
            'empty' => 'Todavía no hay nada que resumir.',
            'without_elements' => 'En cero: :statuses',
        ],
        'gauge' => [
            'current' => 'Valor actual',
            'limit' => 'Límite',
            'projection' => 'Proyección',
            'over_limit' => 'Por encima del límite',
        ],
    ],

    'navigation_badges' => [
        'health' => '{1} :count comprobación falla|[2,*] :count comprobaciones fallan',
        'scheduled_tasks' => '{1} :count tarea atrasada o fallida|[2,*] :count tareas atrasadas o fallidas',
        'queue' => '{1} :count trabajo falló en las últimas 24 horas|[2,*] :count trabajos fallaron en las últimas 24 horas',
        'incidents' => '{1} :count incidente sin resolver|[2,*] :count incidentes sin resolver',
    ],

    'digest' => [
        'subject' => '[:app] Resumen semanal: del :from al :until',
        'greeting' => 'Resumen semanal del monitoreo',
        'body' => 'Cómo estuvo el sistema del :from al :until.',
        'date_format' => 'j M Y',
        'availability' => [
            'heading' => 'Disponibilidad',
            'all_healthy' => 'Todas las comprobaciones estuvieron bien toda la semana.',
            'check' => ':check: :percentage %',
            'no_data' => 'No hay resultados de las comprobaciones de salud de la semana.',
        ],
        'incidents' => [
            'heading' => 'Incidentes',
            'none' => 'No hubo incidentes.',
            'count' => '{1} :count incidente|[2,*] :count incidentes',
            'incident' => ':target: :severity, :duration',
            'unresolved' => '{1} :count sigue sin resolver|[2,*] :count siguen sin resolver',
            'more' => '{1} Y :count más|[2,*] Y :count más',
        ],
        'scheduled_tasks' => [
            'heading' => 'Tareas programadas',
            'none' => 'Ninguna tarea falló.',
            'task' => '{1} :task: :count fallo|[2,*] :task: :count fallos',
        ],
        'database' => [
            'heading' => 'Base de datos',
            'growth' => 'Pasó de :from a :until.',
            'no_data' => 'No hay suficientes mediciones para comparar.',
        ],
        'backups' => [
            'heading' => 'Respaldos',
            'newest' => 'Último respaldo: :date',
            'no_data' => 'No se conoce la fecha del último respaldo.',
        ],
        'action' => 'Abrir el panel',
    ],
];
