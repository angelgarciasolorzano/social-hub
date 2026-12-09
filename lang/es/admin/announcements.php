<?php

declare(strict_types=1);

/**
 * Textos de la sección de Anuncios del panel de administración: el recurso, formulario, tabla, detalle y vista previa.
 */
return [
    'resource' => [
        'model_label' => 'anuncio',
        'plural_model_label' => 'anuncios',
        'navigation_label' => 'Anuncios',
    ],

    'sections' => [
        'content' => 'Contenido',
        'display' => 'Presentación',
        'button' => 'Botón',
        'history' => 'Historial',
        'schedule' => 'Programación',
        'translations' => 'Idiomas',
    ],

    'section_descriptions' => [
        'content' => 'Lo que leen los usuarios en cada idioma, con su imagen y el enlace del botón.',
        'display' => 'Cómo, a quién y cuándo se muestra el anuncio.',
        'history' => 'Quién creó el anuncio y cuándo cambió por última vez.',
    ],

    'fields' => [
        'title' => 'Título',
        'message' => 'Mensaje',
        'image' => 'Imagen',
        'type' => 'Tipo',
        'audience' => 'Audiencia',
        'display' => 'Se muestra como',
        'category' => 'Categoría',
        'source_locale' => 'Idioma original',
        'starts_at' => 'Fecha de inicio',
        'ends_at' => 'Fecha de finalización',
        'button_text' => 'Texto del botón',
        'button_link' => 'Enlace del botón',
        'created_by' => 'Creado por',
        'created_at' => 'Fecha de creación',
        'updated_at' => 'Última actualización',
    ],

    'form' => [
        'display_description' => 'Elige primero cómo se muestra el anuncio; el tipo, la categoría y la audiencia completan cómo y a quién llega.',
        'schedule_description' => 'Cuándo empieza y termina de mostrarse.',
        'button_description' => 'Una acción opcional que lleva al usuario a otra página. Su texto se escribe en cada idioma del contenido.',
        'type_hint' => 'Define el color y la urgencia con que se muestra el anuncio.',
        'category_hint' => 'La etiqueta que ven los usuarios en las tarjetas y en la barra para invitados.',
        'audience_hint' => 'Qué usuarios ven el anuncio.',
        'has_button' => 'Incluir botón',
        'ends_at_helper' => 'Déjalo vacío para mantenerlo publicado hasta que se desactive.',
        'button_link_helper' => 'Una dirección https:// o una ruta de este sitio, como /setting/two-factor-authentication.',
        'button_link_invalid' => 'El enlace debe comenzar con https:// o ser una ruta de este sitio que comience con /.',
        'overlapping_slot_heading' => 'Este anuncio podría no mostrarse',
        'overlapping_slot' => '{0} Coincide en fechas con :title (:dates). Solo se muestra un anuncio como :display a la vez.|{1} Coincide en fechas con :title (:dates) y :count anuncio más. Solo se muestra un anuncio como :display a la vez.|[2,*] Coincide en fechas con :title (:dates) y :count anuncios más. Solo se muestra un anuncio como :display a la vez.',
        'reapproval_notice_heading' => 'Los cambios requieren aprobación',
        'reapproval_notice_description' => 'Al guardar cambios en un anuncio aprobado, volverá a revisión antes de que se muestre el contenido actualizado.',
        'banner_audience_helper' => 'La barra solo la ven los invitados, en la página de inicio, así que su audiencia siempre es Todos.',
        'card_image_hint' => 'Los anuncios con imagen se ven mejor como tarjeta en el feed o en la esquina.',
        'translations_helper' => 'Las traducciones son opcionales. Los usuarios cuyo idioma no tenga traducción ven el texto original.',
        'translation_requires_title_and_body' => 'Una traducción necesita título y mensaje.',
    ],

    'options' => [
        'status' => [
            'draft' => 'Borrador',
            'in_review' => 'En revisión',
            'approved' => 'Aprobado',
            'rejected' => 'Rechazado',
        ],
        'type' => [
            'info' => 'Información',
            'warning' => 'Advertencia',
            'critical' => 'Crítico',
        ],
        'audience' => [
            'all' => 'Todos',
            'authenticated' => 'Usuarios con sesión iniciada',
            'without_two_factor' => 'Usuarios sin autenticación en dos pasos',
        ],
        'display' => [
            'banner' => 'Barra para invitados',
            'toast' => 'Pila de avisos',
            'card' => 'Tarjeta en la esquina',
            'feed' => 'Tarjeta en el feed',
            'dialog' => 'Diálogo',
            'banner_description' => 'Una barra delgada encima del encabezado de la página de inicio que solo ven los invitados. Ideal para lanzamientos y noticias de una línea.',
            'toast_description' => 'Avisos breves de solo texto que se muestran de uno en uno con un contador. Ideal para mantenimientos, lentitud y cambios puntuales; sin imagen.',
            'card_description' => 'Una tarjeta con imagen y una acción en la esquina inferior de todas las páginas. Ideal para llamadas a la acción con fecha límite, como encuestas y eventos.',
            'feed_description' => 'Una tarjeta con imagen y una acción arriba de las publicaciones de la página de inicio, sin interrumpir. Ideal para funciones nuevas, campañas e historias.',
            'dialog_description' => 'Ventana que el usuario debe cerrar para continuar. Resérvala para avisos críticos que piden una acción.',
        ],
        'category' => [
            'feature' => 'Novedad',
            'maintenance' => 'Mantenimiento',
            'security' => 'Seguridad',
            'community' => 'Comunidad',
        ],
        'locale' => [
            'en' => 'Inglés',
            'es' => 'Español',
        ],
    ],

    'table' => [
        'creator_picture' => 'Foto',
        'creator_picture_alt' => 'Foto de perfil de :name',
        'starts' => 'Inicio',
        'languages' => 'Idiomas',
        'ends' => 'Finaliza',
        'no_end_date' => 'Sin fecha de finalización',
        'deleted_user' => 'Usuario eliminado',
        'clicks' => 'Clics',
    ],

    'filters' => [
        'status' => 'Estado',
        'type' => 'Tipo',
        'audience' => 'Audiencia',
        'display' => 'Se muestra como',
        'visible_between' => 'Visibles entre',
        'visible_from' => 'Desde',
        'visible_until' => 'Hasta',
        'visible_from_indicator' => 'Visibles desde el :date',
        'visible_until_indicator' => 'Visibles hasta el :date',
        'created_by_me' => 'Creados por mí',
    ],

    'tabs' => [
        'pending_review' => 'Pendientes de revisión',
        'scheduled' => 'Programados',
        'active' => 'Activos',
        'expired' => 'Finalizados',
        'active_dialogs' => 'Diálogos activos',
        'all' => 'Todos',
        'active_dialogs_tooltip' => 'Los diálogos interrumpen a los usuarios hasta que los cierran.',
    ],

    'overlap' => [
        'dates' => 'del :start al :end',
        'dates_open' => 'desde el :start, sin fecha de finalización',
    ],

    'infolist' => [
        'overlap' => [
            'label' => 'Coincide en fechas con',
            'description' => 'Solo se muestra un anuncio como :display a la vez; mientras coincidan, los usuarios verán solo uno.',
        ],
    ],

    'review_history' => [
        'heading' => 'Historial de revisión',
        'description' => 'Cada envío, aprobación y rechazo del anuncio, con quién lo hizo y su comentario.',
        'profile_picture' => 'Foto',
        'profile_picture_alt' => 'Foto de perfil de :name',
        'action' => 'Acción',
        'comment' => 'Comentario de revisión',
        'actor' => 'Realizada por',
    ],

    'review_actions' => [
        'submitted' => 'Enviado a revisión',
        'approved' => 'Aprobado',
        'rejected' => 'Rechazado',
        'resubmitted' => 'Enviado nuevamente a revisión',
    ],

    'actions' => [
        'preview' => 'Vista previa',
        'preview_heading' => 'Vista previa del anuncio',
        'close' => 'Cerrar',
        'duplicate' => 'Duplicar',
        'duplicate_description' => 'La copia se programa para mañana y no tendrá fecha de finalización, así que no se mostrará hasta que la revises.',
        'duplicated' => 'Anuncio duplicado',
        'unpublish' => 'Desactivar ahora',
        'unpublish_description' => 'Los usuarios dejarán de ver este anuncio de inmediato.',
        'unpublished' => 'Anuncio desactivado',
        'no_longer_running' => 'El anuncio ya no está activo.',
        'administrator_only' => 'Solo un administrador con sesión iniciada puede modificar los anuncios.',
        'review_comment' => 'Comentario de revisión',
        'review_action_failed' => 'No se pudo actualizar el anuncio. Actualiza la página e inténtalo de nuevo.',
        'bulk_unpublish' => [
            'label' => 'Desactivar ahora',
            'modal_description' => 'Los usuarios dejarán de ver de inmediato los anuncios activos seleccionados. Los que no están activos o que no puedes editar se omiten.',
            'unpublished' => '{0} No se desactivó ningún anuncio.|{1} Se desactivó :count anuncio.|[2,*] Se desactivaron :count anuncios.',
            'skipped' => '{1} Se omitió :count anuncio que no estaba activo o que no puedes editar.|[2,*] Se omitieron :count anuncios que no estaban activos o que no puedes editar.',
        ],
        'submit_for_review' => [
            'label' => 'Enviar a revisión',
            'modal_heading' => 'Enviar anuncio a revisión',
            'modal_description' => 'Un revisor debe aprobar o rechazar este anuncio antes de que se muestre a los usuarios.',
            'submit' => 'Enviar a revisión',
        ],
        'approve' => [
            'label' => 'Aprobar',
            'modal_heading' => 'Aprobar anuncio',
            'submit' => 'Aprobar',
            'overlap_warning' => '{1} Coincide en fechas con :titles, que también se muestra como :display. Solo se verá uno a la vez.|[2,*] Coincide en fechas con :titles, que también se muestran como :display. Solo se verá uno a la vez.',
        ],
        'reject' => [
            'label' => 'Rechazar',
            'modal_heading' => 'Rechazar anuncio',
            'submit' => 'Rechazar',
        ],
    ],

    'notifications' => [
        'submitted' => [
            'title' => 'Anuncio pendiente de revisión',
            'body' => 'Se envió un anuncio del sistema para revisión.',
            'open' => 'Revisar anuncio',
        ],
        'approved' => [
            'title' => 'Anuncio aprobado',
            'body' => 'Se aprobó tu anuncio.',
            'body_with_comment' => 'Se aprobó tu anuncio. Comentario de revisión: :comment',
            'open' => 'Ver anuncio',
        ],
        'rejected' => [
            'title' => 'Anuncio rechazado',
            'body' => 'Se rechazó tu anuncio. Comentario de revisión: :comment',
            'open' => 'Ver anuncio',
        ],
        'unpublished' => [
            'title' => 'Anuncio desactivado',
            'body' => 'Otro administrador desactivó tu anuncio y los usuarios ya no lo ven.',
            'open' => 'Ver anuncio',
        ],
    ],

    'placeholders' => [
        'no_image' => 'Sin imagen',
        'no_end_date' => 'Sin fecha de finalización',
        'no_button' => 'Sin botón',
        'deleted_user' => 'Usuario eliminado',
        'no_translation' => 'Sin traducir: quienes usan este idioma ven el texto original.',
    ],

    'preview' => [
        'acknowledge' => 'Entendido',
        'close_disabled' => 'Cerrar (desactivado en la vista previa)',
        'shown_as' => 'Se muestra como :display para :audience',
        'final_look_note' => 'La apariencia final en la aplicación podría variar ligeramente.',
    ],

    'widgets' => [
        'overview' => [
            'heading' => 'Resumen de anuncios',
            'visible_now' => 'Visibles ahora',
            'visible_now_empty' => 'Ningún anuncio aprobado se muestra ahora',
            'pending_review' => 'Esperando revisión',
            'pending_review_empty' => 'No hay anuncios por revisar',
            'pending_review_oldest' => 'El más antiguo lleva :time esperando',
            'pending_review_description' => 'Anuncios enviados a revisión',
            'starting_soon' => 'Empiezan pronto',
            'starting_soon_next' => 'Próximo: :title, :time',
            'starting_soon_empty' => 'Ninguno aprobado empieza en los próximos :days días',
            'dismissals' => 'Cierres en 7 días',
            'dismissals_most_closed' => 'Más cerrado: :title',
            'dismissals_empty' => 'Ningún usuario cerró anuncios esta semana',
            'clicks' => 'Clics en 7 días',
            'clicks_most_clicked' => 'Más clicado: :title',
            'clicks_empty' => 'Ningún usuario pulsó el botón de un anuncio esta semana',
        ],
        'performance' => [
            'heading' => 'Rendimiento del anuncio',
            'visibility' => 'Visibilidad',
            'visible' => 'Visible',
            'scheduled' => 'Programado',
            'ended' => 'Finalizado',
            'not_shown' => 'No se muestra',
            'visible_until' => 'Termina :time',
            'visible_no_end' => 'Sin fecha de finalización',
            'starts_in' => 'Empieza :time',
            'ended_ago' => 'Terminó :time',
            'not_approved' => 'Estado: :status',
            'dismissals' => 'Cierres',
            'dismissals_description' => 'Por día, en los últimos :days días',
            'dismissals_empty' => 'Nadie lo ha cerrado todavía',
            'reach' => 'Alcance',
            'reach_description' => ':users de :audience usuarios de su audiencia lo cerraron',
            'reach_guests' => 'Los invitados lo cierran en su navegador, así que no se cuenta',
            'reach_unavailable' => 'Su audiencia no tiene usuarios todavía',
            'clicks' => 'Clics en el botón',
            'clicks_rate' => 'El :rate de su audiencia pulsó el botón (:users de :audience usuarios)',
            'clicks_empty' => 'Nadie ha pulsado el botón todavía',
            'clicks_no_button' => 'No tiene botón',
            'clicks_guests' => 'Los clics de los invitados no se cuentan',
        ],
    ],
];
