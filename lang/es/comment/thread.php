<?php

declare(strict_types=1);

/**
 * Textos de los comentarios de una publicación (`modules/comment`): la lista y su orden, las respuestas,
 * el campo para escribir, el comentario enlazado, los avisos del servidor y la validación.
 */
return [
    'list' => [
        'title' => 'Comentarios',
        'empty_title' => 'Todavía no hay comentarios',
        'empty_description' => 'Sé la primera persona en comentar.',
        'loading' => 'Cargando comentarios...',
        'loading_more' => 'Cargando más...',
        'load_failed' => 'No se pudieron cargar los comentarios.',
        'load_more_failed' => 'No se pudieron cargar más comentarios.',
        'retry' => 'Reintentar',
        'end' => 'Ya viste todos los comentarios',
    ],

    'sort' => [
        'label' => 'Ordenar comentarios',
        'newest' => 'Más recientes',
        'oldest' => 'Más antiguos',
    ],

    'replies' => [
        'show' => '{1} Mostrar :count respuesta|[0,*] Mostrar :count respuestas',
        'hide' => 'Ocultar respuestas',
        'show_more' => 'Ver más respuestas',
        'loading' => 'Cargando respuestas...',
        'loading_more' => 'Cargando más respuestas...',
        'load_failed' => 'No se pudieron cargar las respuestas.',
        'load_more_failed' => 'No se pudieron cargar más respuestas.',
    ],

    'card' => [
        'deleted' => 'Comentario eliminado',
        'deleted_author' => 'Usuario eliminado',
        'edited' => 'editado',
        'edited_at' => 'Editado el :date',
        'replying_to' => 'Respondiendo a',
        'reply' => 'Responder',
        'reply_label' => 'Responder a :name',
        'like' => 'Me gusta',
        'likes_count' => '{1} :count me gusta|[0,*] :count me gusta',
        'like_throttled' => 'Demasiados intentos, espera un momento.',
        'like_failed' => 'No se pudo actualizar tu me gusta.',
    ],

    'menu' => [
        'label' => 'Acciones del comentario de :name',
        'copy_link' => 'Copiar enlace',
        'link_copied' => 'Enlace copiado',
        'copy_failed' => 'No se pudo copiar el enlace.',
        'edit' => 'Editar',
        'delete' => 'Eliminar',
    ],

    'composer' => [
        'comment_label' => 'Nuevo comentario',
        'comment_placeholder' => 'Escribe tu comentario',
        'reply_label' => 'Tu respuesta a :name',
        'reply_placeholder' => 'Escribe tu respuesta',
        'edit_label' => 'Contenido del comentario',
        'publish' => 'Comentar',
        'publishing' => 'Publicando...',
        'reply' => 'Responder',
        'save' => 'Guardar',
        'saving' => 'Guardando...',
        'cancel' => 'Cancelar',
        'characters' => ':current / :max caracteres',
        'close' => 'Cerrar',
        'show_more' => 'Ver más',
        'show_less' => 'Ver menos',
    ],

    'delete_dialog' => [
        'title' => 'Eliminar comentario',
        'description' => '¿Seguro que quieres eliminar este comentario? Esta acción no se puede deshacer.',
        'confirm' => 'Eliminar',
        'deleting' => 'Eliminando...',
        'cancel' => 'Cancelar',
    ],

    'linked' => [
        'comment' => 'Comentario enlazado',
        'reply' => 'Respuesta enlazada',
        'missing' => 'El comentario que buscas ya no está disponible.',
    ],

    'errors' => [
        'publish_throttled' => 'Estás comentando demasiado rápido. Espera un momento e inténtalo de nuevo.',
        'publish_failed' => 'No se pudo publicar el comentario. Inténtalo de nuevo.',
        'update_throttled' => 'Estás editando demasiado rápido. Espera un momento e inténtalo de nuevo.',
        'update_failed' => 'No se pudo guardar el comentario. Inténtalo de nuevo.',
        'delete_throttled' => 'Estás eliminando demasiado rápido. Espera un momento e inténtalo de nuevo.',
        'delete_failed' => 'No se pudo eliminar el comentario. Inténtalo de nuevo.',
        'network' => 'No se pudo conectar con el servidor. Revisa tu conexión.',
    ],

    'messages' => [
        'created' => 'Comentario publicado correctamente',
        'updated' => 'Comentario actualizado correctamente',
        'deleted' => 'Comentario eliminado correctamente',
    ],

    'validation' => [
        'content_required' => 'El comentario es obligatorio',
        'content_max' => 'El comentario no debe tener más de :max caracteres',
    ],
];
