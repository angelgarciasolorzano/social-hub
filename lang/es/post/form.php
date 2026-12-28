<?php

declare(strict_types=1);

/**
 * Textos para crear una publicación (`modules/post`): el diálogo, el formulario, la imagen, la validación
 * y los avisos del servidor. Se comparten en todas las páginas, porque el botón está en la cabecera.
 */
return [
    'dialog' => [
        'open' => 'Crear publicación',
        'title' => 'Crear publicación',
        'description' => 'Comparte tus ideas y pensamientos con tus amigos.',
        'cancel' => 'Cancelar',
        'publish' => 'Publicar',
        'publishing' => 'Publicando...',
    ],

    'fields' => [
        'content' => 'Contenido',
        'content_placeholder' => 'Escribe lo que quieres compartir',
        'image' => 'Imagen (opcional)',
    ],

    'image' => [
        'add' => 'Agregar imagen a la publicación',
        'instructions' => 'Selecciona un archivo o arrástralo y suéltalo aquí.',
        'requirements' => 'JPG, PNG o WebP. El archivo no debe superar los 5 MB',
        'preview_alt' => 'Vista previa de la imagen seleccionada',
        'loading' => 'Cargando imagen...',
        'change_question' => '¿Quieres cambiar la imagen o quitarla?',
        'change' => 'Cambiar',
        'remove' => 'Quitar',
    ],

    'validation' => [
        'content_required' => 'El contenido de la publicación es obligatorio',
        'content_min' => 'El contenido de la publicación debe tener al menos :min caracteres',
        'image_mimes' => 'El archivo debe ser de tipo png, jpg o webp',
        'image_max' => 'El archivo no debe superar los 5 MB',
    ],

    'messages' => [
        'created' => 'Publicación creada correctamente',
        'view' => 'Ver publicación',
        'failed' => 'No se pudo crear la publicación, por favor intenta de nuevo',
        'image_failed' => 'No fue posible subir la imagen, por favor intenta de nuevo',
    ],
];
