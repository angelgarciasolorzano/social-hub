<?php

declare(strict_types=1);

/**
 * Texts of the admin dashboard widgets.
 */
return [
    'quick_links' => [
        'heading' => 'Acceso rápido',
        'description' => 'Abre una sección a la que tienes acceso.',
        'aria_label' => 'Accesos rápidos del panel',
        'links' => [
            'users' => [
                'label' => 'Usuarios',
                'description' => 'Revisa las cuentas y su estado',
            ],
            'posts' => [
                'label' => 'Publicaciones',
                'description' => 'Revisa publicaciones y comentarios',
            ],
            'activity_log' => [
                'label' => 'Registro de actividad',
                'description' => 'Revisa eventos de seguridad y de administración',
            ],
            'backups' => [
                'label' => 'Respaldos',
                'description' => 'Comprueba la disponibilidad de los respaldos',
            ],
            'announcements' => [
                'label' => 'Anuncios',
                'description' => 'Publica avisos para los usuarios de la aplicación',
            ],
        ],
    ],

    'operational_summary' => [
        'heading' => 'Resumen operativo',
        'account_status' => [
            'label' => 'Estado de las cuentas',
            'active' => '{1} :count activa|[0,*] :count activas',
            'suspended' => '{1} :count suspendida|[0,*] :count suspendidas',
            'recent_changes' => '{1} :count cambio de estado en los últimos 7 días|[0,*] :count cambios de estado en los últimos 7 días',
            'unavailable' => 'No se pudieron cargar las métricas de cuentas',
        ],
        'activity' => [
            'label' => 'Actividad (7 días)',
            'description' => 'Eventos registrados en el registro de actividad',
            'unavailable' => 'No se pudieron cargar las métricas de actividad',
        ],
        'backups' => [
            'label' => 'Último respaldo',
            'none_found' => 'No hay respaldos · 0/0 disponibles',
            'available' => '{1} :available/:total disponible|[0,*] :available/:total disponibles',
            'destination_healthy' => 'Destino en buen estado',
            'destination_needs_attention' => 'El destino necesita atención',
            'unavailable' => 'No se pudo cargar el resumen de respaldos',
        ],
    ],

    'registration_summary' => [
        'heading' => 'Resumen de cuentas',
        'accounts' => [
            'label' => 'Cuentas',
            'value' => '{0} Sin cuentas|{1} :count cuenta · :percent verificada|[2,*] :count cuentas · :percent verificadas',
            'description' => 'Todas las cuentas registradas y la parte con el correo electrónico verificado',
        ],
        'total' => [
            'label' => 'Cuentas totales',
            'description' => 'Todas las cuentas de usuario registradas',
        ],
        'verified' => [
            'label' => 'Cuentas verificadas',
            'description' => 'Cuentas con el correo electrónico verificado',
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
        'filters' => [
            '7_days' => 'Últimos 7 días',
            '30_days' => 'Últimos 30 días',
            '90_days' => 'Últimos 90 días',
            '12_months' => 'Últimos 12 meses',
        ],
        'date_formats' => [
            'day' => 'j M',
            'month' => 'M Y',
        ],
    ],

    'friendships_overview' => [
        'heading' => 'Amistades',
        'accepted' => [
            'label' => 'Amistades',
            'description' => 'Amistades aceptadas, por día de aceptación en los últimos 30 días',
        ],
        'pending' => [
            'label' => 'Solicitudes pendientes',
            'description' => 'Solicitudes que esperan respuesta, por día de envío en los últimos 30 días',
        ],
        'new' => [
            'label' => 'Amistades nuevas (30 días)',
            'description' => 'Solicitudes de amistad aceptadas en los últimos 30 días',
        ],
    ],

    'key_indicators' => [
        'heading' => 'Indicadores clave',
        'change' => ':change respecto a los 7 días anteriores',
        'no_previous_activity' => 'Nada en los 7 días anteriores',
        'accounts' => [
            'label' => 'Cuentas',
            'value' => '{0} Sin cuentas|{1} :count cuenta · :percent verificada|[2,*] :count cuentas · :percent verificadas',
        ],
        'active_users' => [
            'label' => 'Usuarios activos (7 días)',
            'description' => '{0} Ninguna cuenta suspendida|{1} :count cuenta suspendida|[2,*] :count cuentas suspendidas',
        ],
        'posts' => [
            'label' => 'Publicaciones (7 días)',
        ],
        'comments' => [
            'label' => 'Comentarios (7 días)',
        ],
        'announcements' => [
            'label' => 'Anuncios visibles',
            'description' => 'Anuncios aprobados que los usuarios ven ahora',
        ],
        'backup' => [
            'label' => 'Último respaldo',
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
