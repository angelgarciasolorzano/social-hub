<?php

declare(strict_types=1);

/**
 * Texts of the activity log resource, its table and detail, its summary widgets, and the readable
 * names of every cataloged event (keyed by its stored value, `log.action`) and log.
 */
return [
    'resource' => [
        'label' => 'actividad',
        'plural_label' => 'registro de actividad',
        'navigation_label' => 'Registro de actividad',
    ],

    'infolist' => [
        'activity' => [
            'heading' => 'Actividad',
            'description' => 'Qué ocurrió, cuándo, quién lo hizo y sobre qué.',
        ],
        'details' => [
            'heading' => 'Detalles',
            'description' => 'Referencias guardadas con esta actividad. Nunca se registra contenido.',
            'empty' => 'No hay detalles registrados',
        ],
        'request' => [
            'heading' => 'Solicitud',
            'description' => 'Origen de la acción, cuando se realizó desde la web.',
            'ip_address' => 'Dirección IP',
            'user_agent' => 'Agente de usuario',
            'not_recorded' => 'No registrado',
        ],
        'values' => [
            'yes' => 'Sí',
            'no' => 'No',
        ],
    ],

    'overview' => [
        'heading' => 'Seguridad y administración (últimos 7 días)',
        'failed_sign_ins' => 'Inicios de sesión fallidos',
        'failed_sign_ins_description' => 'Intentos de autenticación rechazados',
        'trusted_device_changes' => 'Cambios en dispositivos de confianza',
        'trusted_device_changes_description' => 'Dispositivos agregados, renombrados, renovados, revocados o reactivados',
        'admin_actions' => 'Acciones administrativas',
        'admin_actions_description' => 'Roles, permisos, invitaciones, cuentas y respaldos',
    ],

    'summary' => [
        'heading' => 'Eventos de actividad (últimos 7 días)',
        'empty_state_heading' => 'Sin actividad en los últimos 7 días',
        'empty_state_description' => 'No hay eventos de actividad para resumir en este período.',
        'description' => '{0} :count eventos en los últimos 7 días.|{1} :count evento en los últimos 7 días.|[2,*] :count eventos en los últimos 7 días.',
        'dataset_events' => 'Eventos',
        'unknown_event' => 'Evento no especificado',
        'assistive_empty' => 'No hay eventos de actividad para resumir en los últimos 7 días.',
        'assistive_distribution' => 'Distribución de eventos: :distribution.',
    ],

    'table' => [
        'log' => 'Registro',
        'event' => 'Evento',
        'performed_by' => 'Realizado por',
        'subject' => 'Sobre',
    ],

    'parties' => [
        'deleted_causer' => ':Type #:id (ya no existe)',
        'subject' => ':type #:id',
        'deleted_subject' => ':type #:id (ya no existe)',
        'types' => [
            'user' => 'Usuario',
            'post' => 'Publicación',
            'like' => 'Me gusta',
            'comment' => 'Comentario',
            'admin_invitation' => 'Invitación de administrador',
            'trusted_device_event' => 'Evento de dispositivo de confianza',
            'account_status_change' => 'Cambio de estado de la cuenta',
            'announcement' => 'Anuncio',
            'role' => 'Rol',
        ],
    ],

    'logs' => [
        'auth' => 'Autenticación',
        'content' => 'Contenido',
        'likes' => 'Me gusta',
        'friendships' => 'Amistades',
        'trusted_devices' => 'Dispositivos de confianza',
        'account' => 'Cuenta',
        'admin' => 'Administración',
    ],

    'events' => [
        'auth' => [
            'login' => 'Inicio de sesión',
            'logout' => 'Cierre de sesión',
            'login_failed' => 'Inicio de sesión fallido',
            'password_updated' => 'Contraseña actualizada',
            'password_reset' => 'Contraseña restablecida',
            'two_factor_confirmed' => 'Verificación en dos pasos activada',
            'two_factor_disabled' => 'Verificación en dos pasos desactivada',
            'recovery_codes_regenerated' => 'Códigos de recuperación regenerados',
        ],
        'content' => [
            'post_created' => 'Publicación creada',
            'comment_created' => 'Comentario creado',
            'comment_replied' => 'Respuesta a un comentario',
            'comment_updated' => 'Comentario editado',
            'comment_deleted' => 'Comentario eliminado',
        ],
        'likes' => [
            'added' => 'Me gusta agregado',
            'removed' => 'Me gusta quitado',
        ],
        'friendship' => [
            'request_sent' => 'Solicitud de amistad enviada',
            'request_accepted' => 'Solicitud de amistad aceptada',
            'request_declined' => 'Solicitud de amistad rechazada',
            'request_canceled' => 'Solicitud de amistad cancelada',
            'removed' => 'Amistad eliminada',
        ],
        'trusted_devices' => [
            'created' => 'Dispositivo de confianza agregado',
            'renewed' => 'Dispositivo de confianza renovado',
            'renamed' => 'Dispositivo de confianza renombrado',
            'revoked' => 'Dispositivo de confianza revocado',
            'revoked_all' => 'Todos los dispositivos de confianza revocados',
            'reactivated' => 'Dispositivo de confianza reactivado',
        ],
        'account' => [
            'updated' => 'Cuenta actualizada',
            'image_updated' => 'Imagen actualizada',
            'deleted' => 'Cuenta eliminada',
        ],
        'admin' => [
            'role_granted' => 'Rol asignado',
            'role_revoked' => 'Rol retirado',
            'role_permission_granted' => 'Permiso agregado al rol',
            'role_permission_revoked' => 'Permiso quitado del rol',
            'role_created' => 'Rol creado',
            'role_updated' => 'Rol actualizado',
            'role_duplicated' => 'Rol duplicado',
            'role_deleted' => 'Rol eliminado',
            'bootstrapped' => 'Primer administrador creado',
            'invitation_issued' => 'Invitación enviada',
            'invitation_accepted' => 'Invitación aceptada',
            'backup_created' => 'Respaldo creado',
            'backup_downloaded' => 'Respaldo descargado',
            'scheduled_task_run_manually' => 'Tarea programada ejecutada manualmente',
            'health_checks_run' => 'Comprobaciones de salud ejecutadas',
            'failed_job_retried' => 'Trabajo fallido reintentado',
            'failed_job_forgotten' => 'Trabajo fallido descartado',
            'monitoring_incident_acknowledged' => 'Incidente de monitoreo tomado',
            'monitoring_incident_resolved' => 'Incidente de monitoreo resuelto',
            'monitoring_incident_note_added' => 'Nota agregada a un incidente de monitoreo',
            'monitoring_target_silenced' => 'Avisos de monitoreo silenciados',
            'monitoring_target_unsilenced' => 'Avisos de monitoreo reactivados',
            'monitoring_severity_changed' => 'Gravedad de monitoreo cambiada',
            'monitoring_report_requested' => 'Reporte de monitoreo pedido',
            'monitoring_report_downloaded' => 'Reporte de monitoreo descargado',
            'monitoring_report_deleted' => 'Reporte de monitoreo eliminado',
            'account_suspended' => 'Cuenta suspendida',
            'account_reactivated' => 'Cuenta reactivada',
            'announcement_created' => 'Anuncio creado',
            'announcement_updated' => 'Anuncio editado',
            'announcement_unpublished' => 'Anuncio despublicado',
            'announcement_duplicated' => 'Anuncio duplicado',
            'announcement_deleted' => 'Anuncio eliminado',
            'announcement_submitted' => 'Anuncio enviado a revisión',
            'announcement_approved' => 'Anuncio aprobado',
            'announcement_rejected' => 'Anuncio rechazado',
        ],
    ],
];
