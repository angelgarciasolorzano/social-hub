<?php

declare(strict_types=1);

/**
 * Textos de la página de perfil (`modules/profile/Profile`): los botones del perfil propio, los textos
 * accesibles de sus fotos, la ventana que confirma una nueva y el aviso que sustituye a las publicaciones de quien no es tu amigo.
 */
return [
    'actions' => [
        'add_post' => 'Agregar publicación',
        'edit_profile' => 'Editar perfil',
    ],

    'pictures' => [
        'cover_alt' => 'Foto de portada de :name',
        'avatar_alt' => 'Foto de perfil de :name',
    ],

    'upload_dialog' => [
        'title' => 'Vista previa',
        'profile_description' => 'Así se verá tu foto de perfil. Confirma para guardarla.',
        'cover_description' => 'Así se verá tu foto de portada. Confirma para guardarla.',
        'preview_alt' => 'Vista previa de la imagen elegida',
        'cancel' => 'Cancelar',
        'confirm' => 'Confirmar',
    ],

    'hidden' => [
        'title' => 'El contenido de esta cuenta está oculto',
        'no_relationship' => 'Solo sus amigos pueden ver sus publicaciones.',
        'request_sent' => 'Podrás ver sus publicaciones cuando acepte tu solicitud.',
        'request_received' => 'Acepta su solicitud para ver sus publicaciones.',
        'unavailable' => 'Sus publicaciones no están disponibles.',
    ],
];
