<?php

declare(strict_types=1);

/**
 * Textos de la tarjeta de publicación (`modules/post/components/PostCard`), en el inicio, en el perfil
 * y en la página de la publicación, con el botón para volver de esa página.
 */
return [
    'author' => [
        'deleted' => 'Usuario eliminado',
    ],

    'content' => [
        'show_more' => 'Ver más',
        'show_more_label' => 'Ver la publicación completa de :name',
        'image_alt' => 'Imagen de la publicación de :name',
        'image_error' => 'No se pudo cargar la imagen.',
    ],

    'likes' => [
        'like' => 'Me gusta',
        'count' => '{1} :count me gusta|[0,*] :count me gusta',
        'throttled' => 'Demasiados intentos, espera un momento.',
        'failed' => 'No se pudo actualizar tu me gusta.',
    ],

    'comments' => [
        'open' => 'Ver los comentarios de la publicación de :name',
        'count' => '{1} :count comentario|[0,*] :count comentarios',
        'write' => 'Escribir un comentario',
    ],

    'menu' => [
        'label' => 'Opciones de la publicación de :name',
        'copy_link' => 'Copiar enlace',
        'link_copied' => 'Enlace copiado',
        'copy_failed' => 'No se pudo copiar el enlace.',
    ],

    'page' => [
        'title' => 'Publicación de :name',
        'heading' => 'Publicación',
        'back' => 'Volver',
    ],
];
