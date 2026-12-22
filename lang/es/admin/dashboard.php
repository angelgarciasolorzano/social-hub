<?php

declare(strict_types=1);

/**
 * Texts of the admin dashboard widgets.
 */
return [
    'registration_summary' => [
        'heading' => 'Resumen de cuentas',
        'accounts' => [
            'label' => 'Cuentas',
            'value' => '{0} Sin cuentas|{1} :count cuenta · :percent verificada|[2,*] :count cuentas · :percent verificadas',
            'description' => 'Todas las cuentas registradas y la parte con el correo electrónico verificado',
        ],
        'pending' => [
            'label' => 'Verificación pendiente',
            'description' => 'Cuentas que aún no verifican su correo electrónico',
        ],
    ],

    'registrations_chart' => [
        'heading' => 'Nuevos registros de usuarios',
        'description' => 'Sigue los registros de cuentas a lo largo del tiempo.',
        'empty_heading' => 'Aún no hay registros',
        'empty_description' => 'No hay registros de cuentas en este periodo.',
        'dataset' => 'Registros',
    ],

    'friendships_overview' => [
        'heading' => 'Amistades',
        'description' => 'Cómo se están conectando las personas.',
        'trend' => 'Tendencia de los últimos 30 días',
        'accepted' => [
            'label' => 'Amistades',
            'hint' => 'Aceptadas en total',
        ],
        'pending' => [
            'label' => 'Solicitudes pendientes',
            'hint' => 'Esperan respuesta',
        ],
        'new' => [
            'label' => 'Amistades nuevas (30 días)',
            'hint' => 'Aceptadas en los últimos 30 días',
        ],
    ],

    'key_indicators' => [
        'heading' => 'Indicadores clave',
        'description' => 'Los últimos 7 días comparados con los 7 anteriores.',
        'trend' => 'Tendencia de los últimos 7 días',
        'vs_previous' => 'frente a los 7 días anteriores',
        'no_previous' => 'Sin datos de los 7 días anteriores',
        'no_change' => 'Igual que los 7 días anteriores',
        'accounts' => [
            'title' => 'Cuentas',
            'caption' => ':percent verificadas',
            'new' => '{0} Ninguna cuenta nueva en 7 días|{1} :count nueva en 7 días|[2,*] :count nuevas en 7 días',
        ],
        'active_users' => [
            'title' => 'Usuarios activos',
            'caption' => 'Iniciaron sesión en los últimos 7 días',
            'suspended' => '{0} Ninguna cuenta suspendida|{1} :count cuenta suspendida|[2,*] :count cuentas suspendidas',
        ],
        'posts' => [
            'title' => 'Publicaciones',
            'caption' => 'Creadas en los últimos 7 días',
        ],
        'comments' => [
            'title' => 'Comentarios',
            'caption' => 'Escritos en los últimos 7 días',
        ],
        'announcements' => [
            'title' => 'Anuncios',
            'caption' => 'Aprobados y visibles ahora',
            'showing' => 'Visibles para los usuarios',
            'none_showing' => 'Ninguno visible',
        ],
        'backup' => [
            'title' => 'Último respaldo',
            'caption' => '{0} Ningún respaldo guardado|{1} :count respaldo disponible|[2,*] :count respaldos disponibles',
            'never' => 'Nunca',
            'action' => 'Ver respaldos',
            'status' => [
                'healthy' => 'Al día',
                'stale' => 'Desactualizado',
                'none' => 'Sin respaldos',
                'needs_attention' => 'Necesita atención',
                'unavailable' => 'No disponible',
            ],
            'unavailable' => 'No se pudo cargar el resumen de respaldos',
        ],
    ],

    'backup_summary' => [
        'none_found' => 'No hay respaldos · 0/0 disponibles',
        'available' => '{1} :available/:total disponible|[0,*] :available/:total disponibles',
        'destination_healthy' => 'Destino en buen estado',
        'destination_needs_attention' => 'El destino necesita atención',
        'problems' => [
            'destination' => 'El destino de los respaldos necesita atención',
            'unavailable_backups' => '{1} :count respaldo no está disponible|[2,*] :count respaldos no están disponibles',
            'none' => 'Todavía no hay respaldos',
            'stale' => 'El último respaldo tiene más de :hours horas',
        ],
    ],

    'content_activity_chart' => [
        'heading' => 'Actividad de contenido',
        'description' => 'Publicaciones, comentarios y me gusta creados a lo largo del tiempo.',
        'empty_heading' => 'Aún no hay actividad de contenido',
        'empty_description' => 'No hay publicaciones, comentarios ni me gusta en este periodo.',
        'datasets' => [
            'posts' => 'Publicaciones',
            'comments' => 'Comentarios',
            'likes' => 'Me gusta',
        ],
    ],

    'account_status_chart' => [
        'heading' => 'Estado de las cuentas',
        'description' => 'Cuentas activas, sin verificar y suspendidas.',
        'empty_heading' => 'Aún no hay cuentas',
        'empty_description' => 'No hay cuentas registradas.',
        'dataset' => 'Cuentas',
        'slices' => [
            'active_verified' => 'Activas y verificadas',
            'active_unverified' => 'Activas sin verificar',
            'suspended' => 'Suspendidas',
        ],
    ],

    'recent_activity' => [
        'heading' => 'Actividad reciente',
        'description' => 'Los últimos eventos del registro de actividad.',
        'view_all' => 'Ver todo el registro',
        'empty_heading' => 'Aún no hay actividad',
        'empty_description' => 'Los eventos aparecen aquí a medida que se registran.',
    ],

    'needs_attention' => [
        'heading' => 'Necesita atención',
        'description' => 'Lo que espera a un administrador.',
        'empty_heading' => 'Nada pendiente',
        'empty_description' => 'Todo está en orden.',
        'announcements' => [
            'heading' => 'Anuncios por revisar',
            'pending' => '{1} :count anuncio espera revisión|[2,*] :count anuncios esperan revisión',
            'overdue' => '{1} :count lleva más de :days días esperando|[2,*] :count llevan más de :days días esperando',
            'action' => 'Revisar anuncios',
        ],
        'suspended_accounts' => [
            'heading' => 'Cuentas suspendidas hace poco',
            'suspended_at' => 'Suspendida :time',
        ],
        'backups' => [
            'heading' => 'Respaldos',
            'unavailable' => 'No se pudo cargar el estado de los respaldos',
            'action' => 'Abrir respaldos',
        ],
        'incidents' => [
            'heading' => 'Incidentes',
            'unresolved' => '{1} :count incidente sin resolver|[2,*] :count incidentes sin resolver',
            'since' => 'Desde :time',
            'reviewed_by' => 'Lo revisa :name',
            'nobody' => 'Nadie lo está revisando',
            'action' => 'Abrir incidentes',
            'unresolved_short' => '{1} :count sin resolver|[2,*] :count sin resolver',
            'opened_at' => 'Abierto el :date',
            'more' => '{1} y :count más en Incidentes|[2,*] y :count más en Incidentes',
        ],
        'health_checks' => [
            'heading' => 'Comprobaciones de salud',
            'failed' => '{1} :count comprobación falló|[2,*] :count comprobaciones fallaron',
            'warning' => '{1} :count comprobación tiene una advertencia|[2,*] :count comprobaciones tienen advertencias',
            'action' => 'Abrir salud',
        ],
        'scheduled_tasks' => [
            'heading' => 'Tareas programadas',
            'late' => '{1} :count tarea está atrasada|[2,*] :count tareas están atrasadas',
            'failed' => '{1} :count tarea falló en su última ejecución|[2,*] :count tareas fallaron en su última ejecución',
            'action' => 'Abrir tareas programadas',
        ],
        'queue' => [
            'heading' => 'Cola',
            'failed' => '{1} :count trabajo falló en las últimas 24 horas|[2,*] :count trabajos fallaron en las últimas 24 horas',
            'long_wait' => 'La cola :queue espera :seconds s, más que su límite de :limit s',
            'inactive' => 'Horizon no está corriendo',
            'paused' => 'Horizon está en pausa',
            'unavailable' => 'No se pudo cargar el estado de la cola',
            'action' => 'Abrir cola',
        ],
    ],

    'system_health' => [
        'heading' => 'Salud del sistema',
        'description' => 'El estado de las comprobaciones de salud.',
        'empty_heading' => 'Todavía no hay resultados de salud',
        'empty_description' => 'Los resultados aparecen aquí después de la primera comprobación.',
        'last_checked' => 'Última comprobación :time',
        'statuses' => [
            'ok' => 'Correctas',
            'warning' => 'Con advertencia',
            'failed' => 'Con fallos',
        ],
        'overall' => [
            'ok' => 'Todo funciona correctamente',
            'warning' => 'Algunas comprobaciones tienen advertencias',
            'failed' => 'Algunas comprobaciones fallaron',
        ],
        'scheduled_tasks' => [
            'label' => 'Tareas programadas',
            'healthy' => 'Todas las tareas al día',
            'problems' => '{1} :count tarea requiere atención|[2,*] :count tareas requieren atención',
        ],
        'uptime' => 'Disponibilidad, 24 horas',
        'uptime_value' => ':percentage %',
        'uptime_week' => ':percentage % en 7 días',
        'no_runs' => 'Sin ejecuciones',
        'hourly' => 'Por hora',
        'hour' => ':hour · :percentage %',
        'hour_no_runs' => ':hour · sin ejecuciones',
        'actions' => [
            'health' => 'Abrir salud',
            'scheduled_tasks' => 'Abrir tareas programadas',
        ],
    ],

    'running_announcements' => [
        'heading' => 'Anuncios en curso',
        'description' => 'Anuncios que los usuarios ven ahora, con sus clics y cierres.',
        'empty_heading' => 'No hay anuncios en curso',
        'empty_description' => 'Los anuncios aprobados aparecen aquí mientras están en curso.',
        'no_end' => 'Sin fecha de fin',
        'columns' => [
            'title' => 'Anuncio',
            'display' => 'Presentación',
            'ends_at' => 'Termina',
            'clicks' => 'Clics',
            'dismissals' => 'Cierres',
        ],
    ],

    'chart_filters' => [
        '7_days' => 'Últimos 7 días',
        '30_days' => 'Últimos 30 días',
        '90_days' => 'Últimos 90 días',
        '12_months' => 'Últimos 12 meses',
    ],

    'chart_date_formats' => [
        'day' => 'j M',
        'month' => 'M Y',
    ],
];
