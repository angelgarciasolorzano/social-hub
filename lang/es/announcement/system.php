<?php

declare(strict_types=1);

/**
 * Textos de los anuncios del sistema que puede mostrar cualquier página (`modules/announcement`): la barra para
 * invitados, la pila de avisos, la tarjeta de novedad en la esquina o en el feed del inicio, el diálogo y los errores
 * cuando no se puede cerrar un anuncio.
 */
return [
    'region' => 'Avisos del sistema',
    'feed_title' => 'Novedades',
    'badge_new' => 'Nuevo',
    'close' => 'Cerrar',
    'close_named' => 'Cerrar el aviso: :title',
    'close_all' => 'Cerrar todos',
    'counter' => 'Aviso :current de :total',
    'previous' => 'Anuncio anterior',
    'next' => 'Anuncio siguiente',
    'not_now' => 'Ahora no',
    'understood' => 'Entendido',

    'categories' => [
        'feature' => 'Novedad',
        'maintenance' => 'Mantenimiento',
        'security' => 'Seguridad',
        'community' => 'Comunidad',
    ],

    'types' => [
        'info' => 'Información',
        'warning' => 'Advertencia',
        'critical' => 'Importante',
    ],

    'errors' => [
        'dismiss_failed' => 'No se pudo cerrar el aviso.',
        'too_many_attempts' => 'Demasiados intentos, espera un momento.',
    ],
];
