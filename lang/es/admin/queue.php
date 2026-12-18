<?php

declare(strict_types=1);

/**
 * Texts of the queue page: overview, queues, chart, failed jobs with their retry and discard actions, and
 * the failed job detail.
 */
return [
    'title' => 'Cola',
    'navigation_label' => 'Cola',
    'date_format' => 'j M Y, H:i:s',
    'open_horizon' => 'Abrir Horizon',
    'unknown_job' => 'Trabajo desconocido',
    'not_allowed' => 'No tienes permiso para reintentar ni descartar trabajos fallidos.',
    'seconds' => ':seconds s',
    'minutes' => ':minutes min :seconds s',
    'whole_minutes' => ':minutes min',
    'statuses' => [
        'running' => 'Activo',
        'paused' => 'En pausa',
        'inactive' => 'Inactivo',
        'unavailable' => 'No disponible',
    ],
    'unavailable' => [
        'heading' => 'Horizon no está disponible',
        'description' => 'No se pudieron leer las métricas de la cola desde Redis. Los trabajos fallidos siguen al día.',
    ],
    'overview' => [
        'heading' => 'Resumen',
        'description' => 'El estado de la cola en este momento.',
        'status' => [
            'title' => 'Horizon',
            'caption' => 'Estado de sus supervisores',
        ],
        'pending' => [
            'title' => 'Trabajos pendientes',
            'caption' => 'En todas las colas',
            'queues' => '{0} Ninguna cola|{1} :count cola|[2,*] :count colas',
        ],
        'wait' => [
            'title' => 'Espera más larga',
            'caption' => 'En la cola :queue',
            'none' => 'Ningún trabajo esperando',
            'over_limit' => 'Pasa su límite de :seconds s',
            'within_limit' => 'Dentro de su límite',
        ],
        'throughput' => [
            'title' => 'Trabajos por minuto',
            'caption' => 'Desde la última instantánea',
            'footer' => 'Horizon guarda una instantánea cada cinco minutos',
        ],
        'failed' => [
            'title' => 'Trabajos fallidos',
            'caption' => 'En las últimas 24 horas',
            'none' => 'Sin fallos',
            'some' => '{1} :count trabajo falló|[2,*] :count trabajos fallaron',
        ],
    ],
    'workload' => [
        'heading' => 'Colas',
        'description' => 'Los trabajos que esperan en cada cola y cuánto espera un trabajo nuevo.',
        'columns' => [
            'name' => 'Cola',
            'pending' => 'Pendientes',
            'wait' => 'Espera',
            'processes' => 'Procesos',
            'wait_limit' => 'Límite de espera',
        ],
        'no_limit' => 'Sin límite',
        'empty_heading' => 'No hay colas',
        'empty_description' => 'Horizon no está trabajando ninguna cola en este momento.',
    ],
    'throughput_chart' => [
        'heading' => 'Trabajos por minuto',
        'description' => 'Según las instantáneas que Horizon guarda cada cinco minutos.',
        'dataset' => 'Trabajos por minuto',
        'empty' => 'Todavía no hay instantáneas.',
    ],
    'failed_jobs' => [
        'heading' => 'Trabajos fallidos',
        'description' => 'Los trabajos que fallaron, del más nuevo al más viejo. Quedan aquí hasta que se reintentan, se descartan o se podan a los 30 días.',
        'columns' => [
            'job' => 'Trabajo',
            'queue' => 'Cola',
            'connection' => 'Conexión',
            'failed_at' => 'Falló',
            'exception' => 'Error',
        ],
        'filters' => [
            'queue' => 'Cola',
            'job' => 'Trabajo',
            'period' => 'Período',
            'periods' => [
                'day' => 'Últimas 24 horas',
                'week' => 'Últimos 7 días',
                'all' => 'Todos',
            ],
        ],
        'empty_heading' => 'No hay trabajos fallidos',
        'empty_description' => 'Los trabajos que fallen aparecerán aquí.',
    ],
    'retry' => [
        'action' => 'Reintentar',
        'bulk_action' => 'Reintentar seleccionados',
        'confirmation_heading' => '¿Reintentar :job?',
        'bulk_confirmation_heading' => '¿Reintentar los trabajos seleccionados?',
        'confirmation_description' => 'El trabajo vuelve a su cola y sale de esta lista. Si vuelve a fallar, aparece como un fallo nuevo.',
        'confirm' => 'Reintentar',
        'done' => '{0} No se reintentó ningún trabajo: ya no existen.|{1} Se reintentó :count trabajo.|[2,*] Se reintentaron :count trabajos.',
    ],
    'forget' => [
        'action' => 'Descartar',
        'bulk_action' => 'Descartar seleccionados',
        'confirmation_heading' => '¿Descartar :job?',
        'bulk_confirmation_heading' => '¿Descartar los trabajos seleccionados?',
        'confirmation_description' => 'El fallo se borra y el trabajo no vuelve a correr. No se puede deshacer.',
        'confirm' => 'Descartar',
        'done' => '{0} No se descartó ningún trabajo: ya no existen.|{1} Se descartó :count trabajo.|[2,*] Se descartaron :count trabajos.',
    ],
    'detail' => [
        'title' => ':job',
        'breadcrumb' => 'Trabajo fallido',
        'back' => 'Volver a la cola',
        'job_heading' => 'Trabajo',
        'error_heading' => 'Error',
        'fields' => [
            'uuid' => 'ID',
            'job' => 'Trabajo',
            'handler' => 'Manejador',
            'queue' => 'Cola',
            'connection' => 'Conexión',
            'attempts' => 'Intentos',
            'max_tries' => 'Intentos máximos',
            'max_exceptions' => 'Excepciones máximas',
            'timeout' => 'Tiempo límite',
            'backoff' => 'Espera entre intentos',
            'retry_until' => 'Reintentar hasta',
            'pushed_at' => 'Encolado',
            'failed_at' => 'Falló',
        ],
        'not_set' => 'Sin definir',
        'message' => 'Mensaje',
        'trace' => 'Traza',
        'payload_notice' => 'Los datos del trabajo no se muestran porque pueden contener datos personales o secretos.',
    ],
];
